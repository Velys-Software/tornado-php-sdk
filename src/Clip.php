<?php

declare(strict_types=1);

namespace TornadoApi;

/**
 * One excerpt of a multi-clip job (`clips` field of `POST /jobs`).
 * Timestamps are seconds, `MM:SS` or `HH:MM:SS`.
 */
final class Clip
{
    public function __construct(
        public readonly string $clipStart,
        public readonly string $clipEnd,
    ) {
    }

    /**
     * @return array{clip_start: string, clip_end: string}
     */
    public function toArray(): array
    {
        return ['clip_start' => $this->clipStart, 'clip_end' => $this->clipEnd];
    }
}
