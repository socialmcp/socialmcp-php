<?php

declare(strict_types=1);

namespace SocialMCP\Exception;

/**
 * HTTP 429: a posting limit, the daily limit or another post on that account too close in time.
 * Never retried: it won't clear in seconds.
 */
class RateLimitException extends ApiException
{
}
