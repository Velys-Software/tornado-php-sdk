<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Processing measurements reported on persisted jobs. Every field is null
 * when the API did not return it (for example on Pending or Processing jobs).
 */
final class JobMetrics
{
    private function __construct(
        public readonly ?float $downloadSpeedMbps,
        public readonly ?float $uploadSpeedMbps,
        public readonly ?int $extractDurationMs,
        public readonly ?int $downloadDurationMs,
        public readonly ?int $muxDurationMs,
        public readonly ?int $uploadDurationMs,
        public readonly ?int $totalDurationMs,
        public readonly ?int $precheckDurationMs,
        public readonly ?int $ioWaitMs,
        public readonly ?int $cpuWaitMs,
        public readonly ?int $uploadWaitMs,
        public readonly ?int $subtitleDurationMs,
        public readonly ?int $fileMoveMs,
        public readonly ?int $queueWaitMs,
        public readonly ?string $nativeVideoCodec,
        public readonly ?string $nativeAudioCodec,
        /** Download path that delivered the file: `primary`, `primary_alt`, `fallback_1`, `fallback_2`, `fallback_3` or `other`. */
        public readonly ?string $downloadStrategy,
        public readonly ?int $cascadeTotalAttempts,
        public readonly ?int $downloadRetries,
        public readonly ?int $uploadRetries,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::float($data, 'download_speed_mbps'),
            Data::float($data, 'upload_speed_mbps'),
            Data::int($data, 'extract_duration_ms'),
            Data::int($data, 'download_duration_ms'),
            Data::int($data, 'mux_duration_ms'),
            Data::int($data, 'upload_duration_ms'),
            Data::int($data, 'total_duration_ms'),
            Data::int($data, 'precheck_duration_ms'),
            Data::int($data, 'io_wait_ms'),
            Data::int($data, 'cpu_wait_ms'),
            Data::int($data, 'upload_wait_ms'),
            Data::int($data, 'subtitle_duration_ms'),
            Data::int($data, 'file_move_ms'),
            Data::int($data, 'queue_wait_ms'),
            Data::string($data, 'native_video_codec'),
            Data::string($data, 'native_audio_codec'),
            Data::string($data, 'download_strategy'),
            Data::int($data, 'cascade_total_attempts'),
            Data::int($data, 'download_retries'),
            Data::int($data, 'upload_retries'),
        );
    }
}
