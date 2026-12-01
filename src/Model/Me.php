<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** Who you are, your settings, connected accounts, and your plan with what you have used. */
final class Me extends Model
{
    public readonly User $user;
    /** @var array<string, mixed> */
    public readonly array $session;
    public readonly Settings $settings;
    /** @var list<Account> */
    public readonly array $accounts;
    /** @var list<string> networks you can connect and post to now */
    public readonly array $connectableNetworks;
    /** @var array<string, mixed> `plan`, `limits`, `day`, `month`, `used` */
    public readonly array $plan;
    /** @var array<string, mixed> */
    public readonly array $billing;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->user = self::one($data, 'user', User::class);
        $this->session = self::arr($data, 'session');
        $this->settings = self::one($data, 'settings', Settings::class);
        $this->accounts = self::listOf($data, 'accounts', Account::class);
        $this->connectableNetworks = self::strings($data, 'connectableNetworks');
        $this->plan = self::arr($data, 'plan');
        $this->billing = self::arr($data, 'billing');
    }
}
