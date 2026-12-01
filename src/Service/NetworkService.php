<?php

declare(strict_types=1);

namespace SocialMCP\Service;

use SocialMCP\Model\NetworkInfo;

final class NetworkService extends AbstractService
{
    /**
     * Networks you can post to, with their character and image limits.
     *
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     *
     * @return list<NetworkInfo>
     */
    public function list(array $opts = []): array
    {
        $r = $this->client->request('GET', '/networks', opts: $opts);

        return NetworkInfo::mapList(\is_array($r['networks'] ?? null) ? $r['networks'] : [], NetworkInfo::class);
    }
}
