<?php

namespace App\StorageProvider;

use App\Dto\StoredMedia;
use Google\Cloud\Core\Exception\FailedPreconditionException;
use Google\Cloud\Core\Exception\GoogleException;
use Google\Cloud\Core\Exception\NotFoundException;
use Google\Cloud\Storage\Bucket;
use Google\Cloud\Storage\StorageClient;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stores media files in a Google Cloud Storage bucket. The storage key is the object name.
 *
 * MediaController::getFile() delivers objects by streaming them through the app (openStream()). That works with
 * every kind of credentials. With GOOGLE_SIGNED_URLS=1 it redirects to a short-lived signed URL instead, which needs
 * a service account key: a user login (authorized_user) cannot sign.
 * The StorageClient is a lazy service (config/services.yaml), so no request to Google happens unless
 * the provider is used.
 */
final class GoogleCloudStorageProvider implements StorageProviderInterface
{
    private ?Bucket $bucket = null;

    public function __construct(
        private readonly StorageClient $client,
        #[Autowire('%env(default::GOOGLE_BUCKET_NAME)%')]
        private readonly ?string $bucketName,
        private readonly LoggerInterface $logger = new NullLogger(),
        /** In debug mode the API error contains the reason from Google, so a developer sees it in the browser. */
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug = false,
        #[Autowire('%env(bool:default::GOOGLE_SIGNED_URLS)%')]
        private readonly bool $signedUrls = false,
        #[Autowire('%env(bool:default::GOOGLE_PUBLIC_REDIRECT)%')]
        private readonly bool $publicRedirect = false,
    ) {
    }

    /**
     * True when getFile() should redirect to a signed URL instead of streaming the object.
     */
    public function usesSignedUrls(): bool
    {
        return $this->signedUrls;
    }

    /**
     * The direct public address of an object (https://storage.googleapis.com/BUCKET/OBJECT), to which the stable media
     * URL of the feed redirects. Null when the redirect is switched off (GOOGLE_PUBLIC_REDIRECT=0) or no bucket is set.
     * The bucket must allow public reads, otherwise Google answers 403.
     */
    public function publicRedirectUrl(string $storageKey): ?string
    {
        if (!$this->publicRedirect || null === $this->bucketName || '' === $this->bucketName) {
            return null;
        }

        return \sprintf('https://storage.googleapis.com/%s/%s', $this->bucketName, implode('/', array_map(rawurlencode(...), explode('/', $storageKey))));
    }

    /**
     * Opens the object for reading. Returns null when the object does not exist.
     * The stream reads from Google in chunks, so a large file is not loaded into memory.
     * With $firstByte and $lastByte (both included) only that range is read: Google answers the Range header.
     */
    public function openStream(string $storageKey, ?int $firstByte = null, ?int $lastByte = null): ?StreamInterface
    {
        $options = null === $firstByte || null === $lastByte
            ? []
            : ['restOptions' => ['headers' => ['Range' => \sprintf('bytes=%d-%d', $firstByte, $lastByte)]]];

        try {
            return $this->bucket()->object($storageKey)->downloadAsStream($options);
        } catch (NotFoundException) {
            return null;
        } catch (GoogleException $exception) {
            throw $this->unavailable($exception, $storageKey);
        }
    }

    public function storeFile(UploadedFile $file, string $storageKey, string $mimeType): StoredMedia
    {
        if (!$file->isValid()) {
            throw new \InvalidArgumentException('The uploaded file is invalid.');
        }

        $size = $file->getSize();
        $source = @fopen($file->getPathname(), 'rb');
        if (false === $size || false === $source) {
            throw new \RuntimeException('Failed to read the uploaded file.');
        }

        try {
            // The library reads the stream in chunks and switches to a resumable upload above 5 MB,
            // so a 300 MB radioplay is not loaded into memory.
            $object = $this->bucket()->upload($source, [
                'name' => $storageKey,
                'predefinedAcl' => 'publicRead', // The app hands out signed URLs, but the objects are public for debugging and testing.
                // 0 means "only if the object does not exist": an upload never overwrites another file.
//                'ifGenerationMatch' => 0,
                'metadata' => [
                    'contentType' => $mimeType,
                    // The key contains a random UUID, so the content of an object never changes.
                    'cacheControl' => 'private, max-age=31536000, immutable',
                    'metadata' => [
                        'originalFilename' => $file->getClientOriginalName(),
                    ],
                ],
            ]);
        } catch (FailedPreconditionException $exception) {
            throw new ConflictHttpException('A file with this name already exists.', $exception);
        } catch (GoogleException $exception) {
            throw $this->unavailable($exception, $storageKey);
        } finally {
            if (\is_resource($source)) {
                fclose($source);
            }
        }

        // The API returns the size as a string.
        return new StoredMedia($object->name(), (int) ($object->info()['size'] ?? $size));
    }

    public function deleteFile(string $storageKey): void
    {
        try {
            $this->bucket()->object($storageKey)->delete();
        } catch (NotFoundException) {
            // Already gone: a cleanup can run twice.
        } catch (GoogleException $exception) {
            throw $this->unavailable($exception, $storageKey);
        }
    }

    /**
     * A URL that gives read access to one object until $expires. Signing needs a service account key
     * (GOOGLE_CREDENTIALS_JSON_PATH) or the IAM permission "iam.serviceAccounts.signBlob".
     */
    public function signedUrl(string $storageKey, \DateTimeInterface $expires): string
    {
        try {
            return $this->bucket()->object($storageKey)->signedUrl($expires, ['version' => 'v4']);
        } catch (GoogleException $exception) {
            throw $this->unavailable($exception, $storageKey);
        } catch (\RuntimeException $exception) {
            // google/auth throws a plain RuntimeException when the credentials cannot sign (authorized_user).
            $this->logger->error('Google Cloud Storage cannot sign URLs: {message}', ['message' => $exception->getMessage()]);

            throw new HttpException(Response::HTTP_INTERNAL_SERVER_ERROR, 'Signed URLs need a service account key. Set GOOGLE_SIGNED_URLS=0 to stream the files instead.', $exception);
        }
    }

    private function bucket(): Bucket
    {
        if (null === $this->bucketName || '' === $this->bucketName) {
            throw new HttpException(Response::HTTP_NOT_IMPLEMENTED, 'Google Cloud Storage is not configured: GOOGLE_BUCKET_NAME is missing.');
        }

        // The bucket must exist. Creating it here would create buckets with default settings on a typo.
        return $this->bucket ??= $this->client->bucket($this->bucketName);
    }

    /**
     * Logs the error from Google and turns it into a 502. The exception message is one of:
     * - a Storage API error: {"error": {"code": 403, "message": "...", "errors": [{"reason": "forbidden"}]}}
     * - an OAuth error of the credentials: {"error": "invalid_grant", "error_description": "..."}
     * - a transport error, such as "cURL error 60: SSL certificate problem ..."
     * None of them contains the credentials, so they can be logged.
     */
    private function unavailable(GoogleException $exception, string $storageKey): HttpException
    {
        $body = json_decode($exception->getMessage(), true);
        $error = \is_array($body) ? ($body['error'] ?? null) : null;
        $reason = match (true) {
            \is_array($error) => trim(($error['errors'][0]['reason'] ?? '').': '.($error['message'] ?? ''), ': '),
            \is_string($error) => trim($error.': '.($body['error_description'] ?? ''), ': '),
            default => mb_substr($exception->getMessage(), 0, 300),
        };

        $this->logger->error('Google Cloud Storage error: {reason}', [
            'reason' => $reason,
            'exception_class' => $exception::class,
            'status' => $exception->getCode(),
            'bucket' => $this->bucketName,
            'storage_key' => $storageKey,
        ]);

        $message = 'Google Cloud Storage did not accept the request.';
        if ($this->debug) {
            $message .= \sprintf(' HTTP %d, %s', $exception->getCode(), $reason);
        }

        return new HttpException(Response::HTTP_BAD_GATEWAY, $message, $exception);
    }
}
