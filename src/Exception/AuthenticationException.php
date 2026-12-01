<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * HTTP 401: the API key is missing, unknown or revoked.
 */
class AuthenticationException extends ApiException
{
}
