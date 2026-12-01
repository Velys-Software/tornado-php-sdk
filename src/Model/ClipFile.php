<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * One delivered excerpt of a job submitted with `clips`.
 */
final class ClipFile
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?string $clipStart,
        public readonly ?string $clipEnd,
        public readonly ?string $s3Key,
        public readonly ?string $s3Url,
        public readonly ?int $fileSize,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::string($data, 'clip_start'),
            Data::string($data, 'clip_end'),
            Data::string($data, 's3_key'),
            Data::string($data, 's3_url'),
            Data::int($data, 'file_size'),
            $data,
        );
    }
}
