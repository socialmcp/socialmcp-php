<?php

declare(strict_types=1);

namespace SocialMCP\Exception;

/**
 * HTTP 409: the request conflicts with the current state (e.g. the post already went out).
 */
class ConflictException extends ApiException
{
}
