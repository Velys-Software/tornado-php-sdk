<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * HTTP 403: quota exceeded, budget or key paused, subscription suspended, IP not allowed, plan restriction.
 */
class PermissionDeniedException extends ApiException
{
}
