<?php

declare(strict_types=1);

namespace App\Http;

/**
 * A minimal method + path router. Routes are registered as literal paths with
 * optional {name} placeholders, e.g. "/content/{id}". A matched placeholder is
 * handed to the handler as a path parameter on the Request.
 *
 * No regex features beyond the placeholder — deliberately small, because the
 * route table for this service is a handful of entries.
 */
final class Router
{
    /** @var list<array{method: string, segments: list<string>, handler: callable}> */
    private array $routes = [];

    /**
     * @param callable(Request): Response $handler
     */
    public function add(string $method, string $path, callable $handler): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'segments' => $this->split($path),
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $requestSegments = $this->split($request->path);
        $pathMatched = false;

        foreach ($this->routes as $route) {
            $params = $this->match($route['segments'], $requestSegments);

            if ($params === null) {
                continue;
            }

            // Path matches; a method mismatch here means 405, not 404.
            $pathMatched = true;

            if ($route['method'] === $request->method) {
                return ($route['handler'])($request->withParams($params));
            }
        }

        return $pathMatched
            ? Response::error('Method not allowed', 405)
            : Response::notFound();
    }

    /**
     * Compare a route's segments against the request's. Returns the captured
     * path parameters on a match, or null when the two don't line up.
     *
     * @param list<string> $routeSegments
     * @param list<string> $requestSegments
     * @return array<string, string>|null
     */
    private function match(array $routeSegments, array $requestSegments): ?array
    {
        if (count($routeSegments) !== count($requestSegments)) {
            return null;
        }

        $params = [];

        foreach ($routeSegments as $i => $segment) {
            if (str_starts_with($segment, '{') && str_ends_with($segment, '}')) {
                $params[trim($segment, '{}')] = $requestSegments[$i];
                continue;
            }

            if ($segment !== $requestSegments[$i]) {
                return null;
            }
        }

        return $params;
    }

    /**
     * @return list<string>
     */
    private function split(string $path): array
    {
        $trimmed = trim($path, '/');

        return $trimmed === '' ? [] : explode('/', $trimmed);
    }
}
