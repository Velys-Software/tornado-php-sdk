<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * Implemented by every exception thrown by the SDK: catch this interface to
 * handle any Tornado API failure in one place.
 */
interface ExceptionInterface extends \Throwable
{
}
