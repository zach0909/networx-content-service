<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Content\ContentService;
use App\Content\ContentStatus;
use App\Content\ContentType;
use App\Content\InvalidContentException;
use App\Http\Request;
use App\Http\Response;
use App\Slug\SlugConflictException;
use App\Slug\SlugResolutionStatus;

final class ContentController
{
    public function __construct(
        private readonly ContentService $contentService,
    ) {
    }

    /**
     * POST /content — create a content item.
     */
    public function create(Request $request): Response
    {
        try {
            $content = $this->contentService->create($request->body());
        } catch (InvalidContentException $e) {
            return Response::error($e->getMessage(), 422);
        } catch (SlugConflictException $e) {
            // The derived slug is already taken (e.g. a duplicate title). A
            // normal client error, not a 500.
            return Response::error($e->getMessage(), 409);
        }

        return Response::created($content);
    }

    /**
     * GET /content — list content items.
     */
    public function index(Request $request): Response
    {
        try {
            $items = $this->contentService->list($request->query['type'] ?? null);
        } catch (InvalidContentException $e) {
            return Response::error($e->getMessage(), 422);
        }

        return Response::json($items);
    }

    /**
     * GET /content/{id} — retrieve a single content item by id.
     */
    public function show(Request $request): Response
    {
        $content = $this->contentService->getById((int) $request->param('id'));

        if ($content === null || $this->hiddenFromPublic($content)) {
            return Response::notFound('Content not found');
        }

        return Response::json($content);
    }

    /**
     * PUT /content/{id} — update a content item.
     */
    public function update(Request $request): Response
    {
        try {
            $content = $this->contentService->update((int) $request->param('id'), $request->body());
        } catch (InvalidContentException $e) {
            return Response::error($e->getMessage(), 422);
        }

        if ($content === null) {
            return Response::notFound('Content not found');
        }

        return Response::json($content);
    }

    /**
     * DELETE /content/{id} — delete a content item.
     */
    public function delete(Request $request): Response
    {
        $deleted = $this->contentService->delete((int) $request->param('id'));

        if (!$deleted) {
            return Response::notFound('Content not found');
        }

        return Response::noContent();
    }

    /**
     * PUT /content/{id}/slug — change a content item's slug, retiring the old one.
     */
    public function changeSlug(Request $request): Response
    {
        try {
            $result = $this->contentService->changeSlug(
                (int) $request->param('id'),
                $request->body()['slug'] ?? null,
            );
        } catch (InvalidContentException | \InvalidArgumentException $e) {
            return Response::error($e->getMessage(), 422);
        } catch (SlugConflictException $e) {
            return Response::error($e->getMessage(), 409);
        }

        if ($result === null) {
            return Response::notFound('Content not found');
        }

        return Response::json($result);
    }

    /**
     * GET /r/{type}/{slug} — resolve a URL to content: serve it (200), redirect a
     * retired slug (301), 404 an unknown one, or 410 a deleted one.
     */
    public function resolve(Request $request): Response
    {
        $type = ContentType::fromUrlPrefix((string) $request->param('type'));

        if ($type === null) {
            return Response::notFound('Content not found');
        }

        $resolution = $this->contentService->resolve($type, (string) $request->param('slug'));

        switch ($resolution->status) {
            case SlugResolutionStatus::Current:
                $content = $this->contentService->getById((int) $resolution->contentId);
                if ($content === null || $this->hiddenFromPublic($content)) {
                    return Response::notFound('Content not found');
                }

                return Response::json($content);

            case SlugResolutionStatus::Redirect:
                return Response::redirect('/r' . $resolution->canonicalUrl, 301);

            case SlugResolutionStatus::Gone:
                return Response::error('Content no longer available', 410);

            case SlugResolutionStatus::NotFound:
            default:
                return Response::notFound('Content not found');
        }
    }

    private function hiddenFromPublic(array $content): bool
    {
        $isAdmin = false; // change this to check for admin through session cookie or similar

        return !$isAdmin && $content['status'] === ContentStatus::Draft->value;
    }
}
