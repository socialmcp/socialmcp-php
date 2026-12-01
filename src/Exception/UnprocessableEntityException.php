<?php

declare(strict_types=1);

namespace SocialMCP\Exception;

/**
 * HTTP 422: the request is valid JSON but can't be done (e.g. too long for a network).
 */
class UnprocessableEntityException extends ApiException
{
}
