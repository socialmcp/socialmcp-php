<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** Your posting settings. */
final class Settings extends Model
{
    /** e.g. Europe/London */
    public readonly string $timezone;
    public readonly string $locale;
    /** How late a delayed post may still go out: `30m`, `2h`, `6h`, `always` or `ask` (never posts late). */
    public readonly string $latePolicy;
    /** LinkedIn has no threads: `combine` the parts into one post, or post the `first` part only. */
    public readonly string $linkedinThreads;
    /** @var list<string>|null where posts go when no network is named; null = every connected account */
    public readonly ?array $defaultNetworks;
    /** `auto`, or `ask_first`: posts made by agents wait for approval in the dashboard. */
    public readonly string $approvalMode;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->timezone = self::str($data, 'timezone');
        $this->locale = self::str($data, 'locale');
        $this->latePolicy = self::str($data, 'latePolicy');
        $this->linkedinThreads = self::str($data, 'linkedinThreads');
        $this->defaultNetworks = self::stringsOrNull($data, 'defaultNetworks');
        $this->approvalMode = self::str($data, 'approvalMode');
    }
}
