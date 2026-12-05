<?php

namespace App\Enum;

enum PublicationStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
