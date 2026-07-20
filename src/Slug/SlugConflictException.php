<?php

declare(strict_types=1);

namespace App\Slug;

use App\Content\ContentType;
use RuntimeException;

/**
 * Thrown when a slug is already spoken for by a different content item of the
 * same type. Surfaces as a 422 with a per-field error rather than a 500.
 */
final class SlugConflictException extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly ContentType $type,
        public readonly string $slug,
    ) {
        parent::__construct($message);
    }

    public static function takenByCurrentSlug(ContentType $type, string $slug): self
    {
        return new self(
            sprintf('Slug "%s" is already in use by another %s.', $slug, $type->value),
            $type,
            $slug,
        );
    }

    public static function takenByHistory(ContentType $type, string $slug): self
    {
        return new self(
            sprintf(
                'Slug "%s" was previously used by another %s and stays reserved so its old URLs keep redirecting.',
                $slug,
                $type->value,
            ),
            $type,
            $slug,
        );
    }
}
