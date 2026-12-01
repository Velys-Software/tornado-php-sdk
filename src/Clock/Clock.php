<?php

declare(strict_types=1);

namespace TornadoApi\Clock;

/**
 * Time source used for retry delays and polling. Swap it in tests to avoid
 * real waiting.
 */
interface Clock
{
    /**
     * Monotonic time in seconds (only differences between two calls are meaningful).
     */
    public function now(): float;

    /**
     * Current Unix time in seconds, used to read a `Retry-After` HTTP date.
     */
    public function unixTime(): float;

    public function sleep(float $seconds): void;
}
