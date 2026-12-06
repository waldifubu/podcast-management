<?php

namespace App\Enum;

/**
 * Where a media file is stored. The values are the keys of StorageProviderRegistry.
 */
enum StorageType: string
{
    /** LocalfileProvider: the uploads/ directory of the project. */
    case H3 = 'h3';
    case Google = 'google';
    case Terabox = 'terabox';
}
