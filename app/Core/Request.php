<?php

declare(strict_types=1);

namespace App\Core;

/** Representa o pedido HTTP recebido (imutável na prática; construído a partir das superglobais). */
final class Request
{
    /** @param array<string, mixed> $query @param array<string, mixed> $post @param array<string, mixed> $server @param array<string, mixed> $files */
    public function __construct(
        private readonly array $query,
        private readonly array $post,
        private readonly array $server,
        private readonly array $files,
        private readonly string $rawBody = '',
    ) {
    }

    public static function capture(): self
    {
        return new self($_GET, $_POST, $_SERVER, $_FILES, (string) file_get_contents('php://input'));
    }

    public function method(): string
    {
        return strtoupper((string) ($this->server['REQUEST_METHOD'] ?? 'GET'));
    }

    public function isPost(): bool
    {
        return $this->method() === 'POST';
    }

    /** Caminho do pedido sem query string e sem o prefixo de subpasta definido em APP_URL. */
    public function path(): string
    {
        $uri = (string) parse_url((string) ($this->server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $uri = rawurldecode($uri);

        $base = (string) parse_url((string) Config::get('app.url', ''), PHP_URL_PATH);
        $base = rtrim($base, '/');
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }

        $uri = '/' . trim($uri, '/');

        return $uri === '' ? '/' : $uri;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** Valor de formulário (POST) ou, se for pedido JSON, do corpo JSON; cai para a query string. */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->isJson()) {
            $decoded = json_decode($this->rawBody, true);

            return is_array($decoded) ? $decoded : [];
        }

        return $this->post + $this->query;
    }

    /** @param list<string> $keys @return array<string, mixed> */
    public function only(array $keys): array
    {
        $all = $this->all();
        $result = [];
        foreach ($keys as $key) {
            $value = $all[$key] ?? null;
            $result[$key] = is_string($value) ? trim($value) : $value;
        }

        return $result;
    }

    /** @return array<string, mixed>|null */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $file;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        return isset($this->server[$key]) ? (string) $this->server[$key] : null;
    }

    public function isJson(): bool
    {
        return str_contains((string) ($this->server['CONTENT_TYPE'] ?? ''), 'application/json');
    }

    /** O cliente espera JSON? (fetch/AJAX) */
    public function wantsJson(): bool
    {
        return $this->isJson()
            || str_contains((string) ($this->server['HTTP_ACCEPT'] ?? ''), 'application/json')
            || $this->header('X-Requested-With') === 'XMLHttpRequest';
    }

    public function ip(): string
    {
        return substr((string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public function isSecure(): bool
    {
        return (!empty($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off')
            || ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
            || (int) ($this->server['SERVER_PORT'] ?? 0) === 443;
    }

    /** Referer só é devolvido quando pertence ao mesmo anfitrião (evita open redirect). */
    public function sameOriginReferer(): ?string
    {
        $referer = $this->header('Referer');
        if ($referer === null) {
            return null;
        }
        $host = (string) parse_url($referer, PHP_URL_HOST);
        $self = (string) ($this->server['HTTP_HOST'] ?? '');
        $self = explode(':', $self)[0];

        return $host !== '' && strcasecmp($host, $self) === 0 ? $referer : null;
    }
}
