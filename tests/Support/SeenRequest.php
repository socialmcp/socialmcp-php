<?php

declare(strict_types=1);

namespace SocialMCP\Tests\Support;

final class SeenRequest
{
    /** @param array<string, string> $headers lower-case names */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $query,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        /** @var array<string, mixed> */
        return json_decode($this->body, true, 512, \JSON_THROW_ON_ERROR);
    }

    /** e.g. "GET /api/v1/posts?limit=2" */
    public function line(): string
    {
        return $this->method.' '.$this->path.($this->query !== '' ? '?'.$this->query : '');
    }
}
