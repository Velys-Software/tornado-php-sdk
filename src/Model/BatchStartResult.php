<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `POST /batch/{id}/start`.
 */
final class BatchStartResult
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?string $batchId,
        /** Jobs newly started or parked by this call; can be 0 on a repeated start. */
        public readonly ?int $startedJobs,
        public readonly ?string $status,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::string($data, 'batch_id'),
            Data::int($data, 'started_jobs'),
            Data::string($data, 'status'),
            $data,
        );
    }
}
