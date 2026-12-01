<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * One Spotify episode of a batch created by `POST /jobs`.
 */
final class Episode
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?string $jobId,
        public readonly ?string $url,
        public readonly ?string $title,
        public readonly ?string $description,
        public readonly ?string $releaseDate,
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
            Data::string($data, 'url'),
            Data::string($data, 'title'),
            Data::string($data, 'description'),
            Data::string($data, 'release_date'),
            $data,
        );
    }
}
