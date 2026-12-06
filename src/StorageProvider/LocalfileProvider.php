<?php

namespace App\StorageProvider;

use App\Dto\StoredMedia;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The "local" storage: files in the uploads/ directory of the project, outside public/.
 * MediaController::getFile() delivers them.
 */
final readonly class LocalfileProvider implements StorageProviderInterface
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')] private string $projectDir,
    ) {
    }

    public function storeFile(UploadedFile $file, string $storageKey, string $mimeType): StoredMedia
    {
        if (!$file->isValid()) {
            throw new \InvalidArgumentException('The uploaded file is invalid.');
        }

        $segments = explode('/', $storageKey);
        self::assertSafeSegments($segments);
        $filename = array_pop($segments);

        $directory = $this->projectDir;
        foreach (array_merge(['uploads'], $segments) as $segment) {
            $directory .= DIRECTORY_SEPARATOR.$segment;
            if (is_link($directory)) {
                throw new \RuntimeException('Upload directories must not be symbolic links.');
            }
            if (!is_dir($directory) && !@mkdir($directory, 0755) && !is_dir($directory)) {
                throw new \RuntimeException('Failed to create upload directory.');
            }
            if (is_link($directory)) {
                throw new \RuntimeException('Upload directories must not be symbolic links.');
            }
        }

        $expectedSize = $file->getSize();
        if (false === $expectedSize) {
            throw new \RuntimeException('Failed to determine the uploaded file size.');
        }
        $source = @fopen($file->getPathname(), 'rb');
        if (false === $source) {
            throw new \RuntimeException('Failed to read the uploaded file.');
        }

        $destinationPath = $directory.DIRECTORY_SEPARATOR.$filename;
        $destination = @fopen($destinationPath, 'xb');
        if (false === $destination) {
            fclose($source);
            if (file_exists($destinationPath) || is_link($destinationPath)) {
                throw new ConflictHttpException('A file with this name already exists.');
            }
            throw new \RuntimeException('Failed to create the uploaded file; it may already exist.');
        }

        try {
            $size = stream_copy_to_stream($source, $destination);
            if (false === $size || $size !== $expectedSize || !fflush($destination)) {
                throw new \RuntimeException('Failed to write the uploaded file.');
            }
        } catch (\Throwable $exception) {
            fclose($destination);
            fclose($source);
            if (!unlink($destinationPath)) {
                throw new \RuntimeException('Failed to remove a partially written upload.', previous: $exception);
            }
            throw $exception;
        }

        fclose($destination);
        fclose($source);

        return new StoredMedia($storageKey, $size);
    }

    public function deleteFile(string $storageKey): void
    {
        $segments = explode('/', $storageKey);
        self::assertSafeSegments($segments);

        $path = $this->projectDir.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $segments);
        if (is_link($path)) {
            throw new \RuntimeException('Stored files must not be symbolic links.');
        }
        if (is_file($path) && !unlink($path)) {
            throw new \RuntimeException('Failed to delete the stored file.');
        }
    }

    /**
     * Returns the absolute path of a stored file, or null when the file does not exist.
     * realpath() resolves links, so the check below also catches a link that points out of the uploads directory.
     */
    public function localPath(string $storageKey): ?string
    {
        $segments = explode('/', $storageKey);
        self::assertSafeSegments($segments);

        $root = realpath($this->projectDir.DIRECTORY_SEPARATOR.'uploads');
        $path = realpath($this->projectDir.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $segments));
        if (false === $root || false === $path || !is_file($path) || !str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $path;
    }

    /**
     * Allows only plain names, so a path or a storage key cannot leave the uploads directory.
     *
     * @param list<string> $segments
     */
    private static function assertSafeSegments(array $segments): void
    {
        foreach ($segments as $segment) {
            if (!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_-]*(?:\.[a-zA-Z0-9_-]+)*\z/D', $segment)
                || preg_match('/\A(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|\z)/i', $segment)) {
                throw new \InvalidArgumentException('Invalid upload path or filename.');
            }
        }
    }
}
