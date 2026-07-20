<?php

declare(strict_types=1);

namespace App\Author;

use RuntimeException;

/**
 * Thrown by AuthorService when incoming data fails a business rule (e.g. a
 * missing name). HTTP-agnostic — the controller turns this into a 422.
 */
final class InvalidAuthorException extends RuntimeException
{
}
