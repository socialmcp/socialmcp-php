<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** A single-use link (valid for 10 minutes). */
final class Link extends Model
{
    public readonly string $url;
    public readonly string $expiresAt;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->url = self::str($data, 'url');
        $this->expiresAt = self::str($data, 'expiresAt');
    }
}
