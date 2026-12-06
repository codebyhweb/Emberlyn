<?php

declare(strict_types=1);

/*
 * Global helpers and bootstrap for the Emberlyn API.
 * Loaded by public/index.php before anything else.
 */

if (!function_exists('env')) {
    /**
     * Read an environment variable with a fallback default.
     * Handles common boolean-ish values so config reads stay clean.
     */
    function env(string $key, mixed $default = null): mixed
    {
        $value = getenv($key);
        if ($value === false) {
            $value = $_ENV[$key] ?? null;
        }
        if ($value === null || $value === false) {
            return $default;
        }
        return match (strtolower((string) $value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            default => $value,
        };
    }
}

if (!function_exists('config')) {
    /**
     * Access application config by dotted key, e.g. config('database.host').
     * The config array is loaded lazily and cached for the request lifetime.
     */
    function config(string $key, mixed $default = null): mixed
    {
        static $config = null;
        if ($config === null) {
            $config = require __DIR__ . '/Config/config.php';
        }
        $value = $config;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }
}

if (!function_exists('loadEnv')) {
    /**
     * Minimal .env loader. Never overrides already-set environment variables,
     * so real environment values always win over the .env file.
     */
    function loadEnv(string $path): void
    {
        if (!is_file($path)) {
            return;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));
            $value = trim($value, "\"'");
            if (getenv($key) === false) {
                putenv($key . '=' . $value);
                $_ENV[$key] = $value;
            }
        }
    }
}

if (!function_exists('uuid')) {
    /**
     * Generate a version-4 UUID string.
     */
    function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}

if (!function_exists('abort')) {
    /**
     * Send a JSON error response and stop execution.
     */
    function abort(int $status, string $message, string $code = 'ERROR'): never
    {
        \Emberlyn\Core\Response::json([
            'status' => 'error',
            'message' => $message,
            'code' => $code,
        ], $status);
    }
}

/*
 * PSR-4 style autoloader for the Emberlyn namespace.
 * Maps Emberlyn\Foo\Bar to app/Foo/Bar.php
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Emberlyn\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = BASE_PATH . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
