<?php

namespace App\Enum;

/**
 * Values of the itunes:type tag.
 * See https://podcasters.apple.com/support/823-podcast-requirements.
 */
enum SeriesType: string
{
    /** Listeners can start with any episode. Apps show the newest episode first. */
    case Episodic = 'episodic';

    /** Listeners start with the first episode. Apps show the oldest episode first. */
    case Serial = 'serial';
}
