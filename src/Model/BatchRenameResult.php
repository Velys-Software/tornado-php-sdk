<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `PATCH /batch/{id}/jobs`. Renames are applied one by one, so a
 * success can still carry errors for some jobs.
 */
final class BatchRenameResult
{
    /**
     * @param list<string>         $errors
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?int $updated,
        public readonly array $errors,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(Data::int($data, 'updated'), Data::stringList($data, 'errors'), $data);
    }
}
