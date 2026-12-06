<?php

namespace App\Enum;

/**
 * Where a media file is stored. The values are the keys of StorageProviderRegistry.
 */
enum StorageType: string
{
    /** LocalfileProvider: the uploads/ directory of the project. */
    case Local = 'local';
    case Google = 'google';
    case Terabox = 'terabox';
    case Filen = 'filen';
}
