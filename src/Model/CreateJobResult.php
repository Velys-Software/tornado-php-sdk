<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `POST /jobs`.
 *
 * A single video returns a `job_id`. A YouTube playlist, a YouTube channel or
 * a Spotify show returns a batch instead (`batch_id` plus one job per item).
 */
final class CreateJobResult
{
    /**
     * @param list<Episode>        $episodes
     * @param list<string>         $jobIds
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?string $jobId,
        public readonly ?string $batchId,
        /** Spotify show batches. */
        public readonly ?int $totalEpisodes,
        /** YouTube playlist and channel batches. */
        public readonly ?int $totalVideos,
        /** Spotify show batches: whether the batch was created paused. */
        public readonly ?bool $paused,
        public readonly array $episodes,
        /** Every job created: the single `job_id`, or `episode_jobs` / `video_jobs` of a batch. */
        public readonly array $jobIds,
        /** YouTube channel batches. */
        public readonly ?string $channelId,
        /** YouTube channel batches. */
        public readonly ?string $playlistId,
        /** A requested conversion will not be applied: the file is delivered with its source codecs. */
        public readonly ?string $reencodingNotice,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $jobId = Data::string($data, 'job_id');
        if ($jobId !== null) {
            $jobIds = [$jobId];
        } elseif (\array_key_exists('episode_jobs', $data)) {
            $jobIds = Data::stringList($data, 'episode_jobs');
        } else {
            $jobIds = Data::stringList($data, 'video_jobs');
        }

        return new self(
            $jobId,
            Data::string($data, 'batch_id'),
            Data::int($data, 'total_episodes'),
            Data::int($data, 'total_videos'),
            Data::bool($data, 'paused'),
            array_map(Episode::fromArray(...), Data::objectList($data, 'episodes')),
            $jobIds,
            Data::string($data, 'channel_id'),
            Data::string($data, 'playlist_id'),
            Data::string($data, 'reencoding_notice'),
            $data,
        );
    }

    public function isBatch(): bool
    {
        return $this->batchId !== null;
    }
}
