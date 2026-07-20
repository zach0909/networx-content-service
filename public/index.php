<?php

declare(strict_types=1);

use App\Author\AuthorService;
use App\Content\ContentService;
use App\Http\Controller\AuthorController;
use App\Http\Controller\ContentController;
use App\Http\Database;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Slug\SlugService;
use App\Slug\Slugger;

require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = Database::connect();
$slugService = new SlugService($pdo, new Slugger());
$contentService = new ContentService($pdo, $slugService);
$authorService = new AuthorService($pdo);

$content = new ContentController($contentService);
$authors = new AuthorController($authorService);

$router = new Router();

// Content
$router->add('POST', '/content', $content->create(...));
$router->add('GET', '/content', $content->index(...));
$router->add('GET', '/content/{id}', $content->show(...));
$router->add('PUT', '/content/{id}', $content->update(...));
$router->add('DELETE', '/content/{id}', $content->delete(...));
$router->add('PUT', '/content/{id}/slug', $content->changeSlug(...));

$router->add('GET', '/r/{type}/{slug}', $content->resolve(...));

// Authors
$router->add('POST', '/authors', $authors->create(...));
$router->add('GET', '/authors/{id}', $authors->show(...));

$request = Request::fromGlobals();

try {
    $response = $router->dispatch($request);
} catch (JsonException) {
    $response = Response::error('Malformed JSON in request body.', 400);
} catch (Throwable $e) {
    // Last-resort handler so a thrown exception never leaks a stack trace or
    // an HTML error page to an API client.
    $response = Response::error('Internal server error.', 500);
}

$response->send();
