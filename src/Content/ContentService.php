<?php

declare(strict_types=1);

namespace App\Content;

use App\Slug\SlugResolution;
use App\Slug\SlugService;
use PDO;
use Throwable;

final class ContentService
{
    private const BASIC_CONTENT_ITEM_SELECT_QUERY =
        'SELECT c.id, c.type, c.title, c.body, c.status, c.current_slug,
                c.meta_data, c.published_at, c.created_at, c.updated_at,
                c.author_id, a.name AS author_name
           FROM content c
           JOIN authors a ON a.id = c.author_id';

    public function __construct(
        private readonly PDO $pdo,
        private readonly SlugService $slugService,
    ) {
    }

    /**
     * @param array<string, mixed> $input Decoded request body.
     * @return array{id: int, slug: string}
     *
     * @throws InvalidContentException
     */
    public function create(array $input): array
    {
        //returns content type
        $type = $this->validate($input);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO content (type, title, body, author_id, status, meta_data, published_at)
                 VALUES (:type, :title, :body, :author_id, :status, :meta_data, :published_at)'
            );
            $stmt->execute([
                'type' => $type->value,
                'title' => $input['title'],
                'body' => $input['body'] ?? null,
                'author_id' => (int) $input['author_id'],
                'status' => $input['status'],
                'meta_data' => isset($input['meta_data']) ? json_encode($input['meta_data']) : null,
                'published_at' => $input['published_at'] ?? null,
            ]);
            $contentId = (int) $this->pdo->lastInsertId();

            $this->insertSecondaryDetails($contentId, $type, $input);

            $slug = $this->slugService->assign($contentId, $type, (string) $input['title']);

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return ['id' => $contentId, 'slug' => $slug];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(self::BASIC_CONTENT_ITEM_SELECT_QUERY . ' WHERE c.id = :id AND c.deleted_at IS NULL');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        $type = ContentType::from((string) $row['type']);
        $primaryDetails = $this->presentBaseRow($row);
        $secondaryDetails = $this->fetchSecondaryDetails($id, $type);
        $allData = array_merge($primaryDetails, $secondaryDetails);
        return $allData;
    }

    /**
     * List content items, newest first, optionally filtered by type. Excludes
     * soft-deleted items, and (for non-admins) drafts.
     *
     * @param string|null $type Optional type filter from the query string.
     * @return list<array<string, mixed>>
     *
     * @throws InvalidContentException when a type filter is given but invalid.
     */
    public function list(?string $type = null): array
    {
        $sql = self::BASIC_CONTENT_ITEM_SELECT_QUERY . ' WHERE c.deleted_at IS NULL';
        $params = [];

        //User type would be checked off of session cookies, 
        //just faking it here for the sake of presentation
        $isAdmin = false;
        if (!$isAdmin) {
            $sql .= " AND c.status = '" . ContentStatus::Published->value . "'";
        }

        if ($type !== null && $type !== '') {
            if (ContentType::tryFrom($type) === null) {
                throw new InvalidContentException('Invalid content type');
            }
            $sql .= ' AND c.type = :type';
            $params['type'] = $type;
        }

        $sql .= ' ORDER BY c.created_at DESC, c.id DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = $stmt->fetchAll();

        $items = [];
        foreach ($results as $row) {
            $items[] = $this->presentBaseRow($row);
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function presentBaseRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'type' => $row['type'],
            'title' => $row['title'],
            'body' => $row['body'],
            'status' => $row['status'],
            'slug' => $row['current_slug'],
            'author' => [
                'id' => (int) $row['author_id'],
                'name' => $row['author_name'],
            ],
            'meta_data' => $row['meta_data'] !== null ? json_decode((string) $row['meta_data'], true) : null,
            'published_at' => $row['published_at'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }

    /**
     * @param array<string, mixed> $input Decoded request body.
     * @return array<string, mixed>|null
     *
     * @throws InvalidContentException
     */
    public function update(int $id, array $input): ?array
    {
        $existingType = $this->getContentTypeFromContentId($id);
        if ($existingType === null) {
            return null;
        }

        $type = $this->validate($input);

        if ($type !== $existingType) {
            throw new InvalidContentException('Content type cannot be changed');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE content
                    SET title = :title, body = :body, author_id = :author_id,
                        status = :status, meta_data = :meta_data, published_at = :published_at
                  WHERE id = :id'
            );
            $stmt->execute([
                'title' => $input['title'],
                'body' => $input['body'] ?? null,
                'author_id' => (int) $input['author_id'],
                'status' => $input['status'],
                'meta_data' => isset($input['meta_data']) ? json_encode($input['meta_data']) : null,
                'published_at' => $input['published_at'] ?? null,
                'id' => $id,
            ]);

            $this->updateSecondaryDetails($id, $type, $input);

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        //this might be overkill, worth knowing if consumer wants all the data back after the update
        return $this->getById($id);
    }


    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE content SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() > 0;
    }

    /**
     *
     * @return array{id: int, slug: string}|null
     *
     * @throws InvalidContentException when the slug is missing.
     * @throws \InvalidArgumentException when the slug is malformed.
     * @throws \App\Slug\SlugConflictException when the slug is taken by another item.
     */
    public function changeSlug(int $id, mixed $newSlug): ?array
    {
        $type = $this->getContentTypeFromContentId($id);
        if ($type === null) {
            return null;
        }

        if (!is_string($newSlug) || trim($newSlug) === '') {
            throw new InvalidContentException('Missing required field: slug');
        }

        $this->pdo->beginTransaction();
        try {
            $slug = $this->slugService->rename($id, $type, $newSlug);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return ['id' => $id, 'slug' => $slug];
    }

    /**
     * Resolve a (type, slug) pair to a resolution outcome (serve / redirect /
     * 404 / gone). The controller maps the outcome to an HTTP response.
     */
    public function resolve(ContentType $type, string $slug): SlugResolution
    {
        return $this->slugService->resolve($type, $slug);
    }

    /**
     *
     * @param array<string, mixed> $input
     *
     * @throws InvalidContentException
     */
    private function validate(array $input): ContentType
    {
        $required_fields = ['type', 'title', 'author_id', 'status'];
        $missing = [];
        foreach ($required_fields as $field) {
            if (!isset($input[$field]) || $input[$field] === '') {
                $missing[] = $field;
            }
        }
        if ($missing !== []) {
            throw new InvalidContentException('Missing required field(s): ' . implode(', ', $missing));
        }

        $type = ContentType::tryFrom((string) $input['type']);
        if ($type === null) {
            throw new InvalidContentException('Invalid content type');
        }

        if (ContentStatus::tryFrom((string) $input['status']) === null) {
            throw new InvalidContentException('Invalid status');
        }

        if (!$this->exists('authors', (int) $input['author_id'])) {
            throw new InvalidContentException('Author does not exist');
        }

        $this->validateDetails($type, $input);

        return $type;
    }

    /**
     * Validate the extra fields the type needs for its details table.
     *
     * @param array<string, mixed> $input
     *
     * @throws InvalidContentException
     */
    private function validateDetails(ContentType $type, array $input): void
    {
        switch ($type) {
            case ContentType::BlogPost:
                if (empty($input['industry'])) {
                    throw new InvalidContentException('Missing required field: industry');
                }
                break;

            case ContentType::Experience:
                if (empty($input['contractor_id'])) {
                    throw new InvalidContentException('Missing required field: contractor_id');
                }
                if (!$this->exists('contractors', (int) $input['contractor_id'])) {
                    throw new InvalidContentException('Contractor does not exist');
                }
                break;

            case ContentType::CostGuide:
                foreach (['min_cost', 'max_cost'] as $field) {
                    if (!isset($input[$field]) || $input[$field] === '') {
                        throw new InvalidContentException('Missing required field: ' . $field);
                    }
                    if (!is_numeric($input[$field])) {
                        throw new InvalidContentException($field . ' must be numeric');
                    }
                }
                if ((float) $input['min_cost'] < 0) {
                    throw new InvalidContentException('min_cost must cannot be negative');
                }
                if ((float) $input['min_cost'] > (float) $input['max_cost']) {
                    throw new InvalidContentException('min_cost cannot be more than max_cost');
                }
                break;

            case ContentType::Article:
                break;
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    private function insertSecondaryDetails(int $contentId, ContentType $type, array $input): void
    {
        switch ($type) {
            case ContentType::BlogPost:
                $industryId = $this->resolveIndustryId((string) $input['industry']);
                $stmt = $this->pdo->prepare(
                    'INSERT INTO blog_post_details (content_id, industry_id)
                     VALUES (:content_id, :industry_id)'
                );
                $stmt->execute([
                    'content_id' => $contentId,
                    'industry_id' => $industryId,
                ]);
                break;

            case ContentType::Experience:
                $stmt = $this->pdo->prepare(
                    'INSERT INTO experience_details (content_id, contractor_id)
                     VALUES (:content_id, :contractor_id)'
                );
                $stmt->execute([
                    'content_id' => $contentId,
                    'contractor_id' => (int) $input['contractor_id'],
                ]);
                break;

            case ContentType::CostGuide:
                $stmt = $this->pdo->prepare(
                    'INSERT INTO cost_guide_details (content_id, min_cost, max_cost)
                     VALUES (:content_id, :min_cost, :max_cost)'
                );
                $stmt->execute([
                    'content_id' => $contentId,
                    'min_cost' => $input['min_cost'],
                    'max_cost' => $input['max_cost'],
                ]);
                break;

            case ContentType::Article:
                // No details table for articles.
                break;
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    private function updateSecondaryDetails(int $id, ContentType $type, array $input): void
    {
        switch ($type) {
            case ContentType::BlogPost:
                $industryId = $this->resolveIndustryId((string) $input['industry']);
                $stmt = $this->pdo->prepare(
                    'UPDATE blog_post_details SET industry_id = :industry_id WHERE content_id = :id'
                );
                $stmt->execute(['industry_id' => $industryId, 'id' => $id]);
                break;

            case ContentType::Experience:
                $stmt = $this->pdo->prepare(
                    'UPDATE experience_details SET contractor_id = :contractor_id WHERE content_id = :id'
                );
                $stmt->execute(['contractor_id' => (int) $input['contractor_id'], 'id' => $id]);
                break;

            case ContentType::CostGuide:
                $stmt = $this->pdo->prepare(
                    'UPDATE cost_guide_details SET min_cost = :min_cost, max_cost = :max_cost WHERE content_id = :id'
                );
                $stmt->execute([
                    'min_cost' => $input['min_cost'],
                    'max_cost' => $input['max_cost'],
                    'id' => $id,
                ]);
                break;

            case ContentType::Article:
                break;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchSecondaryDetails(int $id, ContentType $type): array
    {
        switch ($type) {
            case ContentType::BlogPost:
                $stmt = $this->pdo->prepare(
                    'SELECT i.name AS industry
                       FROM blog_post_details d
                       JOIN industries i ON i.id = d.industry_id
                      WHERE d.content_id = :id'
                );
                $stmt->execute(['id' => $id]);
                $row = $stmt->fetch();

                return ['industry' => $row === false ? null : $row['industry']];

            case ContentType::Experience:
                $stmt = $this->pdo->prepare(
                    'SELECT co.name AS contractor
                       FROM experience_details d
                       JOIN contractors co ON co.id = d.contractor_id
                      WHERE d.content_id = :id'
                );
                $stmt->execute(['id' => $id]);
                $row = $stmt->fetch();

                return ['contractor' => $row === false ? null : $row['contractor']];

            case ContentType::CostGuide:
                $stmt = $this->pdo->prepare(
                    'SELECT min_cost, max_cost
                       FROM cost_guide_details
                      WHERE content_id = :id'
                );
                $stmt->execute(['id' => $id]);
                $row = $stmt->fetch();

                return [
                    'min_cost' => $row === false ? null : (float) $row['min_cost'],
                    'max_cost' => $row === false ? null : (float) $row['max_cost'],
                ];

            case ContentType::Article:
                return [];
        }

        return [];
    }

    private function resolveIndustryId(string $name): int
    {
        $select = $this->pdo->prepare('SELECT id FROM industries WHERE name = :name LIMIT 1');
        $select->execute(['name' => $name]);
        $id = $select->fetchColumn();

        if ($id !== false) {
            return (int) $id;
        }

        $insert = $this->pdo->prepare('INSERT INTO industries (name) VALUES (:name)');
        $insert->execute(['name' => $name]);

        return (int) $this->pdo->lastInsertId();
    }

    private function getContentTypeFromContentId(int $id): ?ContentType
    {
        $stmt = $this->pdo->prepare('SELECT type FROM content WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute(['id' => $id]);
        $type = $stmt->fetchColumn();

        return $type === false ? null : ContentType::from((string) $type);
    }

    /**
     * True when a row with the given id exists in the table. The table name is
     * a fixed internal literal, never user input, so interpolating it is safe.
     */
    private function exists(string $table, int $id): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM {$table} WHERE id = :id");
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }
}
