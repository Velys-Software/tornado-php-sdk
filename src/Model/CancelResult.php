<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `DELETE /jobs/{id}`.
 */
final class CancelResult
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?string $message,
        public readonly ?string $jobId,
        /** `cancelled` (the queued job is gone) or `cancelling` (in flight: poll the job for its final status). */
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
            Data::string($data, 'message'),
            Data::string($data, 'job_id'),
            Data::string($data, 'status'),
            $data,
        );
    }
}
