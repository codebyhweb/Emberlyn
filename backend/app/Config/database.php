<?php

declare(strict_types=1);

namespace Emberlyn\Config;

use PDO;

final class Database
{
    private static ?PDO $instance = null;

    /**
     * Shared PDO connection (singleton per request).
     */
    public static function connection(): PDO
    {
        if (self::$instance === null) {
            $db = config('database');
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                $db['host'],
                $db['port'],
                $db['database'],
                $db['charset']
            );
            self::$instance = new PDO($dsn, $db['username'], $db['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        }
        return self::$instance;
    }
}
