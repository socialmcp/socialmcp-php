<?php

declare(strict_types=1);

namespace SocialMCP\Exception;

/**
 * HTTP 401: the API key is missing, wrong or revoked.
 */
class AuthenticationException extends ApiException
{
}
