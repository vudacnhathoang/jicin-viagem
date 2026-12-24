<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Response
{
    public function __construct(
        public int $status,
        public string $body = '',
        public array $headers = [],
    ) {
    }

    public static function json(array $data, int $status = 200, array $headers = []): self
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new self($status, $json, $headers + [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => $status === 200 ? 'public, max-age=60' : 'no-store',
        ]);
    }

    public static function error(int $status, string $message, array $headers = []): self
    {
        return self::json(['error' => $message], $status, $headers);
    }

    public function conditional(string $ifNoneMatch): self
    {
        if ($this->status !== 200) {
            return $this;
        }

        $etag = '"' . hash('sha256', $this->body) . '"';
        $headers = $this->headers + ['ETag' => $etag];
        foreach (explode(',', $ifNoneMatch) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '*' || $candidate === $etag || $candidate === "W/$etag") {
                return new self(304, '', $headers);
            }
        }

        return new self(200, $this->body, $headers);
    }

    public function send(bool $head): void
    {
        http_response_code($this->status);
        header('X-Content-Type-Options: nosniff');
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        if ($this->status !== 204 && $this->status !== 304) {
            header('Content-Length: ' . strlen($this->body));
            if (!$head) {
                echo $this->body;
            }
        }
    }
}
