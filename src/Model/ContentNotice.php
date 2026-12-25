<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Present when a completed file does not start at the beginning of the video,
 * because the first part of a live replay could not be retrieved.
 */
final class ContentNotice
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        /** `beginning_unavailable`. */
        public readonly ?string $code,
        /** English sentence for humans. */
        public readonly ?string $message,
        /** Estimated position in the video, in seconds, at which the file starts. */
        public readonly ?float $estimatedStartSeconds,
        public readonly ?int $firstServedSegment,
        /** Measured duration of the file, in seconds. Only when the source served just the end of the replay. */
        public readonly ?float $deliveredSeconds,
        /** Duration of the video announced by the source, in seconds. Present with `deliveredSeconds` only. */
        public readonly ?int $sourceDurationSeconds,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::string($data, 'code'),
            Data::string($data, 'message'),
            Data::float($data, 'estimated_start_seconds'),
            Data::int($data, 'first_served_segment'),
            Data::float($data, 'delivered_seconds'),
            Data::int($data, 'source_duration_seconds'),
            $data,
        );
    }
}
