<?php

declare(strict_types=1);

namespace SocialMCP\Service;

use SocialMCP\Model\Settings;

final class SettingsService extends AbstractService
{
    /**
     * Your posting settings.
     *
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function get(array $opts = []): Settings
    {
        return Settings::from($this->client->request('GET', '/settings', opts: $opts));
    }

    /**
     * Change posting settings. Only the fields you pass change.
     *
     * @param array{
     *     timezone?: string,
     *     locale?: string,
     *     latePolicy?: '30m'|'2h'|'6h'|'always'|'ask',
     *     linkedinThreads?: 'combine'|'first',
     *     defaultNetworks?: list<string>|null,
     *     approvalMode?: 'auto'|'ask_first',
     * } $patch
     * @param array{timeout?: float|int, maxRetries?: int} $opts
     */
    public function update(array $patch, array $opts = []): Settings
    {
        return Settings::from($this->client->request('PATCH', '/settings', json: $patch, opts: $opts));
    }
}
