<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** You. */
final class User extends Model
{
    public readonly string $id;
    public readonly string $name;
    public readonly string $email;
    public readonly string $plan;
    /** `user` or `admin` */
    public readonly string $role;
    public readonly bool $paused;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->id = self::str($data, 'id');
        $this->name = self::str($data, 'name');
        $this->email = self::str($data, 'email');
        $this->plan = self::str($data, 'plan');
        $this->role = self::str($data, 'role');
        $this->paused = self::bool($data, 'paused');
    }
}
