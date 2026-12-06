<?php

namespace App\StorageProvider;

use App\Dto\StoredMedia;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The common part of the storage providers that talk to a small Node service (terabox-api.js, filen-api.js):
 *
 * - Upload and delete: PUT and DELETE /files/{storageKey} with "Authorization: Bearer {API key}".
 *   The upload sends X-Checksum-Sha256, and the service refuses a file with another checksum.
 * - Delivery: MediaController redirects with 302 to GET {public base}/{prefix}/{storageKey}?exp=...&sig=..., which the service
 *   (behind nginx) serves with range support. The signature is hex(HMAC-SHA256({signing key}, "{storageKey}
{exp}")).
 *
 * Without the API key the provider answers 501.
 */
abstract class AbstractNodeServiceStorageProvider implements StorageProviderInterface
{
    public function __construct(
        private readonly ?HttpClientInterface $httpClient,
        private readonly ?string $apiUrl,
        private readonly ?string $apiKey,
        private readonly ?string $signingKey,
        /** The address of nginx in front of the service, the host of the redirect. */
        private readonly ?string $publicBaseUrl,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** The name in messages, such as "TeraBox". */
    abstract protected function serviceName(): string;

    /** The prefix of the environment variables, such as "TERABOX". */
    abstract protected function envPrefix(): string;

    /** The first path segment of the public delivery address, such as "t". */
    abstract protected function deliveryPrefix(): string;

    /** The address of the service when no API URL is set. */
    abstract protected function defaultApiUrl(): string;

    /** True when the app may upload to and delete at the service. */
    public function isConfigured(): bool
    {
        return null !== $this->apiKey && '' !== $this->apiKey;
    }

    /** True when MediaController can redirect to the service. */
    public function canDeliver(): bool
    {
        return null !== $this->signingKey && '' !== $this->signingKey;
    }

    public function storeFile(UploadedFile $file, string $storageKey, string $mimeType): StoredMedia
    {
        $this->assertConfigured();
        if (!$file->isValid()) {
            throw new \InvalidArgumentException('The uploaded file is invalid.');
        }

        $path = $file->getPathname();
        $size = $file->getSize();
        $checksum = hash_file('sha256', $path);
        $source = @fopen($path, 'rb');
        if (false === $size || false === $checksum || false === $source) {
            throw new \RuntimeException('Failed to read the uploaded file.');
        }

        try {
            $response = $this->client()->request('PUT', $this->filesUrl($storageKey), [
                'headers' => $this->authorization() + [
                    'X-Checksum-Sha256' => $checksum,
                    'Content-Type' => 'application/octet-stream',
                    'Content-Length' => (string) $size,
                ],
                'body' => $source,
                // The service uploads to the remote storage before it answers: a big file takes minutes.
                'timeout' => 1800,
                'max_duration' => 0,
            ]);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (TransportExceptionInterface $exception) {
            throw $this->unavailable(\sprintf('The %s service is not reachable.', $this->serviceName()), $storageKey, $exception->getMessage(), $exception);
        } finally {
            if (\is_resource($source)) {
                fclose($source);
            }
        }

        if (409 === $status) {
            throw new ConflictHttpException('A file with this name already exists.');
        }
        if (201 !== $status) {
            throw $this->unavailable(\sprintf('The %s service did not accept the file.', $this->serviceName()), $storageKey, \sprintf('HTTP %d %s', $status, mb_substr($body, 0, 300)));
        }

        return new StoredMedia($storageKey, $size);
    }

    public function deleteFile(string $storageKey): void
    {
        $this->assertConfigured();

        try {
            $response = $this->client()->request('DELETE', $this->filesUrl($storageKey), ['headers' => $this->authorization(), 'timeout' => 120]);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (TransportExceptionInterface $exception) {
            throw $this->unavailable(\sprintf('The %s service is not reachable.', $this->serviceName()), $storageKey, $exception->getMessage(), $exception);
        }

        // The service answers 204 also for a file that is already gone, so a cleanup can run twice.
        if (204 !== $status && 404 !== $status) {
            throw $this->unavailable(\sprintf('The %s service did not delete the file.', $this->serviceName()), $storageKey, \sprintf('HTTP %d %s', $status, mb_substr($body, 0, 300)));
        }
    }

    /**
     * The address to which /media/{uuid}.{ext} redirects: the service behind nginx, signed, valid until $expires.
     */
    public function signedUrl(string $storageKey, \DateTimeInterface $expires): string
    {
        if (!$this->canDeliver()) {
            throw new HttpException(Response::HTTP_NOT_IMPLEMENTED, \sprintf('%s delivery is not configured: %s_SIGNING_KEY is missing.', $this->serviceName(), $this->envPrefix()));
        }

        $exp = $expires->getTimestamp();
        $signature = hash_hmac('sha256', $storageKey."\n".$exp, (string) $this->signingKey);
        $base = rtrim(null !== $this->publicBaseUrl && '' !== $this->publicBaseUrl ? $this->publicBaseUrl : $this->baseUrl(), '/');

        return \sprintf('%s/%s/%s?exp=%d&sig=%s', $base, $this->deliveryPrefix(), $this->encodeKey($storageKey), $exp, $signature);
    }

    private function assertConfigured(): void
    {
        if (!$this->isConfigured()) {
            throw new HttpException(Response::HTTP_NOT_IMPLEMENTED, \sprintf('%s is not configured: %s_API_KEY is missing.', $this->serviceName(), $this->envPrefix()));
        }
    }

    private function client(): HttpClientInterface
    {
        return $this->httpClient ?? HttpClient::create();
    }

    private function baseUrl(): string
    {
        return rtrim(null !== $this->apiUrl && '' !== $this->apiUrl ? $this->apiUrl : $this->defaultApiUrl(), '/');
    }

    private function filesUrl(string $storageKey): string
    {
        return $this->baseUrl().'/files/'.$this->encodeKey($storageKey);
    }

    private function encodeKey(string $storageKey): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $storageKey)));
    }

    /**
     * @return array<string, string>
     */
    private function authorization(): array
    {
        return ['Authorization' => 'Bearer '.$this->apiKey];
    }

    private function unavailable(string $message, string $storageKey, string $reason, ?\Throwable $previous = null): HttpException
    {
        $this->logger->error('{service} service error: {reason}', ['service' => $this->serviceName(), 'reason' => $reason, 'storage_key' => $storageKey]);

        return new HttpException(Response::HTTP_BAD_GATEWAY, $message, $previous);
    }
}
