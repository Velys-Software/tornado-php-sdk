<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * A playlist, channel or Spotify show batch (`GET /batch/{id}`).
 */
final class Batch
{
    /**
     * @param list<string>         $episodeJobs
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly string $id,
        /** Original playlist or show URL (historical field name). */
        public readonly ?string $showUrl,
        public readonly string $rawStatus,
        /** Null when the API sends a status this SDK version does not know. */
        public readonly ?BatchStatus $status,
        public readonly ?string $folder,
        public readonly int $totalEpisodes,
        public readonly int $completedEpisodes,
        public readonly int $failedEpisodes,
        public readonly int $skippedEpisodes,
        public readonly array $episodeJobs,
        public readonly array $raw,
    ) {
    }

    /**
     * Missing counters read as 0.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $rawStatus = Data::string($data, 'status') ?? '';

        return new self(
            Data::string($data, 'id') ?? '',
            Data::string($data, 'show_url'),
            $rawStatus,
            BatchStatus::tryFrom($rawStatus),
            Data::string($data, 'folder'),
            Data::int($data, 'total_episodes') ?? 0,
            Data::int($data, 'completed_episodes') ?? 0,
            Data::int($data, 'failed_episodes') ?? 0,
            Data::int($data, 'skipped_episodes') ?? 0,
            Data::stringList($data, 'episode_jobs'),
            $data,
        );
    }

    /**
     * Completed, failed and skipped episodes.
     */
    public function doneEpisodes(): int
    {
        return $this->completedEpisodes + $this->failedEpisodes + $this->skippedEpisodes;
    }

    /**
     * Progress in percent, as documented: (completed + failed + skipped) / total * 100.
     */
    public function progressPercent(): float
    {
        return $this->totalEpisodes > 0 ? $this->doneEpisodes() / $this->totalEpisodes * 100 : 0.0;
    }

    /**
     * True when the status is `completed` or `finished`, or when every episode is done.
     */
    public function isFinal(): bool
    {
        if ($this->status?->isFinal() ?? false) {
            return true;
        }

        return $this->totalEpisodes > 0 && $this->doneEpisodes() >= $this->totalEpisodes;
    }
}
