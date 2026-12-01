<?php

declare(strict_types=1);

namespace SocialMCP\Exception;

/**
 * The request never got an answer (network down, DNS, connection reset...).
 */
class ApiConnectionException extends SocialMCPException
{
}
