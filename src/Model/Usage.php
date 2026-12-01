<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `GET /usage`. Field presence depends on the key's
 * configuration: absent fields read as null.
 */
final class Usage
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?string $clientName,
        /** Jobs created. */
        public readonly ?int $usageCount,
        /** Cumulative transferred volume, decimal GB. Not the current bucket size. */
        public readonly ?float $storageUsageGb,
        public readonly ?float $storageReservedGb,
        public readonly ?float $storageEffectiveUsageGb,
        /** Unix seconds. */
        public readonly ?int $billingPeriodStart,
        /** Unix seconds. */
        public readonly ?int $billingPeriodEnd,
        /** Whole GB of the first billing usage summary. */
        public readonly ?int $currentPeriodUsageGb,
        public readonly ?string $billingError,
        public readonly ?float $storageLimitGb,
        public readonly ?int $storageLimitBytes,
        public readonly ?float $storageRemainingGb,
        public readonly ?string $maxResolutionLimit,
        public readonly ?int $maxDurationLimitSeconds,
        public readonly ?int $maxFilesizeLimitBytes,
        /** MiB, despite the historical `_mb` name. */
        public readonly ?float $maxFilesizeLimitMb,
        /** Marketplace callers only. */
        public readonly ?string $note,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::string($data, 'client_name'),
            Data::int($data, 'usage_count'),
            Data::float($data, 'storage_usage_gb'),
            Data::float($data, 'storage_reserved_gb'),
            Data::float($data, 'storage_effective_usage_gb'),
            Data::int($data, 'billing_period_start'),
            Data::int($data, 'billing_period_end'),
            Data::int($data, 'current_period_usage_gb'),
            Data::string($data, 'billing_error'),
            Data::float($data, 'storage_limit_gb'),
            Data::int($data, 'storage_limit_bytes'),
            Data::float($data, 'storage_remaining_gb'),
            Data::string($data, 'max_resolution_limit'),
            Data::int($data, 'max_duration_limit_seconds'),
            Data::int($data, 'max_filesize_limit_bytes'),
            Data::float($data, 'max_filesize_limit_mb'),
            Data::string($data, 'note'),
            $data,
        );
    }
}
