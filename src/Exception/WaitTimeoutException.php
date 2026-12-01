<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

use TornadoApi\Model\Batch;
use TornadoApi\Model\Job;

/**
 * `waitForJob()` or `waitForBatch()` reached its maximum duration before the
 * job or batch reached a final status. The job keeps running on the API side.
 */
class WaitTimeoutException extends \RuntimeException implements ExceptionInterface
{
    public function __construct(
        string $message,
        private readonly ?Job $lastJob = null,
        private readonly ?Batch $lastBatch = null,
    ) {
        parent::__construct($message);
    }

    /**
     * Last state read by `waitForJob()`.
     */
    public function getLastJob(): ?Job
    {
        return $this->lastJob;
    }

    /**
     * Last state read by `waitForBatch()`.
     */
    public function getLastBatch(): ?Batch
    {
        return $this->lastBatch;
    }
}
