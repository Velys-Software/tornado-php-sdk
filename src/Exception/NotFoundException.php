<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * HTTP 404: the job, batch or show does not exist (or does not belong to this key).
 */
class NotFoundException extends ApiException
{
}
