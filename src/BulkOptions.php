<?php

declare(strict_types=1);

namespace TornadoApi;

/**
 * Options shared by every job of `POST /jobs/bulk`. An option left to null is
 * not sent. Bulk does not accept inline storage, `clips`, progress webhooks
 * or cookies.
 */
final class BulkOptions
{
    private const FIELDS = [
        'folder' => 'folder',
        'format' => 'format',
        'videoCodec' => 'video_codec',
        'audioCodec' => 'audio_codec',
        'audioBitrate' => 'audio_bitrate',
        'videoQuality' => 'video_quality',
        'audioOnly' => 'audio_only',
        'downloadSubtitles' => 'download_subtitles',
        'downloadThumbnail' => 'download_thumbnail',
        'qualityPreset' => 'quality_preset',
        'maxResolution' => 'max_resolution',
        'clipStart' => 'clip_start',
        'clipEnd' => 'clip_end',
        'liveRecording' => 'live_recording',
        'liveFromStart' => 'live_from_start',
        'maxDuration' => 'max_duration',
        'waitForVideo' => 'wait_for_video',
        'webhookUrl' => 'webhook_url',
    ];

    /**
     * @param string|null $format     defaults to `mp4` on this route; set `m4a` explicitly for audio-only M4A
     * @param string|null $webhookUrl shared by every job; each job sends its own webhook
     */
    public function __construct(
        public readonly ?string $folder = null,
        public readonly ?string $format = null,
        public readonly ?string $videoCodec = null,
        public readonly ?string $audioCodec = null,
        public readonly ?string $audioBitrate = null,
        public readonly ?int $videoQuality = null,
        public readonly ?bool $audioOnly = null,
        public readonly ?bool $downloadSubtitles = null,
        public readonly ?bool $downloadThumbnail = null,
        public readonly ?string $qualityPreset = null,
        public readonly ?string $maxResolution = null,
        public readonly ?string $clipStart = null,
        public readonly ?string $clipEnd = null,
        public readonly ?bool $liveRecording = null,
        public readonly ?bool $liveFromStart = null,
        public readonly ?int $maxDuration = null,
        public readonly ?bool $waitForVideo = null,
        public readonly ?string $webhookUrl = null,
    ) {
    }

    /**
     * The shared fields sent to the API, without `jobs`.
     *
     * @return array<string, string|int|bool>
     */
    public function toArray(): array
    {
        $data = [];
        foreach (self::FIELDS as $property => $field) {
            if ($this->{$property} !== null) {
                $data[$field] = $this->{$property};
            }
        }

        return $data;
    }
}
