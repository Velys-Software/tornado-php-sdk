<?php

declare(strict_types=1);

namespace TornadoApi;

use TornadoApi\Exception\InvalidArgumentException;
use TornadoApi\Internal\Secret;

/**
 * Options of `POST /jobs`. Every option is optional: an option left to null
 * is not sent, and the API applies its own default. Use named arguments:
 *
 *     new JobOptions(format: 'mp4', maxResolution: '1080', webhookUrl: 'https://example.com/hook')
 *
 * Values are passed through unchanged; the API validates them. See
 * https://docs.tornadoapi.io for the accepted values of each option.
 */
final class JobOptions
{
    private const FIELDS = [
        'format' => 'format',
        'videoCodec' => 'video_codec',
        'audioCodec' => 'audio_codec',
        'audioBitrate' => 'audio_bitrate',
        'videoQuality' => 'video_quality',
        'filename' => 'filename',
        'folder' => 'folder',
        'webhookUrl' => 'webhook_url',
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
        'enableProgressWebhook' => 'enable_progress_webhook',
        'storageProvider' => 'storage_provider',
        'paused' => 'paused',
    ];

    private ?Secret $cookies;

    /**
     * @param string|null    $format                `mp4`, `mkv`, `webm`, `mov`, `m4a`, `mp3`, `ogg`, `opus`
     * @param string|null    $videoCodec            `copy`, `h264`, `h265`/`hevc`, `vp9`, `vp8`
     * @param string|null    $audioCodec            `copy`, `aac`, `opus`, `mp3`, `vorbis`
     * @param string|null    $audioBitrate          for example `192k`
     * @param int|null       $videoQuality          CRF 0-51, used when `videoCodec` is not `copy`
     * @param string|null    $filename              without extension
     * @param string|null    $folder                folder prefix in your storage
     * @param string|null    $webhookUrl            receives a POST when the job ends
     * @param string|null    $qualityPreset         `highest`, `high`, `medium`, `low`, `lowest`
     * @param string|null    $maxResolution         `best`, `lowest`, `2160`, `1440`, `1080`, `720`, `480`, `360`, `240`, `144`
     * @param string|null    $clipStart             seconds, `MM:SS` or `HH:MM:SS`
     * @param string|null    $clipEnd               seconds, `MM:SS` or `HH:MM:SS`
     * @param list<Clip>|null $clips                1 to 100 excerpts from one download; exclusive with clipStart/clipEnd
     * @param int|null       $maxDuration           recording cap in seconds (live streams)
     * @param Storage|null   $storage               inline credentials; exclusive with storageProvider
     * @param string|null    $storageProvider       saved destination to use: `s3`, `blob`, `gcs`, `oss`
     * @param bool|null      $paused                Spotify show batches: create the batch paused
     * @param string|null    $cookies               Netscape cookies.txt content of an age-verified account, for an age-restricted video
     */
    public function __construct(
        public readonly ?string $format = null,
        public readonly ?string $videoCodec = null,
        public readonly ?string $audioCodec = null,
        public readonly ?string $audioBitrate = null,
        public readonly ?int $videoQuality = null,
        public readonly ?string $filename = null,
        public readonly ?string $folder = null,
        public readonly ?string $webhookUrl = null,
        public readonly ?bool $audioOnly = null,
        public readonly ?bool $downloadSubtitles = null,
        public readonly ?bool $downloadThumbnail = null,
        public readonly ?string $qualityPreset = null,
        public readonly ?string $maxResolution = null,
        public readonly ?string $clipStart = null,
        public readonly ?string $clipEnd = null,
        public readonly ?array $clips = null,
        public readonly ?bool $liveRecording = null,
        public readonly ?bool $liveFromStart = null,
        public readonly ?int $maxDuration = null,
        public readonly ?bool $waitForVideo = null,
        public readonly ?bool $enableProgressWebhook = null,
        public readonly ?Storage $storage = null,
        public readonly ?string $storageProvider = null,
        public readonly ?bool $paused = null,
        #[\SensitiveParameter] ?string $cookies = null,
    ) {
        $this->cookies = $cookies === null ? null : new Secret($cookies);
        // Keep the cookies out of stack traces on PHP 8.1 (no #[\SensitiveParameter]).
        $cookies = null;
        if ($clips !== null) {
            foreach ($clips as $clip) {
                if (!$clip instanceof Clip) {
                    throw new InvalidArgumentException('Each item of $clips must be a ' . Clip::class . ' instance.');
                }
            }
        }
    }

    public function hasCookies(): bool
    {
        return $this->cookies !== null;
    }

    /**
     * The JSON object sent to the API, without the `url` field. Contains
     * credentials and cookies when they were set.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [];
        foreach (self::FIELDS as $property => $field) {
            if ($this->{$property} !== null) {
                $data[$field] = $this->{$property};
            }
        }
        if ($this->clips !== null) {
            $data['clips'] = array_map(static fn (Clip $clip): array => $clip->toArray(), array_values($this->clips));
        }
        if ($this->storage !== null) {
            $data['storage'] = $this->storage->toArray();
        }
        if ($this->cookies !== null) {
            $data['cookies'] = $this->cookies->reveal();
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $data = [];
        foreach (self::FIELDS as $property => $field) {
            if ($this->{$property} !== null) {
                $data[$property] = $this->{$property};
            }
        }
        if ($this->clips !== null) {
            $data['clips'] = $this->clips;
        }
        if ($this->storage !== null) {
            $data['storage'] = $this->storage;
        }
        if ($this->cookies !== null) {
            $data['cookies'] = '[redacted]';
        }

        return $data;
    }
}
