<?php

declare(strict_types=1);

namespace App\Content;

use RuntimeException;

/**
 * Thrown by ContentService when incoming data fails a business rule — a missing
 * field, an unknown type, a non-existent author, an invalid cost range, and so
 * on. Deliberately HTTP-agnostic: the message is human-readable, and it is the
 * controller's job (not the service's) to turn this into a 422.
 */
final class InvalidContentException extends RuntimeException
{
}
