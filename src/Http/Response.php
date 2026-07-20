<?php

declare(strict_types=1);

namespace App\Http;

/**
 * A JSON HTTP response. Controllers return one of these; the front controller
 * calls send() to emit it. Keeping status + payload in a value object (rather
 * than echoing inside controllers) keeps the endpoint logic testable.
 */
final class Response
{
    /**
     * @param mixed $body Any JSON-serialisable value, or null for no body.
     * @param array<string, string> $headers Extra headers to emit (e.g. Location).
     */
    public function __construct(
        public readonly int $status,
        public readonly mixed $body = null,
        public readonly array $headers = [],
    ) {
    }

    public static function json(mixed $body, int $status = 200): self
    {
        return new self($status, $body);
    }

    public static function created(mixed $body): self
    {
        return new self(201, $body);
    }

    public static function noContent(): self
    {
        return new self(204);
    }

    public static function redirect(string $location, int $status = 301): self
    {
        return new self($status, null, ['Location' => $location]);
    }

    public static function notFound(string $message = 'Not found'): self
    {
        return new self(404, ['error' => $message]);
    }

    public static function error(string $message, int $status = 400): self
    {
        return new self($status, ['error' => $message]);
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        if ($this->status === 204 || $this->body === null) {
            return;
        }

        header('Content-Type: application/json');
        echo json_encode($this->body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
