<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `POST /jobs/{id}/retry`: a new job was created.
 */
final class RetryResult
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        /** UUID of the new job. */
        public readonly ?string $jobId,
        public readonly ?string $originalJobId,
        public readonly ?string $message,
        /** A requested conversion will not be applied: the file is delivered with its source codecs. */
        public readonly ?string $reencodingNotice,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::string($data, 'job_id'),
            Data::string($data, 'original_job_id'),
            Data::string($data, 'message'),
            Data::string($data, 'reencoding_notice'),
            $data,
        );
    }
}
