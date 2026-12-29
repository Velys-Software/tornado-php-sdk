<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

use TornadoApi\Model\Batch;
use TornadoApi\Model\Job;

/**
 * `waitForJob()` or `waitForBatch()` reached its maximum duration before the
 * job or batch reached a final status. The job keeps running on the API side.
 * `getPrevious()` is the error of the last read, when it failed.
 */
class WaitTimeoutException extends \RuntimeException implements ExceptionInterface
{
    public function __construct(
        string $message,
        private readonly ?Job $lastJob = null,
        private readonly ?Batch $lastBatch = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    /**
     * Last state read by `waitForJob()`, or null when no read succeeded.
     */
    public function getLastJob(): ?Job
    {
        return $this->lastJob;
    }

    /**
     * Last state read by `waitForBatch()`, or null when no read succeeded.
     */
    public function getLastBatch(): ?Batch
    {
        return $this->lastBatch;
    }
}
