<?php

declare(strict_types=1);

namespace App\Http;

use PDO;

/**
 * Builds the application's PDO connection from environment variables, falling
 * back to the docker-compose defaults (the "mysql" service on host port 3307).
 *
 * The attributes here match the ones the integration tests use: exceptions on
 * error, associative fetches, and real (non-emulated) prepared statements.
 */
final class Database
{
    public static function connect(): PDO
    {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3307';
        $name = getenv('DB_NAME') ?: 'content_service';
        $user = getenv('DB_USER') ?: 'content';
        $pass = getenv('DB_PASS') ?: 'content';

        return new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name),
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ],
        );
    }
}
