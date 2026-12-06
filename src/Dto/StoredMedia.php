<?php

namespace App\Dto;

final readonly class StoredMedia
{
    public function __construct(
        public string $storageKey,
        public int $sizeInBytes,
    ) {
    }
}
