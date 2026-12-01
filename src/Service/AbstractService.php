<?php

declare(strict_types=1);

namespace SocialMCP\Service;

use SocialMCP\Client;

abstract class AbstractService
{
    public function __construct(protected readonly Client $client)
    {
    }

    protected static function id(string $id): string
    {
        return rawurlencode($id);
    }
}
