<?php

declare(strict_types=1);

namespace App\Author;

use PDO;
use RuntimeException;

/**
 * Owns author persistence. Small by design: authors are just a name and an
 * optional photo. Nothing here knows about HTTP — callers get a plain array
 * back on success or an InvalidAuthorException on bad input.
 */
final class AuthorService
{
    public function __construct(
        private readonly PDO $pdo,
    ) {
    }

    /**
     * Create an author. Returns its representation.
     *
     * @param array<string, mixed> $input Decoded request body.
     * @return array<string, mixed>
     *
     * @throws InvalidAuthorException when the input violates a business rule.
     */
    public function create(array $input): array
    {
        if (!isset($input['name']) || $input['name'] === '') {
            throw new InvalidAuthorException('Missing required field: name');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO authors (name, photo_url) VALUES (:name, :photo_url)'
        );
        $stmt->execute([
            'name' => $input['name'],
            'photo_url' => $input['photo_url'] ?? null,
        ]);

        $author = $this->get((int) $this->pdo->lastInsertId());

        // The row was just inserted on this connection, so it must exist.
        return $author ?? throw new RuntimeException('Author disappeared immediately after insert.');
    }

    /**
     * Fetch a single author by id, or null when none exists.
     *
     * @return array<string, mixed>|null
     */
    public function get(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, photo_url, created_at, updated_at FROM authors WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'photo_url' => $row['photo_url'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
