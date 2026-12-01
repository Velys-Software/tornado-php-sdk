<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * The API answered with a success status but a body the SDK cannot read
 * (empty, not JSON, or not a JSON object).
 */
class UnexpectedResponseException extends \RuntimeException implements ExceptionInterface
{
}
