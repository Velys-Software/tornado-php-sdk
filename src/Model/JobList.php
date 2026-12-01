<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * One page of `GET /jobs`, newest first.
 */
final class JobList
{
    /**
     * @param list<Job>            $jobs
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly array $jobs,
        /** Matching jobs for the selected status, before pagination. */
        public readonly ?int $total,
        public readonly ?int $limit,
        public readonly ?int $offset,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            array_map(Job::fromArray(...), Data::objectList($data, 'jobs')),
            Data::int($data, 'total'),
            Data::int($data, 'limit'),
            Data::int($data, 'offset'),
            $data,
        );
    }
}
