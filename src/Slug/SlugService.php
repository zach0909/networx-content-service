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

    /**
     * content.current_slug and the slug row must land together or the cache
     * lies. Callers own the transaction because the content row usually changes
     * in the same breath.
     */
    private function assertInTransaction(string $method): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new \LogicException($method . '() must be called inside a transaction.');
        }
    }
}
