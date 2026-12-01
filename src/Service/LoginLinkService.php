<?php

declare(strict_types=1);

namespace SocialMCP\Service;

use SocialMCP\Model\Link;

final class LoginLinkService extends AbstractService
{
    /**
     * A single-use link (10 minutes) that opens the dashboard already signed in.
     *
     * @param array{path?: string} $params `path`: /app, /app?post={id} or /app/settings
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function create(array $params = [], array $opts = []): Link
    {
        return Link::from($this->client->request('POST', '/login-links', json: $params, opts: $opts));
    }
}
