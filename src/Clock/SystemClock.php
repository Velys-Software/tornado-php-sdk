<?php

declare(strict_types=1);

namespace TornadoApi\Clock;

final class SystemClock implements Clock
{
    public function now(): float
    {
        return hrtime(true) / 1e9;
    }

    public function unixTime(): float
    {
        return microtime(true);
    }

    public function sleep(float $seconds): void
    {
        if ($seconds > 0) {
            // usleep() keeps only 32 bits of its argument: about 71 minutes.
            sleep((int) $seconds);
            usleep((int) round(fmod($seconds, 1.0) * 1_000_000));
        }
    }
}
