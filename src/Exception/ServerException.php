<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * HTTP 5xx: server-side or upstream failure. See getRetryAfter() when the API sent retry advice.
 */
class ServerException extends ApiException
{
}
