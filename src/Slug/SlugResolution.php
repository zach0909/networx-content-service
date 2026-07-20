<?php

declare(strict_types=1);

namespace App\Slug;

use App\Content\ContentType;

enum SlugResolutionStatus
{
    /** Slug is the item's live slug — serve the content (200). */
    case Current;
    /** Slug is retired but reserved — 301 to the canonical URL. */
    case Redirect;
    /** Slug has never existed for this type — 404. */
    case NotFound;
    /** Slug resolves to soft-deleted content — 410 Gone. */
    case Gone;
}

/**
 * The outcome of resolving a URL to a content item. Deliberately models four
 * outcomes rather than the naive found/not-found pair: the redirect case is the
 * entire point of keeping slug history, and the gone case is what soft deletes
 * buy us.
 */
final class SlugResolution
{
    private function __construct(
        public readonly SlugResolutionStatus $status,
        public readonly ?int $contentId = null,
        public readonly ?string $canonicalUrl = null,
    ) {
    }

    public static function current(int $contentId): self
    {
        return new self(SlugResolutionStatus::Current, $contentId);
    }

    public static function redirect(int $contentId, ContentType $type, string $currentSlug): self
    {
        return new self(
            SlugResolutionStatus::Redirect,
            $contentId,
            $type->canonicalUrl($currentSlug),
        );
    }

    public static function notFound(): self
    {
        return new self(SlugResolutionStatus::NotFound);
    }

    public static function gone(int $contentId): self
    {
        return new self(SlugResolutionStatus::Gone, $contentId);
    }
}
