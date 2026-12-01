<?php

declare(strict_types=1);

namespace SocialMCP\Service;

use SocialMCP\Client;
use SocialMCP\Exception\SocialMCPException;

abstract class AbstractService
{
    public function __construct(protected readonly Client $client)
    {
    }

    /**
     * The list a response must have. A missing one (a proxy's page, an old server) is an error, not an
     * empty list.
     *
     * @param array<array-key, mixed> $response
     *
     * @return array<array-key, mixed>
     */
    protected static function listIn(array $response, string $key): array
    {
        $list = $response[$key] ?? null;
        if (!\is_array($list)) {
            throw new SocialMCPException("SocialMCP's answer has no {$key} list.");
        }

        return $list;
    }

    protected static function id(string $id): string
    {
        return rawurlencode($id);
    }
}
