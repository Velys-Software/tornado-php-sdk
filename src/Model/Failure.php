<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Typed outcome details, present when the job carries a `failure_kind`.
 */
final class Failure
{
    /**
     * @param list<string>         $allowedCountries `geo_blocked` only
     * @param list<string>         $blockedCountries `geo_blocked` only
     * @param array<string, mixed> $raw
     */
    private function __construct(
        /** Same value as the job's `failure_kind`, for example `geo_blocked` or `destination_permission`. */
        public readonly ?string $kind,
        public readonly ?string $message,
        /** Stage that established the failure, for example `precheck`, `destination` or `worker`. New values can appear. */
        public readonly ?string $detectedBy,
        public readonly array $allowedCountries,
        public readonly array $blockedCountries,
        /** `live_upcoming` only: scheduled start, Unix seconds UTC. */
        public readonly ?int $scheduledStartUnix,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::string($data, 'kind'),
            Data::string($data, 'message'),
            Data::string($data, 'detected_by'),
            Data::stringList($data, 'allowed_countries'),
            Data::stringList($data, 'blocked_countries'),
            Data::int($data, 'scheduled_start_unix'),
            $data,
        );
    }
}
