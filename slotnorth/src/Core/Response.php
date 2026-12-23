<?php

declare(strict_types=1);

namespace SlotNorth\Core;

final class Response
{
    /** @var array<string, string> */
    public array $headers = [];

    /** A file to send instead of $body, without reading it into memory. */
    public ?string $file = null;

    /** @var list<array{name: string, value: string, options: array<string, mixed>}> */
    public array $cookies = [];

    public function __construct(public int $status = 200, public string $body = '')
    {
    }

    public static function html(string $body, int $status = 200): self
    {
        $response = new self($status, $body);
        $response->headers['Content-Type'] = 'text/html; charset=utf-8';

        return $response;
    }

    public static function redirect(string $location, int $status = 303): self
    {
        if (preg_match('/[\x00-\x20\x7f]/', $location) === 1) {
            throw new \LogicException('Unsafe redirect.');
        }
        $response = new self($status);
        $response->headers['Location'] = $location;

        return $response;
    }

    /** All cookies use the __Host- prefix, so they need Secure, path "/" and no domain. */
    public function cookie(string $name, string $value, int $expires): void
    {
        $this->cookies[] = ['name' => $name, 'value' => $value, 'options' => [
            'expires' => $expires, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
        ]];
    }

    public function send(bool $withBody = true): void
    {
        http_response_code($this->status);
        header_remove('X-Powered-By');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        foreach ($this->cookies as $cookie) {
            setcookie($cookie['name'], $cookie['value'], $cookie['options']);
        }
        if ($withBody && $this->file !== null) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            readfile($this->file);
        } elseif ($withBody) {
            echo $this->body;
        }
    }
}
