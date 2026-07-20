<?php

declare(strict_types=1);

namespace App\Http;

/**
 * A thin read-only view of the incoming HTTP request. The router fills in the
 * path parameters it captured (e.g. {id}); everything else is read straight
 * from PHP superglobals so controllers never touch them directly.
 */
final class Request
{
    /**
     * @param array<string, string> $params Path parameters captured by the router.
     * @param array<string, string> $query  Parsed query string ($_GET).
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $params = [],
        public readonly array $query = [],
        private readonly string $rawBody = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

        return new self(
            method: $method,
            path: rtrim($path, '/') ?: '/',
            query: $_GET,
            rawBody: file_get_contents('php://input') ?: '',
        );
    }

    /**
     * Return a copy of this request with the given path parameters attached.
     * Used by the router once it has matched a route.
     *
     * @param array<string, string> $params
     */
    public function withParams(array $params): self
    {
        return new self(
            method: $this->method,
            path: $this->path,
            params: $params,
            query: $this->query,
            rawBody: $this->rawBody,
        );
    }

    public function param(string $name): ?string
    {
        return $this->params[$name] ?? null;
    }

    /**
     * The JSON-decoded request body as an associative array. Returns an empty
     * array when the body is empty; throws on malformed JSON so the caller can
     * turn it into a 400.
     *
     * @return array<string, mixed>
     */
    public function body(): array
    {
        if (trim($this->rawBody) === '') {
            return [];
        }

        $decoded = json_decode($this->rawBody, true, flags: JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new \JsonException('Request body must be a JSON object.');
        }

        return $decoded;
    }
}
