<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Author\AuthorService;
use App\Author\InvalidAuthorException;
use App\Http\Request;
use App\Http\Response;

/**
 * HTTP endpoints for authors. Thin: parse the request, hand off to
 * AuthorService, and shape the response.
 */
final class AuthorController
{
    public function __construct(
        private readonly AuthorService $authorService,
    ) {
    }

    /**
     * POST /authors — create an author.
     */
    public function create(Request $request): Response
    {
        try {
            $author = $this->authorService->create($request->body());
        } catch (InvalidAuthorException $e) {
            return Response::error($e->getMessage(), 422);
        }

        return Response::created($author);
    }

    /**
     * GET /authors/{id} — fetch a single author by id.
     */
    public function show(Request $request): Response
    {
        $author = $this->authorService->get((int) $request->param('id'));

        if ($author === null) {
            return Response::notFound('Author not found');
        }

        return Response::json($author);
    }
}
