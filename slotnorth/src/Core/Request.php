<?php

declare(strict_types=1);

namespace SlotNorth\Core;

final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $cookies
     * @param array<string, string> $headers lower-case names
     * @param array<string, mixed> $attributes set by middleware
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $cookies = [],
        public readonly array $headers = [],
        public readonly string $ip = '0.0.0.0',
        public array $attributes = [],
        /** @var array<string, array<string, mixed>> as PHP gives them in $_FILES */
        public readonly array $files = [],
        /** The body exactly as sent. Webhook signatures cover it. */
        public readonly string $raw = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (str_starts_with($name, 'HTTP_') && is_string($value)) {
                $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = $value;
            }
        }
        $target = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = rawurldecode(explode('?', $target, 2)[0]);

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path === '' ? '/' : $path,
            $_GET,
            $_POST,
            $_COOKIE,
            $headers,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            files: $_FILES,
            raw: str_starts_with($path, '/hooks/') ? (string) file_get_contents('php://input') : '',
        );
    }

    /** The same visitor asking for another page. Used to show a form again. */
    public function asGet(string $target): self
    {
        $parts = explode('?', $target, 2);
        $query = [];
        parse_str($parts[1] ?? '', $query);

        return new self('GET', rawurldecode($parts[0]), $query, [], $this->cookies, $this->headers, $this->ip);
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    /** A posted text value. Arrays and broken UTF-8 count as empty. */
    public function input(string $name): string
    {
        $value = $this->post[$name] ?? '';

        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '';
    }

    public function cookie(string $name): string
    {
        $value = $this->cookies[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * An uploaded file's place on disk. Null when nothing was sent.
     *
     * @throws HttpException when it is larger than allowed or did not arrive whole
     */
    public function file(string $name, int $maxBytes): ?string
    {
        $file = $this->files[$name] ?? null;
        if (!is_array($file) || !is_int($file['error'] ?? null) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_string($file['tmp_name']) || filesize($file['tmp_name']) > $maxBytes) {
            throw new HttpException(422, 'err.file_size');
        }
        if (PHP_SAPI !== 'cli' && !is_uploaded_file($file['tmp_name'])) {
            throw new HttpException(422, 'err.file_size');
        }

        return $file['tmp_name'];
    }

    public function queryText(string $name): string
    {
        $value = $this->query[$name] ?? '';

        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
    }

    /** Address and query, as typed. */
    public function target(): string
    {
        $path = implode('/', array_map('rawurlencode', explode('/', $this->path)));

        return $this->query === [] ? $path : $path . '?' . http_build_query($this->query);
    }

    public function truncatedIp(): string
    {
        return self::truncateIp($this->ip);
    }

    /** IPv4 loses its last part; IPv6 keeps the first three groups. */
    public static function truncateIp(string $ip): string
    {
        $bytes = @inet_pton($ip);
        if ($bytes === false) {
            return '';
        }
        if (strlen($bytes) === 16 && str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff")) {
            $bytes = substr($bytes, 12);
        }
        $bytes = strlen($bytes) === 4
            ? substr($bytes, 0, 3) . "\0"
            : substr($bytes, 0, 6) . str_repeat("\0", 10);

        return (string) inet_ntop($bytes);
    }
}
