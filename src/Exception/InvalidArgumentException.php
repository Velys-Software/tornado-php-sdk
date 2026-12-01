<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * An argument passed to the SDK is invalid. Nothing was sent to the API.
 */
class InvalidArgumentException extends \InvalidArgumentException implements ExceptionInterface
{
}
