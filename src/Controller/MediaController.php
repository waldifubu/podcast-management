<?php

namespace App\Controller;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Entity\Episode;
use App\Entity\Radioplay;
use App\Entity\Series;
use App\Enum\StorageType;
use App\Processor\CoverProcessor;
use App\Processor\InvalidMediaException;
use App\Service\InvalidUploadPathException;
use App\Service\MediaUploader;
use App\Service\MediaUrlResolver;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Uploads covers and delivers media files. The radioplay upload comes later and will use the same flow
 * (MediaUploader with RadioplayProcessor).
 */
final class MediaController extends AbstractController
{
    /**
     * Uploads the cover of a series and replaces the old one. Multipart fields: "file", "_token", "storage" ("h3", "google" or "terabox") and "path" (folder below the storage root). All are required.
     */
    #[Route('/api/series/{id}/cover', name: 'api_series_cover_upload', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('media', tokenKey: '_token')]
    public function uploadSeriesCover(Series $series, Request $request, CoverProcessor $coverProcessor, StorageProviderRegistry $providers, MediaUploader $uploader, EntityManagerInterface $entityManager, MediaUrlResolver $urls): JsonResponse
    {
        return $this->uploadCover($request, $coverProcessor, $providers, $uploader, $entityManager, $urls, static function (Cover $cover) use ($series): ?Cover {
            $old = $series->cover;
            $series->cover = $cover;

            return $old;
        });
    }

    /**
     * Uploads the cover of an episode and replaces the old one. Multipart fields: "file", "_token", "storage" ("h3", "google" or "terabox") and "path" (folder below the storage root). All are required.
     */
    #[Route('/api/episodes/{id}/cover', name: 'api_episode_cover_upload', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('media', tokenKey: '_token')]
    public function uploadEpisodeCover(Episode $episode, Request $request, CoverProcessor $coverProcessor, StorageProviderRegistry $providers, MediaUploader $uploader, EntityManagerInterface $entityManager, MediaUrlResolver $urls): JsonResponse
    {
        return $this->uploadCover($request, $coverProcessor, $providers, $uploader, $entityManager, $urls, static function (Cover $cover) use ($episode): ?Cover {
            $old = $episode->cover;
            $episode->cover = $cover;

            return $old;
        });
    }

    /**
     * The new file is stored and saved first; the old file is deleted only after that (MediaFileCleaner,
     * after the commit), at the storage that holds it. So a failed upload never leaves the episode without a cover.
     *
     * @param \Closure(Cover): ?Cover $attach sets the new cover and returns the old one
     */
    private function uploadCover(Request $request, CoverProcessor $coverProcessor, StorageProviderRegistry $providers, MediaUploader $uploader, EntityManagerInterface $entityManager, MediaUrlResolver $urls, \Closure $attach): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['violations' => [['propertyPath' => 'file', 'title' => 'Please select an image.']]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $storageValue = $request->request->getString('storage');
        $storage = StorageType::tryFrom($storageValue);
        if (null === $storage) {
            $message = '' === $storageValue ? 'Please select a storage.' : 'Unknown storage provider.';

            return new JsonResponse(['violations' => [['propertyPath' => 'storage', 'title' => $message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $provider = $providers->get($storage);

        try {
            /** @var Cover $cover */
            $cover = $uploader->upload($file, $coverProcessor, $provider, $storage, $request->request->getString('path'));
        } catch (InvalidUploadPathException $exception) {
            return new JsonResponse(['violations' => [['propertyPath' => 'path', 'title' => $exception->getMessage()]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (InvalidMediaException $exception) {
            return new JsonResponse(['violations' => [['propertyPath' => 'file', 'title' => $exception->getMessage()]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (HttpExceptionInterface $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], $exception->getStatusCode(), $exception->getHeaders());
        }

        $old = $attach($cover);
        // Load the old cover now: orphanRemoval deletes its row in the flush, and MediaFileCleaner reads its file
        // afterwards. A lazy proxy could not load it any more.
        $old?->file;
        try {
            $entityManager->flush();
        } catch (\Throwable $exception) {
            // The file is stored, but the database does not know it: remove it again.
            $provider->deleteFile($cover->file->storageKey);
            throw $exception;
        }

        return new JsonResponse($urls->describeCover($cover), Response::HTTP_CREATED);
    }

    /**
     * Delivers the file of a cover or a radioplay, by the id of the entity. MediaUrlResolver links here.
     * h3 and google stream the file (google can redirect to a signed URL instead), terabox answers 501 for now.
     */
    #[Route('/api/file/{uuid}', name: 'get_file', requirements: ['uuid' => Requirement::UUID], methods: [Request::METHOD_GET])]
    public function getFile(Request $request, string $uuid, EntityManagerInterface $entityManager, StorageProviderRegistry $providers): Response
    {
        $media = $entityManager->find(Cover::class, $uuid) ?? $entityManager->find(Radioplay::class, $uuid);
        if (null === $media) {
            throw $this->createNotFoundException('The file does not exist.');
        }

        $file = $media->file;
        $provider = $providers->get($file->storage);
        if ($provider instanceof GoogleCloudStorageProvider) {
            return $this->googleFile($request, $provider, $file);
        }

        if (!$provider instanceof LocalfileProvider) {
            return new JsonResponse(['error' => \sprintf('Delivering files from "%s" is not implemented.', $file->storage->value)], Response::HTTP_NOT_IMPLEMENTED);
        }

        $path = $provider->localPath($file->storageKey);
        if (null === $path) {
            throw $this->createNotFoundException('The file is missing in the storage.');
        }

        $response = new BinaryFileResponse($path, headers: [
            'Content-Type' => $file->mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ], public: true, contentDisposition: HeaderUtils::DISPOSITION_INLINE, autoEtag: false, autoLastModified: true);
        // The checksum identifies the content, so it is a strong ETag. A new upload gets a new entity and URL.
        $response->setEtag($file->checksum);
        $response->setMaxAge(86400);

        $response->headers->set('Content-Type', $file->mimeType);
        $response->headers->set('Content-Length', (string) $file->sizeInBytes);

        $response->setContentDisposition(
            HeaderUtils::DISPOSITION_INLINE,
            $file->originalFilename,
            self::asciiFilename($file->originalFilename),
        );
        $response->isNotModified($request);

        return $response;
    }

    /**
     * Streams a Google object through the app, which works with every kind of credentials.
     * With GOOGLE_SIGNED_URLS=1 it redirects to a 15-minute signed URL instead: the client then downloads from Google
     * directly, but signing needs a service account key.
     */
    private function googleFile(Request $request, GoogleCloudStorageProvider $provider, MediaFile $file): Response
    {
        if ($provider->usesSignedUrls()) {
            $response = new RedirectResponse($provider->signedUrl($file->storageKey, new \DateTimeImmutable('+15 minutes')));
            $response->setPrivate();
            $response->setMaxAge(600);
            $response->headers->set('X-Content-Type-Options', 'nosniff');

            return $response;
        }

        $response = new StreamedResponse(headers: [
            'Content-Type' => $file->mimeType,
            'Content-Length' => (string) $file->sizeInBytes,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPublic();
        $response->setMaxAge(86400);
        $response->setEtag($file->checksum);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_INLINE,
            $file->originalFilename,
            self::asciiFilename($file->originalFilename),
        ));
        // Answer 304 before the download starts: the checksum in the database is enough to compare.
        if ($response->isNotModified($request)) {
            return $response;
        }

        $stream = $provider->openStream($file->storageKey);
        if (null === $stream) {
            throw $this->createNotFoundException('The file is missing in the storage.');
        }

        $response->setCallback(static function () use ($stream): void {
            while (!$stream->eof()) {
                echo $stream->read(64 * 1024);
                flush();
            }
            $stream->close();
        });

        return $response;
    }

    /** The fallback file name for clients that do not read the UTF-8 file name of Content-Disposition. */
    private static function asciiFilename(string $filename): string
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?? '';

        return '' === trim($ascii, '_.') ? 'file' : $ascii;
    }
}
