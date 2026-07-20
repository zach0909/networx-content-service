<?php

declare(strict_types=1);

namespace App\Content;

enum ContentType: string
{
    case Article = 'article';
    case BlogPost = 'blog_post';
    case Experience = 'experience';
    case CostGuide = 'cost_guide';

    /**
     * The URL prefix this type lives under, e.g. /articles/how-to-paint-a-wall.
     */
    public function urlPrefix(): string
    {
        return match ($this) {
            self::Article => 'articles',
            self::BlogPost => 'blog-posts',
            self::Experience => 'experiences',
            self::CostGuide => 'cost-guides',
        };
    }

    public static function fromUrlPrefix(string $prefix): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->urlPrefix() === $prefix) {
                return $case;
            }
        }

        return null;
    }

    public function canonicalUrl(string $slug): string
    {
        return '/' . $this->urlPrefix() . '/' . $slug;
    }
}
