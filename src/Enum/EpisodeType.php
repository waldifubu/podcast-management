<?php

namespace App\Enum;

/**
 * Values of the itunes:episodeType tag.
 */
enum EpisodeType: string
{
    case Full = 'full';
    case Trailer = 'trailer';
    case Bonus = 'bonus';
}
