<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * A download job, as returned by `GET /jobs/{id}` or inside `GET /jobs`.
 *
 * Active jobs (Pending, Processing) only carry the base fields; the other
 * fields are filled once the job is persisted. Fields the SDK does not model
 * (for example the request options echoed back on completed jobs) are
 * available in {@see $raw}.
 */
final class Job
{
    /**
     * @param list<ClipFile>       $clipFiles
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly string $id,
        public readonly string $url,
        /** Status string exactly as sent by the API. */
        public readonly string $rawStatus,
        /** Null when the API sends a status this SDK version does not know. */
        public readonly ?JobStatus $status,
        /** Progress label for display (`Queued`, `Downloading`, `Muxing`, `Uploading`, `Finished`...). New labels can appear. */
        public readonly ?string $step,
        /** Signed download URL, when Completed. Use it unchanged, including its query string. */
        public readonly ?string $s3Url,
        /** Storage key, as returned by `GET /jobs`. */
        public readonly ?string $s3Key,
        public readonly ?string $subtitleUrl,
        public readonly ?string $thumbnailUrl,
        public readonly ?string $error,
        /** `error` (technical failure) or `warning` (content issue). */
        public readonly ?string $errorType,
        /** Stable machine-readable outcome class, for example `geo_blocked` or `destination_permission`. */
        public readonly ?string $failureKind,
        public readonly ?Failure $failure,
        /** Informational: a requested conversion was not applied; the file was delivered with its source codecs. */
        public readonly ?string $reencodingNotice,
        /** Informational: the file does not start at the beginning of the video. */
        public readonly ?ContentNotice $contentNotice,
        public readonly ?string $title,
        public readonly ?string $description,
        public readonly ?string $releaseDate,
        public readonly ?string $folder,
        public readonly ?string $batchId,
        public readonly ?string $requestedQuality,
        /** Delivered resolution, for example `1080p`. Null for audio-only jobs. */
        public readonly ?string $actualQuality,
        /** Size in bytes (sum of all excerpts for a multi-clip job). */
        public readonly ?int $fileSize,
        public readonly array $clipFiles,
        public readonly ?string $webhookStatus,
        /** Milliseconds since the Unix epoch. */
        public readonly ?int $createdAt,
        /** Milliseconds since the Unix epoch. */
        public readonly ?int $finishedAt,
        public readonly JobMetrics $metrics,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $rawStatus = Data::string($data, 'status') ?? '';
        $failure = Data::object($data, 'failure');
        $contentNotice = Data::object($data, 'content_notice');

        return new self(
            Data::string($data, 'id') ?? '',
            Data::string($data, 'url') ?? '',
            $rawStatus,
            JobStatus::tryFrom($rawStatus),
            Data::string($data, 'step'),
            Data::string($data, 's3_url'),
            Data::string($data, 's3_key'),
            Data::string($data, 'subtitle_url'),
            Data::string($data, 'thumbnail_url'),
            Data::string($data, 'error'),
            Data::string($data, 'error_type'),
            Data::string($data, 'failure_kind'),
            $failure === null ? null : Failure::fromArray($failure),
            Data::string($data, 'reencoding_notice'),
            $contentNotice === null ? null : ContentNotice::fromArray($contentNotice),
            Data::string($data, 'title'),
            Data::string($data, 'description'),
            Data::string($data, 'release_date'),
            Data::string($data, 'folder'),
            Data::string($data, 'batch_id'),
            Data::string($data, 'requested_quality'),
            Data::string($data, 'actual_quality'),
            Data::int($data, 'file_size'),
            array_map(ClipFile::fromArray(...), Data::objectList($data, 'clip_files')),
            Data::string($data, 'webhook_status'),
            Data::int($data, 'created_at'),
            Data::int($data, 'finished_at'),
            JobMetrics::fromArray($data),
            $data,
        );
    }

    /**
     * True once the job reached a final status (Completed, Failed, Warning,
     * Skipped, Cancelled, CancelledByAdmin). An unknown status is not final.
     */
    public function isFinal(): bool
    {
        return $this->status?->isFinal() ?? false;
    }

    public function isCompleted(): bool
    {
        return $this->status === JobStatus::Completed;
    }
}
