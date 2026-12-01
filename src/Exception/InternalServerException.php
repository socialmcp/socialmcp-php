<?php

declare(strict_types=1);

namespace SocialMCP\Exception;

/**
 * HTTP 5xx: something went wrong at SocialMCP. Retried automatically.
 */
class InternalServerException extends ApiException
{
}
