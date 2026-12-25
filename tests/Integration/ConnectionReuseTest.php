<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Integration;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use TornadoApi\Client;
use TornadoApi\Exception\TransportException;
use TornadoApi\Tests\Support\FakeClock;

/**
 * Default curl transport against a server that drops a kept-alive connection
 * after reading a request (tests/Server/keepalive.php).
 */
#[RequiresPhpExtension('curl')]
final class ConnectionReuseTest extends TestCase
{
    /** @var resource */
    private $process;
    /** @var resource */
    private $output;
    private Client $client;

    protected function setUp(): void
    {
        $process = proc_open([\PHP_BINARY, __DIR__ . '/../Server/keepalive.php'], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $this->process = $process;
        $this->output = $pipes[1];
        $port = trim((string) fgets($this->output));
        $this->client = new Client('sk_test_key', baseUrl: 'http://127.0.0.1:' . $port, timeout: 1.0, maxRetries: 0, clock: new FakeClock());
    }

    protected function tearDown(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }

    /**
     * @return list<string>
     */
    private function receivedRequests(): array
    {
        proc_terminate($this->process);

        return explode("\n", trim((string) stream_get_contents($this->output)));
    }

    public function testJobCreationIsNeverSentTwiceWhenAReusedConnectionDrops(): void
    {
        $this->client->getUsage();
        foreach (['a', 'b'] as $video) {
            try {
                $this->client->createJob('https://www.youtube.com/watch?v=' . $video);
            } catch (TransportException) {
            }
        }
        try {
            $this->client->retryJob('old-job');
        } catch (TransportException) {
        }

        self::assertSame(['GET /usage', 'POST /jobs', 'POST /jobs', 'POST /jobs/old-job/retry'], $this->receivedRequests());
    }

    public function testTimeoutOnAReusedConnectionIsNotAConnectionFailure(): void
    {
        $this->client->getUsage();
        try {
            $this->client->getJob('hang');
            self::fail('An exception was expected.');
        } catch (TransportException $e) {
            self::assertTrue($e->isTimeout());
            self::assertFalse($e->isConnectionFailure());
        }
        self::assertSame(['GET /usage', 'GET /jobs/hang'], $this->receivedRequests());
    }
}
