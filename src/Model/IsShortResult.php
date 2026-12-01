<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `POST /is-short`.
 */
final class IsShortResult
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        /** True when the video is vertical (height greater than width). */
        public readonly ?bool $isShort,
        /** `short`, `video` or `live`. */
        public readonly ?string $videoType,
        public readonly ?int $width,
        public readonly ?int $height,
        /** height / width. */
        public readonly ?float $aspectRatio,
        public readonly ?int $durationSeconds,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::bool($data, 'is_short'),
            Data::string($data, 'video_type'),
            Data::int($data, 'width'),
            Data::int($data, 'height'),
            Data::float($data, 'aspect_ratio'),
            Data::int($data, 'duration_seconds'),
            $data,
        );
    }
}
