<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * HTTP 400, 413, 415 or 422: the request was rejected as invalid.
 */
class InvalidRequestException extends ApiException
{
}
