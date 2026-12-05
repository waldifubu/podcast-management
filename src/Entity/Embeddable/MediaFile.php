<?php

namespace App\Entity\Embeddable;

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
        public readonly string $storageKey,

        #[ORM\Column(length: 255)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public readonly string $originalFilename,

        #[ORM\Column(length: 127)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 127)]
        public readonly string $mimeType,

        #[ORM\Column(type: Types::BIGINT)]
        #[Assert\PositiveOrZero]
        public readonly int $sizeInBytes,

        /** SHA-256 of the file content, as 64 lowercase hex characters. */
        #[ORM\Column(length: 64, options: ['fixed' => true])]
        #[Assert\Regex('/^[0-9a-f]{64}$/')]
        public readonly string $checksum,
    ) {
    }
}
