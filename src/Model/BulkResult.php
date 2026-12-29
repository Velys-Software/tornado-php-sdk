<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `POST /jobs/bulk`.
 *
 * The `batch_id` only groups the jobs for reference: it is not a
 * `GET /batch/{id}` resource. Follow each job with `getJob()`.
 */
final class BulkResult
{
    /**
     * @param list<string>         $jobIds
     * @param list<int>            $rejectedJobs
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?string $batchId,
        /** Jobs accepted; can be lower than the number submitted. */
        public readonly ?int $totalJobs,
        public readonly array $jobIds,
        /**
         * Positions in the submitted jobs (from 0) of the items that could not
         * be queued; submit them again. Empty when every item was accepted.
         */
        public readonly array $rejectedJobs,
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
            Data::string($data, 'batch_id'),
            Data::int($data, 'total_jobs'),
            Data::stringList($data, 'job_ids'),
            Data::intList($data, 'rejected_jobs'),
            Data::string($data, 'reencoding_notice'),
            $data,
        );
    }
}
