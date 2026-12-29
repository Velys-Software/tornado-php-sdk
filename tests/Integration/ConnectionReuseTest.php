<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Integration;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use TornadoApi\Client;
use TornadoApi\Exception\TransportException;
use TornadoApi\Http\Psr18Transport;
use TornadoApi\Http\Transport;
use TornadoApi\Tests\Support\FakeClock;
use TornadoApi\Tests\Support\Readme;

/**
 * Curl transports against a server that drops a kept-alive connection
 * after reading a request (tests/Server/keepalive.php).
 */
#[RequiresPhpExtension('curl')]
final class ConnectionReuseTest extends TestCase
{
    /** @var resource */
    private $process;
    /** @var resource */
    private $output;
    private string $baseUrl;

    protected function setUp(): void
    {
        $process = proc_open([\PHP_BINARY, __DIR__ . '/../Server/keepalive.php'], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $this->process = $process;
        $this->output = $pipes[1];
        $this->baseUrl = 'http://127.0.0.1:' . trim((string) fgets($this->output));
    }

    protected function tearDown(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }

    private function client(?Transport $transport = null, int $maxRetries = 0): Client
    {
        return new Client('sk_test_key', $this->baseUrl, timeout: 1.0, maxRetries: $maxRetries, retryJobCreationOnServerError: true, transport: $transport, clock: new FakeClock());
    }

    /**
     * @return list<string> "connection METHOD path"
     */
    private function receivedRequests(): array
    {
        proc_terminate($this->process);

        return explode("\n", trim((string) stream_get_contents($this->output)));
    }

    /**
     * The default transport, and the PSR-18 clients built as the README says.
     *
     * @return iterable<string, array{string|null}>
     */
    public static function transports(): iterable
    {
        yield 'default' => [null];
        yield 'Guzzle' => ['use GuzzleHttp\\'];
        yield 'Symfony' => ['use Symfony\\'];
    }

    private static function transport(?string $readmeExample): ?Transport
    {
        if ($readmeExample === null) {
            return null;
        }
        $factory = new Psr17Factory();

        return new Psr18Transport(Readme::run(Readme::phpBlock($readmeExample), ['apiKey' => 'sk_test_key'])['psr18Client'], $factory, $factory);
    }

    #[DataProvider('transports')]
    public function testRequestsAreNeverSentTwiceWhenAReusedConnectionDrops(?string $readmeExample): void
    {
        $client = $this->client(self::transport($readmeExample));
        $client->getUsage();
        $calls = [
            static fn () => $client->createJob('https://www.youtube.com/watch?v=a'),
            static fn () => $client->createJob('https://www.youtube.com/watch?v=b'),
            static fn () => $client->createBulkJobs(['https://www.youtube.com/watch?v=c']),
            static fn () => $client->retryJob('old-job'),
            static fn () => $client->cancelJob('old-job'),
            static fn () => $client->deleteJobFile('old-job'),
        ];
        foreach ($calls as $call) {
            try {
                $call();
            } catch (TransportException) {
            }
        }

        self::assertSame([
            '1 GET /usage',
            '2 POST /jobs',
            '3 POST /jobs',
            '4 POST /jobs/bulk',
            '5 POST /jobs/old-job/retry',
            '6 DELETE /jobs/old-job',
            '7 DELETE /jobs/old-job/file',
        ], $this->receivedRequests());
    }

    public function testIdempotentPostsShareOneConnection(): void
    {
        $client = $this->client();
        for ($i = 0; $i < 3; ++$i) {
            $client->isShort('https://www.youtube.com/watch?v=a');
        }
        $client->createJob('https://www.youtube.com/watch?v=a');
        $client->createJob('https://www.youtube.com/watch?v=b');

        self::assertSame(['1 POST /is-short', '1 POST /is-short', '1 POST /is-short', '2 POST /jobs', '3 POST /jobs'], $this->receivedRequests());
    }

    #[DataProvider('transports')]
    public function testConfirmedCreationIsNotSentAgainWhenItsBodyIsCut(?string $readmeExample): void
    {
        $this->assertCreationIsNotSentAgain($this->client(self::transport($readmeExample), maxRetries: 2), 'cut');
    }

    public function testConfirmedCreationIsNotSentAgainWhenItsBodyTimesOut(): void
    {
        self::assertTrue($this->assertCreationIsNotSentAgain($this->client(maxRetries: 2), 'stall')->isTimeout());
    }

    private function assertCreationIsNotSentAgain(Client $client, string $video): TransportException
    {
        try {
            $client->createJob('https://www.youtube.com/watch?v=' . $video);
            self::fail('An exception was expected.');
        } catch (TransportException $e) {
            self::assertSame(['1 POST /jobs'], $this->receivedRequests());
            self::assertStringContainsString('The API created the job, but its ID was lost', $e->getMessage());
            self::assertSame(200, $e->getResponseStatus());
        }

        return $e;
    }

    public function testTimeoutOnAReusedConnectionIsNotAConnectionFailure(): void
    {
        $client = $this->client();
        $client->getUsage();
        try {
            $client->getJob('hang');
            self::fail('An exception was expected.');
        } catch (TransportException $e) {
            self::assertTrue($e->isTimeout());
            self::assertFalse($e->isConnectionFailure());
            self::assertNull($e->getResponseStatus());
        }
        self::assertSame(['1 GET /usage', '1 GET /jobs/hang'], $this->receivedRequests());
    }
}
