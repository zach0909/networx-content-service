<?php

declare(strict_types=1);

namespace App\Slug;

use App\Content\ContentType;
use PDO;
use PDOException;

final class SlugService
{
    /** MySQL SQLSTATE for integrity constraint violation (duplicate key). */
    private const SQLSTATE_INTEGRITY_VIOLATION = '23000';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Slugger $slugger,
    ) {
    }

    public function assign(int $contentId, ContentType $type, string $title): string
    {
        $this->assertInTransaction(__METHOD__);

        $slug = $this->slugger->generate($title);

        $this->insertSlug($contentId, $type, $slug);

        $this->writeCurrentSlugCache($contentId, $slug);

        return $slug;
    }

    public function rename(int $contentId, ContentType $type, string $newSlug): string
    {
        $this->assertInTransaction(__METHOD__);

        $slug = $this->normaliseRequested($newSlug);

        $stmt = $this->pdo->prepare(
            'SELECT id, slug FROM content_slugs
              WHERE content_id = :content_id AND enabled = 1
              FOR UPDATE'
        );
        $stmt->execute(['content_id' => $contentId]);
        $current = $stmt->fetch(PDO::FETCH_ASSOC);

        // if renaming to current slug, just send back the slug
        if ($current !== false && $current['slug'] === $slug) {
            return $slug;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, content_id FROM content_slugs
              WHERE type = :type AND slug = :slug
              FOR UPDATE'
        );
        $stmt->execute(['type' => $type->value, 'slug' => $slug]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($current !== false) {
            $this->demote((int) $current['id']);
        }

        if ($existing !== false) {
            if ((int) $existing['content_id'] !== $contentId) {
                throw SlugConflictException::takenByHistory($type, $slug);
            }

            $this->promote((int) $existing['id']);
        } else {
            $this->insertSlug($contentId, $type, $slug);
        }

        $this->writeCurrentSlugCache($contentId, $slug);

        return $slug;
    }

    public function resolve(ContentType $type, string $slug): SlugResolution
    {
        $stmt = $this->pdo->prepare(
            'SELECT cs.content_id, cs.enabled, c.current_slug, c.deleted_at
               FROM content_slugs cs
               JOIN content c ON c.id = cs.content_id
              WHERE cs.type = :type AND cs.slug = :slug'
        );
        $stmt->execute(['type' => $type->value, 'slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return SlugResolution::notFound();
        }

        $contentId = (int) $row['content_id'];

        if ($row['deleted_at'] !== null) {
            return SlugResolution::gone($contentId);
        }

        if ((int) $row['enabled'] === 1) {
            return SlugResolution::current($contentId);
        }

        return SlugResolution::redirect($contentId, $type, (string) $row['current_slug']);
    }

    private function normaliseRequested(string $requested): string
    {
        $slug = $this->slugger->slugify($requested);

        if (!$this->slugger->isValid($slug)) {
            throw new \InvalidArgumentException(
                sprintf('"%s" does not reduce to a valid slug.', $requested)
            );
        }

        return $slug;
    }

    private function demote(int $slugRowId): void
    {
        $stmt = $this->pdo->prepare('UPDATE content_slugs SET enabled = 0 WHERE id = :id');
        $stmt->execute(['id' => $slugRowId]);
    }

    private function promote(int $slugRowId): void
    {
        $stmt = $this->pdo->prepare('UPDATE content_slugs SET enabled = 1 WHERE id = :id');
        $stmt->execute(['id' => $slugRowId]);
    }

    private function insertSlug(int $contentId, ContentType $type, string $slug): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO content_slugs (content_id, type, slug, enabled)
             VALUES (:content_id, :type, :slug, 1)'
        );

        try {
            $stmt->execute([
                'content_id' => $contentId,
                'type' => $type->value,
                'slug' => $slug,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === self::SQLSTATE_INTEGRITY_VIOLATION) {
                throw SlugConflictException::takenByCurrentSlug($type, $slug);
            }

            throw $e;
        }
    }

    private function writeCurrentSlugCache(int $contentId, string $slug): void
    {
        $stmt = $this->pdo->prepare('UPDATE content SET current_slug = :slug WHERE id = :id');
        $stmt->execute(['slug' => $slug, 'id' => $contentId]);
    }

    private function assertInTransaction(string $method): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new \LogicException($method . '() must be called inside a transaction.');
        }
    }
}
