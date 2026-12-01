<?php

declare(strict_types=1);

namespace TornadoApi\Model;

/**
 * Status of a playlist, channel or Spotify show batch (`GET /batch/{id}`).
 */
enum BatchStatus: string
{
    /** Created with `paused: true`, waiting for `POST /batch/{id}/start`. */
    case Paused = 'paused';
    /** In progress. */
    case Processing = 'processing';
    /** Every episode finished successfully. */
    case Completed = 'completed';
    /** Every episode is done, but some failed or were skipped. */
    case Finished = 'finished';

    public function isFinal(): bool
    {
        return $this === self::Completed || $this === self::Finished;
    }
}
