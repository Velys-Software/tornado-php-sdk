<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * The SDK is used in an unsupported way, for example the default transport
 * without the curl extension.
 */
class LogicException extends \LogicException implements ExceptionInterface
{
}
