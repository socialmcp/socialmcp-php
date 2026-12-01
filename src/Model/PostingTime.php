<?php

declare(strict_types=1);

namespace SocialMCP\Model;

/** A posting slot: a time of day (24-hour, in your timezone) on some days of the week. */
final class PostingTime extends Model
{
    /** e.g. 09:00 */
    public readonly string $time;
    /** @var list<string> `mon` … `sun` */
    public readonly array $days;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->time = self::str($data, 'time');
        $this->days = self::strings($data, 'days');
    }
}
