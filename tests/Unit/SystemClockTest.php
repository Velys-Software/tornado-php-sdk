<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TornadoApi\Clock\SystemClock;

final class SystemClockTest extends TestCase
{
    public function testShortSleep(): void
    {
        $clock = new SystemClock();
        $started = $clock->now();
        $clock->sleep(0.05);

        self::assertGreaterThanOrEqual(0.049, $clock->now() - $started);
    }

    public function testSleepLongerThan71MinutesDoesNotReturnAtOnce(): void
    {
        $code = 'require ' . var_export(__DIR__ . '/../../vendor/autoload.php', true) . '; (new ' . SystemClock::class . '())->sleep(4295.0);';
        $process = proc_open([\PHP_BINARY, '-r', $code], [], $pipes);
        self::assertIsResource($process);
        usleep(500_000);
        $status = proc_get_status($process);
        proc_terminate($process);
        proc_close($process);

        self::assertTrue($status['running'], 'sleep(4295) returned after less than half a second.');
    }
}
