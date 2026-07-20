<?php

declare(strict_types=1);

namespace Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Base class for tests that hit a real MySQL. These are integration tests on
 * purpose: every invariant worth testing here (unique index behaviour, FOR
 * UPDATE, CHECK constraints, transaction rollback) lives in the database, so a
 * mocked PDO would only ever assert that the mock does what I told it to.
 *
 * Requires the mysql_test service: docker compose up -d --wait
 */
abstract class DatabaseTestCase extends TestCase
{
    protected static ?PDO $sharedPdo = null;

    protected PDO $pdo;

    public static function setUpBeforeClass(): void
    {
        self::$sharedPdo ??= self::connect();
    }

    protected function setUp(): void
    {
        $this->pdo = self::$sharedPdo;
        $this->truncateAll();
        $this->seedReferenceData();
    }

    protected function tearDown(): void
    {
        // A test that fails mid-transaction would otherwise leave the connection
        // in a transactional state and cascade failures into every later test.
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    private static function connect(): PDO
    {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3308';
        $name = getenv('DB_NAME') ?: 'content_service_test';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS') ?: 'root';

        try {
            return new PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name),
                $user,
                $pass,
                [
                    // Duplicate-key handling in SlugService depends on PDO
                    // throwing rather than returning false.
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ],
            );
        } catch (\PDOException $e) {
            self::fail(
                "Could not connect to the test database at {$host}:{$port}.\n" .
                "Start it with: docker compose up -d --wait\n" .
                "Underlying error: " . $e->getMessage()
            );
        }
    }

    private function truncateAll(): void
    {
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        foreach (
            [
                'content_slugs',
                'blog_post_details',
                'experience_details',
                'cost_guide_details',
                'content',
                'authors',
                'industries',
                'contractors',
            ] as $table
        ) {
            $this->pdo->exec("TRUNCATE TABLE {$table}");
        }

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function seedReferenceData(): void
    {
        $this->pdo->exec("INSERT INTO authors (id, name) VALUES (1, 'Test Author')");
        $this->pdo->exec("INSERT INTO industries (id, name) VALUES (1, 'Roofing')");
        $this->pdo->exec("INSERT INTO contractors (id, name) VALUES (1, 'Acme Roofing')");
    }

    /**
     * Insert a bare content row. Deliberately does NOT go through SlugService —
     * tests that exercise slug assignment need a slug-less item to act on.
     */
    protected function insertContent(
        string $type = 'article',
        string $title = 'How to Paint a Wall',
        string $status = 'draft',
        ?string $publishedAt = null,
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO content (type, title, author_id, status, published_at)
             VALUES (:type, :title, 1, :status, :published_at)'
        );
        $stmt->execute([
            'type' => $type,
            'title' => $title,
            'status' => $status,
            'published_at' => $publishedAt,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    protected function currentSlugCache(int $contentId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT current_slug FROM content WHERE id = :id');
        $stmt->execute(['id' => $contentId]);

        $value = $stmt->fetchColumn();

        return $value === false || $value === null ? null : (string) $value;
    }

    /**
     * @return list<array{slug: string, enabled: int}>
     */
    protected function slugRows(int $contentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT slug, enabled FROM content_slugs WHERE content_id = :id ORDER BY id'
        );
        $stmt->execute(['id' => $contentId]);

        return $stmt->fetchAll();
    }
}
