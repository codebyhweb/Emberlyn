<?php

declare(strict_types=1);

namespace Emberlyn\Core;

final class Request
{
    /** @var array<string, mixed>|null Authenticated user row (set by AuthMiddleware). */
    public ?array $user = null;

    /** @var array<string, mixed>|null Active session row (set by AuthMiddleware). */
    public ?array $session = null;

    /** @var array<string, mixed>|null Authenticated admin row (set by AdminAuthMiddleware). */
    public ?array $admin = null;

    /** @var array<string, mixed>|null Active admin session row (set by AdminAuthMiddleware). */
    public ?array $adminSession = null;

    /** @var array<string, string> Route parameters captured by the router. */
    public array $params = [];

    /** @var array<string, mixed> Decoded JSON body. */
    private array $json;

    /** @var array<string, mixed> Query string parameters. */
    private array $query;

    public function __construct()
    {
        $this->query = $_GET;
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw === false ? '' : $raw, true);
        $this->json = is_array($decoded) ? $decoded : [];
    }

    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /**
     * Normalized request path (base-path aware so the app can live in a subfolder).
     */
    public function path(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        if ($base !== '' && $base !== '/' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        return '/' . ltrim($path, '/');
    }

    /**
     * All decoded JSON body fields (empty array when body is not JSON).
     */
    public function all(): array
    {
        return $this->json;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->json)) {
            return $this->json[$key];
        }
        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }
        return $default;
    }

    /**
     * Bearer token from the Authorization header, or null when absent.
     */
    public function bearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/Bearer\s+(\S+)/i', $header, $matches)) {
            return $matches[1];
        }
        return null;
    }

    public function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /**
     * Read a request header, e.g. header('User-Agent').
     */
    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $_SERVER[$key] ?? null;
    }
}
