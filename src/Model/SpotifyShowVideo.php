<?php

declare(strict_types=1);

namespace TornadoApi\Model;

use TornadoApi\Internal\Data;

/**
 * Response of `GET /spotify/show/{id}/hasVideo`.
 */
final class SpotifyShowVideo
{
    /**
     * @param array<string, mixed> $raw
     */
    private function __construct(
        public readonly ?string $showId,
        /** True when at least one episode has a video variant. */
        public readonly ?bool $hasVideo,
        public readonly ?int $episodesScanned,
        public readonly ?int $totalEpisodes,
        /** When false, `hasVideo: false` only covers the inspected episodes. */
        public readonly ?bool $determinate,
        /** Served from the server-side cache. */
        public readonly ?bool $cached,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::string($data, 'show_id'),
            Data::bool($data, 'has_video'),
            Data::int($data, 'episodes_scanned'),
            Data::int($data, 'total_episodes'),
            Data::bool($data, 'determinate'),
            Data::bool($data, 'cached'),
            $data,
        );
    }
}
