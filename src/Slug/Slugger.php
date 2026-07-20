<?php

declare(strict_types=1);

namespace App\Slug;

final class Slugger
{
    public function slugify(string $title): string
    {
        $slug = strtolower($title);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');

        return $slug;
    }

    public function generate(string $title, string $fallback = 'untitled'): string
    {
        $slug = $this->slugify($title);

        return $slug !== '' ? $slug : $fallback;
    }
}
