<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * HTTP 429: request rate, server capacity or an account quota was reached. See getRetryAfter().
 */
class RateLimitException extends ApiException
{
}
