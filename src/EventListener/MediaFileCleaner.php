<?php

namespace App\EventListener;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Entity\Radioplay;
use App\StorageProvider\StorageProviderRegistry;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Events;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Deletes the stored file of every removed Cover or Radioplay, at the storage that holds it (MediaFile::$storage).
 * This covers a replaced cover (orphanRemoval) as well as a deleted episode or series.
 *
 * The files are deleted in postFlush, after the transaction was committed: if the database rejects the change,
 * the files stay. A failed delete is logged and does not fail the request, because the database is already
 * consistent and an orphaned file is harmless.
 */
#[AsDoctrineListener(event: Events::postRemove)]
#[AsDoctrineListener(event: Events::postFlush)]
final class MediaFileCleaner
{
    /** @var list<MediaFile> */
    private array $removed = [];

    public function __construct(
        // A locator, so the registry (and the storage clients behind it) is created only when a file is deleted.
        // The listener itself runs on every flush.
        #[AutowireLocator([StorageProviderRegistry::class])]
        private readonly ContainerInterface $services,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $entity = $args->getObject();
        if ($entity instanceof Cover || $entity instanceof Radioplay) {
            $this->removed[] = $entity->file;
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        $files = $this->removed;
        $this->removed = [];
        if ([] === $files) {
            return;
        }
        $providers = $this->services->get(StorageProviderRegistry::class);

        foreach ($files as $file) {
            try {
                $providers->get($file->storage)->deleteFile($file->storageKey);
            } catch (\Throwable $exception) {
                $this->logger->warning('The stored file {storage}:{key} could not be deleted: {message}', [
                    'storage' => $file->storage->value,
                    'key' => $file->storageKey,
                    'message' => $exception->getMessage(),
                ]);
            }
        }
    }
}
