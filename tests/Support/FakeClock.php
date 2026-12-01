<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Support;

use TornadoApi\Clock\Clock;

/**
 * Clock that never waits: sleep() only moves the time forward and records the delay.
 */
final class FakeClock implements Clock
{
    /** @var list<float> */
    public array $sleeps = [];

    public function __construct(
        private float $now = 1000.0,
        private float $unixTime = 1_767_225_600.0,
    ) {
    }

    public function now(): float
    {
        return $this->now;
    }

    public function unixTime(): float
    {
        return $this->unixTime;
    }

    public function sleep(float $seconds): void
    {
        $this->sleeps[] = $seconds;
        $this->now += max(0.0, $seconds);
        $this->unixTime += max(0.0, $seconds);
    }
}
