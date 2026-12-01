<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `DELETE /jobs/{id}/file`.
 */
final class DeleteFileResult
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?string $message,
        public readonly ?string $jobId,
        /** Single-file deletion only. */
        public readonly ?string $deletedKey,
        /** Multi-clip deletion only. */
        public readonly ?int $deletedFiles,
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
            Data::string($data, 'deleted_key'),
            Data::int($data, 'deleted_files'),
            $data,
        );
    }
}
