<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `POST /metadata`. Every field can be null when the source does
 * not expose it.
 */
final class Metadata
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?string $title,
        /** Seconds. */
        public readonly ?float $duration,
        public readonly ?int $width,
        public readonly ?int $height,
        public readonly ?string $extractor,
        public readonly ?string $uploader,
        public readonly ?string $thumbnail,
        public readonly ?string $description,
        public readonly ?int $viewCount,
        public readonly ?int $likeCount,
        /** YYYYMMDD. */
        public readonly ?string $uploadDate,
        /** Approximate source size in bytes; not a bound on the output size. */
        public readonly ?int $filesizeApprox,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::string($data, 'title'),
            Data::float($data, 'duration'),
            Data::int($data, 'width'),
            Data::int($data, 'height'),
            Data::string($data, 'extractor'),
            Data::string($data, 'uploader'),
            Data::string($data, 'thumbnail'),
            Data::string($data, 'description'),
            Data::int($data, 'view_count'),
            Data::int($data, 'like_count'),
            Data::string($data, 'upload_date'),
            Data::int($data, 'filesize_approx'),
            $data,
        );
    }
}
