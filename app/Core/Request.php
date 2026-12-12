<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    private ?array $parsedBody = null;

    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public function path(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if (SBM_BASE_PATH !== '' && str_starts_with($path, SBM_BASE_PATH)) {
            $path = substr($path, strlen(SBM_BASE_PATH));
        }
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        return $all[$key] ?? $default;
    }

    public function all(): array
    {
        $method = $this->method();
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            if ($this->isJson()) {
                if ($this->parsedBody === null) {
                    $raw = file_get_contents('php://input') ?: '';
                    $this->parsedBody = json_decode($raw, true) ?: [];
                }
                return array_merge($_GET, $this->parsedBody);
            }
            return array_merge($_GET, $_POST);
        }
        return $_GET;
    }

    public function only(array $keys): array
    {
        $all = $this->all();
        $out = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $all)) $out[$key] = $all[$key];
        }
        return $out;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public function integer(string $key, int $default = 0): int
    {
        $value = $this->all()[$key] ?? $default;
        return is_numeric($value) ? (int) $value : $default;
    }

    public function boolean(string $key, bool $default = false): bool
    {
        $value = $this->all()[$key] ?? null;
        if ($value === null) return $default;
        return in_array($value, ['1', 1, true, 'true', 'on', 'yes'], true);
    }

    public function header(string $name): ?string
    {
        $normalized = strtoupper(str_replace('-', '_', $name));

        // Sebagian SAPI (Apache/FastCGI) menaruh Content-Type/Content-Length/Auth
        // tanpa prefiks HTTP_, sehingga isJson() dulu selalu false dan body JSON
        // dianggap kosong.
        foreach (['HTTP_' . $normalized, $normalized] as $key) {
            if (isset($_SERVER[$key])) {
                return (string) $_SERVER[$key];
            }
        }

        return null;
    }

    public function rawBody(): string
    {
        static $raw = null;
        if ($raw === null) {
            $raw = (string) file_get_contents('php://input');
        }
        return $raw;
    }

    public function isJson(): bool
    {
        return str_contains(strtolower($this->header('Content-Type') ?? ''), 'application/json');
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path(), '/api/');
    }

    public function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public function file(string $key): ?array
    {
        return $_FILES[$key] ?? null;
    }

    public function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }
}
