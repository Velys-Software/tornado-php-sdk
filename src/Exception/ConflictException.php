<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * HTTP 409: the request conflicts with the stored state (for example a file deletion that cannot be proven safe).
 */
class ConflictException extends ApiException
{
}
