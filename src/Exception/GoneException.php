<?php

declare(strict_types=1);

namespace SocialMCP\Exception;

/**
 * HTTP 410: the thing is gone for good (e.g. an expired upload link).
 */
class GoneException extends ApiException
{
}
