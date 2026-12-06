<?php

namespace App\Entity\Embeddable;

use App\Enum\StorageType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A file in the media storage. Radioplay and Cover embed it.
 *
 * The storage key identifies the object in the (later S3-compatible) storage. URLs are never stored,
 * because they depend on the storage host and can expire. The application builds them when it needs them.
 */
#[ORM\Embeddable]
final class MediaFile
{
    public function __construct(
        #[ORM\Column(length: 1024)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 1024)]
        public string $storageKey,

        #[ORM\Column(length: 255)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $originalFilename,

        #[ORM\Column(length: 127)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 127)]
        public string $mimeType,

        #[ORM\Column(type: Types::BIGINT)]
        #[Assert\PositiveOrZero]
        public int    $sizeInBytes,

        /** SHA-256 of the file content, as 64 lowercase hex characters. */
        #[ORM\Column(length: 64, options: ['fixed' => true])]
        #[Assert\Regex('/^[0-9a-f]{64}$/')]
        public string $checksum,

        /** The storage provider that holds the file. The storage key only identifies the file inside it. */
        #[ORM\Column(length: 20, enumType: StorageType::class, options: ['default' => 'local'])]
        public StorageType $storage,
    ) {
    }
}
