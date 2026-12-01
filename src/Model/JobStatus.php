<?php

declare(strict_types=1);

namespace TornadoApi\Model;

/**
 * Job status as returned by `GET /jobs/{id}` and `GET /jobs`.
 */
enum JobStatus: string
{
    /** Queued, waiting for a worker. */
    case Pending = 'Pending';
    /** Being downloaded, processed or uploaded. */
    case Processing = 'Processing';
    /** The file was delivered. */
    case Completed = 'Completed';
    /** Processing failed or the worker refused the key at pickup. */
    case Failed = 'Failed';
    /** The source refused the content, or the job hit a worker-side limit. */
    case Warning = 'Warning';
    /** Deliberately not processed (DRM-protected audio-only Spotify episode, job too old in the queue). */
    case Skipped = 'Skipped';
    /** Cancelled with `DELETE /jobs/{id}`. */
    case Cancelled = 'Cancelled';
    /** Cancelled by a Tornado API operator. */
    case CancelledByAdmin = 'CancelledByAdmin';

    /**
     * True for the statuses the documentation marks as final.
     */
    public function isFinal(): bool
    {
        return $this !== self::Pending && $this !== self::Processing;
    }

    /**
     * Value accepted by the `status` filter of `GET /jobs`.
     */
    public function filterValue(): string
    {
        return match ($this) {
            self::CancelledByAdmin => 'cancelled_by_admin',
            default => strtolower($this->value),
        };
    }
}
