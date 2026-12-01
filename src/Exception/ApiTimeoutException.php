<?php

declare(strict_types=1);

namespace SocialMCP\Exception;

/**
 * The request took longer than the timeout.
 */
class ApiTimeoutException extends ApiConnectionException
{
}
