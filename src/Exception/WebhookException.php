<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * A webhook header or payload cannot be parsed.
 */
class WebhookException extends \UnexpectedValueException implements ExceptionInterface
{
}
