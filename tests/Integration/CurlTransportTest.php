<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use TornadoApi\Client;
use TornadoApi\Exception\AuthenticationException;
use TornadoApi\Exception\InvalidRequestException;
use TornadoApi\Exception\NotFoundException;
use TornadoApi\Exception\ServerException;
use TornadoApi\Exception\TransportException;
use TornadoApi\Exception\WaitTimeoutException;
use TornadoApi\JobOptions;
use TornadoApi\Model\JobStatus;
use TornadoApi\Storage;
use TornadoApi\Tests\Support\BuiltinServer;
use TornadoApi\Tests\Support\FakeClock;

/**
 * End-to-end tests of the default curl transport against a simulated API
 * served by PHP's built-in web server (tests/Server/router.php).
 */
#[RequiresPhpExtension('curl')]
final class CurlTransportTest extends TestCase
{
    private const KEY = 'sk_test_valid_key';

    private FakeClock $clock;

    public static function setUpBeforeClass(): void
    {
        BuiltinServer::start();
    }

    public static function tearDownAfterClass(): void
    {
        BuiltinServer::stop();
    }

    protected function setUp(): void
    {
        BuiltinServer::reset();
        $this->clock = new FakeClock();
    }

    private function client(string $key = self::KEY, float $timeout = 10.0, int $maxRetries = 3): Client
    {
        return new Client($key, baseUrl: BuiltinServer::baseUrl(), timeout: $timeout, connectTimeout: 2.0, maxRetries: $maxRetries, clock: $this->clock);
    }

    public function testCreateJobOverHttp(): void
    {
        $result = $this->client()->createJob('https://www.youtube.com/watch?v=dQw4w9WgXcQ', new JobOptions(format: 'mp4', maxResolution: '720'));

        self::assertSame('550e8400-e29b-41d4-a716-446655440000', $result->jobId);
        $requests = BuiltinServer::requests();
        self::assertCount(1, $requests);
        $request = $requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('/jobs', $request['path']);
        self::assertSame(Client::USER_AGENT, $request['headers']['user-agent']);
        self::assertSame(self::KEY, $request['headers']['x-api-key']);
        self::assertSame('application/json', $request['headers']['content-type']);
        self::assertSame('application/json', $request['headers']['accept']);
        self::assertSame(
            ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'format' => 'mp4', 'max_resolution' => '720'],
            json_decode($request['body'], true),
        );
    }

    public function testSpotifyShowBatchOverHttp(): void
    {
        $result = $this->client()->createJob('https://open.spotify.com/show/7iQXmUT7XGuZSzAMjoNWlX', new JobOptions(paused: true));

        self::assertTrue($result->isBatch());
        self::assertSame(['ep-1', 'ep-2'], $result->jobIds);
        self::assertSame('Episode 2', $result->episodes[1]->title);
    }

    public function testGetAndListJobsOverHttp(): void
    {
        $client = $this->client();

        $job = $client->getJob('550e8400-e29b-41d4-a716-446655440000');
        self::assertSame(JobStatus::Completed, $job->status);
        self::assertSame('1080p', $job->actualQuality);

        $list = $client->listJobs(limit: 5, offset: 10, status: JobStatus::Completed);
        self::assertSame(5, $list->limit);
        self::assertSame(10, $list->offset);
        self::assertSame('limit=5&offset=10&status=completed', BuiltinServer::requests()[1]['query']);
        self::assertSame('', BuiltinServer::requests()[1]['body']);
    }

    public function testPostWithoutBodyAndDeleteWithBody(): void
    {
        $client = $this->client();

        $retry = $client->retryJob('old-job');
        self::assertSame('new-job', $retry->jobId);
        self::assertSame('old-job', $retry->originalJobId);

        $deleted = $client->deleteJobFile('old-job', Storage::s3('https://r2.example.test', 'bucket', 'auto', 'ak', 'sk'));
        self::assertSame('videos/my-video.mp4', $deleted->deletedKey);

        $cancel = $client->cancelJob('old-job');
        self::assertSame('cancelled', $cancel->status);

        [$retryRequest, $deleteRequest, $cancelRequest] = BuiltinServer::requests();
        self::assertSame('POST', $retryRequest['method']);
        self::assertSame('', $retryRequest['body']);
        self::assertArrayNotHasKey('content-type', $retryRequest['headers']);
        self::assertSame('DELETE', $deleteRequest['method']);
        self::assertSame('/jobs/old-job/file', $deleteRequest['path']);
        self::assertSame('s3', json_decode($deleteRequest['body'], true)['storage']['provider']);
        self::assertSame('DELETE', $cancelRequest['method']);
        self::assertSame('/jobs/old-job', $cancelRequest['path']);
    }

    public function testWaitForJobOverHttp(): void
    {
        $job = $this->client()->waitForJob('sequence', timeout: 60, pollInterval: 2);

        self::assertSame(JobStatus::Completed, $job->status);
        self::assertCount(3, BuiltinServer::requests());
        self::assertSame([2.0, 2.0], $this->clock->sleeps);
    }

    public function testRateLimitIsRetriedAfterRetryAfter(): void
    {
        $job = $this->client()->getJob('flaky');

        self::assertSame('flaky', $job->id);
        self::assertCount(2, BuiltinServer::requests());
        self::assertSame([1.0], $this->clock->sleeps);
    }

    public function testErrorsOverHttp(): void
    {
        $client = $this->client();

        try {
            $client->getJob('missing');
            self::fail('An exception was expected.');
        } catch (NotFoundException $e) {
            self::assertNull($e->getBody());
        }

        try {
            $client->createJob('https://example.test/unprocessable');
            self::fail('An exception was expected.');
        } catch (InvalidRequestException $e) {
            self::assertSame(422, $e->getStatusCode());
            self::assertSame('Failed to deserialize the JSON body into the target type', $e->getRawBody());
        }

        try {
            $client->createJob('https://example.test/draining');
            self::fail('An exception was expected.');
        } catch (ServerException $e) {
            self::assertSame(30.0, $e->getRetryAfter());
        }
        // The 503 on job creation was not retried.
        self::assertCount(3, BuiltinServer::requests());
    }

    public function testInvalidKey(): void
    {
        try {
            $this->client('sk_test_wrong_key')->getUsage();
            self::fail('An exception was expected.');
        } catch (AuthenticationException $e) {
            self::assertSame('invalid_api_key', $e->getErrorCode());
            self::assertStringNotContainsString('sk_test_wrong_key', (string) $e);
        }
    }

    public function testTimeout(): void
    {
        $started = microtime(true);
        try {
            $this->client(timeout: 0.5, maxRetries: 0)->getJob('slow');
            self::fail('An exception was expected.');
        } catch (TransportException $e) {
            self::assertTrue($e->isTimeout());
            self::assertFalse($e->isConnectionFailure());
            self::assertStringNotContainsString(self::KEY, (string) $e);
        }
        self::assertLessThan(1.8, microtime(true) - $started);
    }

    /**
     * @return iterable<string, array{\Closure(Client): mixed}>
     */
    public static function shortWaits(): iterable
    {
        yield 'job' => [static fn (Client $client) => $client->waitForJob('j1', timeout: 0.3)];
        yield 'batch' => [static fn (Client $client) => $client->waitForBatch('b1', timeout: 0.3)];
    }

    #[DataProvider('shortWaits')]
    public function testAWaitEndsAtItsLimitWhenTheApiIsSilent(\Closure $wait): void
    {
        // The system accepts the connection, and nobody reads it.
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($silent);
        $client = new Client(self::KEY, baseUrl: 'http://' . stream_socket_get_name($silent, false), timeout: 5.0);

        $started = microtime(true);
        try {
            $wait($client);
            self::fail('An exception was expected.');
        } catch (WaitTimeoutException $e) {
            $cause = $e->getPrevious();
            self::assertInstanceOf(TransportException::class, $cause);
            self::assertTrue($cause->isTimeout());
        }
        self::assertLessThan(2.0, microtime(true) - $started);
        fclose($silent);
    }

    public function testConnectionRefused(): void
    {
        $client = new Client(self::KEY, baseUrl: 'http://127.0.0.1:' . BuiltinServer::closedPort(), connectTimeout: 1.0, maxRetries: 2, clock: $this->clock);

        try {
            $client->createJob('https://www.youtube.com/watch?v=x');
            self::fail('An exception was expected.');
        } catch (TransportException $e) {
            self::assertTrue($e->isConnectionFailure());
            self::assertStringNotContainsString(self::KEY, (string) $e);
        }
        // A refused connection is retried even for job creation: nothing reached the API.
        self::assertCount(2, $this->clock->sleeps);
    }

    public function testConnectionTimeoutIsAConnectionFailure(): void
    {
        // Accepts TCP connections but never answers the TLS handshake: no request can be sent.
        $listener = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($listener);
        $client = new Client(self::KEY, baseUrl: 'https://' . stream_socket_get_name($listener, false), connectTimeout: 0.2, maxRetries: 1, clock: $this->clock);

        try {
            $client->createJob('https://www.youtube.com/watch?v=x');
            self::fail('An exception was expected.');
        } catch (TransportException $e) {
            self::assertTrue($e->isTimeout());
            self::assertTrue($e->isConnectionFailure());
        }
        self::assertCount(1, $this->clock->sleeps);
    }
}
