<?php

declare(strict_types=1);

namespace SocialMCP\Service;

use SocialMCP\Model\Upload;

final class UploadService extends AbstractService
{
    /**
     * Start an upload of a video (or an image over 5 MB). Most people want media->upload(), which does
     * the whole thing.
     *
     * @param array{size: int, alt?: string|null} $params
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function create(array $params, array $opts = []): Upload
    {
        return Upload::from($this->client->request('POST', '/uploads', json: array_filter($params, static fn ($v): bool => $v !== null), opts: $opts));
    }
}
