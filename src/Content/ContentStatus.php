<?php

declare(strict_types=1);

namespace App\Content;

/**
 * The publication state of a content item, mirroring the content.status column
 * ENUM('draft', 'published'). New items default to Draft.
 */
enum ContentStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
