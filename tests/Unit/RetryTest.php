<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TornadoApi\Exception\InvalidRequestException;
use TornadoApi\Exception\RateLimitException;
use TornadoApi\Exception\ServerException;
use TornadoApi\Exception\TransportException;
use TornadoApi\Exception\UnexpectedResponseException;
use TornadoApi\Tests\Support\ClientFactory;

final class RetryTest extends TestCase
{
    use ClientFactory;

    private const API_KEY = 'sk_test_0123456789abcdef';

    private const USAGE = ['client_name' => 'Test', 'usage_count' => 1, 'storage_usage_gb' => 0.0];

    public function testRateLimitWaitsForRetryAfterHeader(): void
    {
        $client = $this->client();
        $this->transport->json(429, ['error' => 'rate_limit_exceeded', 'retry_after' => 1], ['Retry-After' => '2']);
        $this->transport->json(200, self::USAGE);

        $usage = $client->getUsage();

        self::assertSame('Test', $usage->clientName);
        self::assertCount(2, $this->transport->requests);
        self::assertSame([2.0], $this->clock->sleeps);
    }

    public function testRetryAfterFromJsonBodyWhenNoHeader(): void
    {
        $client = $this->client();
        $this->transport->json(503, ['error' => 'Service is draining, try another node', 'retry_after' => 30]);
        $this->transport->json(200, self::USAGE);

        $client->getUsage();

        self::assertSame([30.0], $this->clock->sleeps);
    }

    public function testServerErrorsUseIncreasingBackoffThenGiveUp(): void
    {
        $client = $this->client(maxRetries: 3);
        for ($i = 0; $i < 4; ++$i) {
            $this->transport->json(500, ['error' => 'internal_error']);
        }

        try {
            $client->getUsage();
            self::fail('An exception was expected.');
        } catch (ServerException $e) {
            self::assertSame(500, $e->getStatusCode());
            self::assertSame('internal_error', $e->getErrorCode());
        }

        self::assertCount(4, $this->transport->requests);
        self::assertCount(3, $this->clock->sleeps);
        // initialRetryDelay 0.5 s, doubled each time, with jitter between half and all of the ceiling.
        foreach ([0.5, 1.0, 2.0] as $i => $ceiling) {
            self::assertGreaterThanOrEqual($ceiling / 2, $this->clock->sleeps[$i]);
            self::assertLessThanOrEqual($ceiling, $this->clock->sleeps[$i]);
        }
    }

    public function testBackoffIsCappedByMaxRetryDelay(): void
    {
        $client = $this->client(maxRetries: 8, maxRetryDelay: 3.0);
        for ($i = 0; $i < 8; ++$i) {
            $this->transport->json(502, ['error' => 'bad gateway']);
        }
        $this->transport->json(200, self::USAGE);

        $client->getUsage();

        self::assertCount(8, $this->clock->sleeps);
        self::assertLessThanOrEqual(3.0, max($this->clock->sleeps));
    }

    public function testNoRetryWhenDisabled(): void
    {
        $client = $this->client(maxRetries: 0);
        $this->transport->json(429, ['error' => 'rate_limit_exceeded'], ['Retry-After' => '1']);

        try {
            $client->getUsage();
            self::fail('An exception was expected.');
        } catch (RateLimitException $e) {
            self::assertSame(1.0, $e->getRetryAfter());
        }
        self::assertCount(1, $this->transport->requests);
        self::assertSame([], $this->clock->sleeps);
    }

    public function testRetryAfterLongerThanMaxRetryDelayIsNotWaitedFor(): void
    {
        $client = $this->client(maxRetryDelay: 10.0);
        $this->transport->json(429, ['error' => 'Server is at capacity, please retry later', 'queue_depth' => 5000, 'retry_after' => 30], ['Retry-After' => '30']);

        try {
            $client->getUsage();
            self::fail('An exception was expected.');
        } catch (RateLimitException $e) {
            self::assertSame(30.0, $e->getRetryAfter());
        }
        self::assertCount(1, $this->transport->requests);
        self::assertSame([], $this->clock->sleeps);
    }

    public function testJobCreationIsRetriedOnRateLimit(): void
    {
        $client = $this->client();
        $this->transport->json(429, ['error' => 'rate_limit_exceeded'], ['Retry-After' => '1']);
        $this->transport->json(201, ['job_id' => 'j1']);

        $result = $client->createJob('https://www.youtube.com/watch?v=x');

        self::assertSame('j1', $result->jobId);
        self::assertCount(2, $this->transport->requests);
        self::assertSame($this->transport->requests[0]->body(), $this->transport->requests[1]->body());
    }

    public function testJobCreationIsNotRetriedOnServerErrorByDefault(): void
    {
        $client = $this->client();
        $this->transport->json(503, ['error' => 'Service is draining, try another node', 'retry_after' => 30], ['Retry-After' => '30']);

        try {
            $client->createJob('https://www.youtube.com/watch?v=x');
            self::fail('An exception was expected.');
        } catch (ServerException $e) {
            self::assertSame(503, $e->getStatusCode());
            self::assertSame(30.0, $e->getRetryAfter());
        }
        self::assertCount(1, $this->transport->requests);
    }

    public function testBulkAndRetryAreNotRetriedOnServerErrorByDefault(): void
    {
        $client = $this->client();
        $this->transport->json(500, ['error' => 'Internal server error']);
        $this->transport->json(500, ['error' => 'Internal server error']);

        try {
            $client->createBulkJobs(['https://www.youtube.com/watch?v=x']);
            self::fail('An exception was expected.');
        } catch (ServerException) {
        }
        try {
            $client->retryJob('j1');
            self::fail('An exception was expected.');
        } catch (ServerException) {
        }
        self::assertCount(2, $this->transport->requests);
    }

    public function testJobCreationRetriedOnServerErrorWhenEnabled(): void
    {
        $client = $this->client(retryJobCreationOnServerError: true);
        $this->transport->json(500, ['error' => 'Internal server error']);
        $this->transport->json(201, ['job_id' => 'j1']);

        self::assertSame('j1', $client->createJob('https://www.youtube.com/watch?v=x')->jobId);
        self::assertCount(2, $this->transport->requests);
    }

    public function testConfirmedCreationWithAnUnreadableBodyIsNotSentAgain(): void
    {
        $client = $this->client(retryJobCreationOnServerError: true);
        $this->transport->raw(201, '{"job_id":');

        try {
            $client->createJob('https://www.youtube.com/watch?v=x');
            self::fail('An exception was expected.');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('The API created the job, but its ID was lost', $e->getMessage());
        }
        self::assertCount(1, $this->transport->requests);
    }

    /**
     * @return iterable<string, array{TransportException|int}>
     */
    public static function lostAttempts(): iterable
    {
        yield 'lost connection' => [new TransportException('connection reset')];
        yield '5xx' => [500];
    }

    private function failFirst(TransportException|int $failure): void
    {
        if ($failure instanceof TransportException) {
            $this->transport->fail($failure);
        } else {
            $this->transport->json($failure, ['error' => 'first failure']);
        }
    }

    #[DataProvider('lostAttempts')]
    public function testCancelRefusedAfterALostAttemptSucceedsWhenTheJobIsCancelled(TransportException|int $failure): void
    {
        $client = $this->client();
        $this->failFirst($failure);
        $this->transport->json(400, ['error' => 'Job cannot be cancelled (already finished)']);
        $this->transport->json(200, ['id' => 'j1', 'status' => 'Cancelled']);

        $result = $client->cancelJob('j1');

        self::assertSame('j1', $result->jobId);
        self::assertSame('cancelled', $result->status);
        self::assertSame('GET', $this->transport->last()->method());
        self::assertCount(3, $this->transport->requests);
    }

    public function testCancelRefusedAfterALostAttemptFailsWhenTheJobIsNotCancelled(): void
    {
        foreach ([[200, ['id' => 'j1', 'status' => 'Completed']], [404, null]] as [$status, $job]) {
            $client = $this->client();
            $this->transport->fail(new TransportException('connection reset'));
            $this->transport->json(400, ['error' => 'Job cannot be cancelled (already finished)']);
            $this->transport->json($status, $job);

            try {
                $client->cancelJob('j1');
                self::fail('An exception was expected.');
            } catch (InvalidRequestException $e) {
                self::assertSame('Job cannot be cancelled (already finished)', $e->getErrorCode());
            }
            self::assertSame(0, $this->transport->remaining());
        }
    }

    public function testCancelRefusedWithoutALostAttemptIsReportedAsIs(): void
    {
        $client = $this->client();
        $this->transport->fail(new TransportException('connect failed', connectionFailed: true));
        $this->transport->json(429, ['error' => 'rate_limit_exceeded']);
        $this->transport->json(400, ['error' => 'Job cannot be cancelled (already finished)']);

        $this->expectException(InvalidRequestException::class);
        $client->cancelJob('j1');
    }

    #[DataProvider('lostAttempts')]
    public function testDeleteFileRefusedAfterALostAttemptReportsTheFirstFailure(TransportException|int $failure): void
    {
        $client = $this->client();
        $this->failFirst($failure);
        $this->transport->json(503, ['error' => 'second failure']);
        $this->transport->json(400, ['error' => 'Job has no file to delete']);

        try {
            $client->deleteJobFile('j1');
            self::fail('An exception was expected.');
        } catch (TransportException|ServerException $e) {
            self::assertStringContainsString($failure instanceof TransportException ? 'connection reset' : 'first failure', $e->getMessage());
        }
    }

    public function testDeleteFileRefusedAtOnceIsReportedAsIs(): void
    {
        $client = $this->client();
        $this->transport->json(400, ['error' => 'Job has no file to delete']);

        $this->expectException(InvalidRequestException::class);
        $client->deleteJobFile('j1');
    }

    public function testOnlyRequestsSafeToRepeatAreMarkedIdempotent(): void
    {
        $client = $this->client();
        $calls = [
            'getMetadata' => [true, static fn () => $client->getMetadata('u')],
            'isShort' => [true, static fn () => $client->isShort('u')],
            'startBatch' => [true, static fn () => $client->startBatch('b')],
            'getJob' => [true, static fn () => $client->getJob('j')],
            'createJob' => [false, static fn () => $client->createJob('u')],
            'createBulkJobs' => [false, static fn () => $client->createBulkJobs(['u'])],
            'retryJob' => [false, static fn () => $client->retryJob('j')],
            'cancelJob' => [false, static fn () => $client->cancelJob('j')],
            'deleteJobFile' => [false, static fn () => $client->deleteJobFile('j')],
        ];
        foreach ($calls as $name => [$idempotent, $call]) {
            $this->transport->json(200, ['id' => 'x']);
            $call();
            self::assertSame($idempotent, $this->transport->last()->isIdempotent(), $name);
        }
    }

    public function testReadOnlyPostsAreRetriedOnServerError(): void
    {
        $client = $this->client();
        $this->transport->json(503, ['error' => 'capacity', 'retry_after' => 2]);
        $this->transport->json(200, ['title' => 'x']);
        $this->transport->json(502, ['error' => 'Unable to determine video dimensions from YouTube, please retry']);
        $this->transport->json(200, ['is_short' => false, 'video_type' => 'video']);
        $this->transport->json(503, ['error' => 'partial start', 'started_jobs' => 1, 'failed_jobs' => 1]);
        $this->transport->json(200, ['batch_id' => 'b', 'started_jobs' => 1, 'status' => 'processing']);

        self::assertSame('x', $client->getMetadata('https://www.youtube.com/watch?v=x')->title);
        self::assertSame('video', $client->isShort('https://www.youtube.com/watch?v=x')->videoType);
        self::assertSame(1, $client->startBatch('b')->startedJobs);
        self::assertCount(6, $this->transport->requests);
    }

    public function testNetworkErrorsAreRetriedForReads(): void
    {
        $client = $this->client();
        $this->transport->fail(new TransportException('timeout', timeout: true));
        $this->transport->json(200, self::USAGE);

        $client->getUsage();

        self::assertCount(2, $this->transport->requests);
        self::assertCount(1, $this->clock->sleeps);
    }

    public function testJobCreationRetriedAfterConnectionFailureOnly(): void
    {
        $client = $this->client();
        $this->transport->fail(new TransportException('connect failed', connectionFailed: true));
        $this->transport->json(201, ['job_id' => 'j1']);
        $this->transport->fail(new TransportException('timeout', timeout: true));

        self::assertSame('j1', $client->createJob('https://www.youtube.com/watch?v=x')->jobId);

        try {
            $client->createJob('https://www.youtube.com/watch?v=y');
            self::fail('An exception was expected.');
        } catch (TransportException $e) {
            self::assertTrue($e->isTimeout());
        }
        self::assertCount(3, $this->transport->requests);
    }

    public function testNetworkErrorAfterLastRetryIsThrown(): void
    {
        $client = $this->client(maxRetries: 1);
        $this->transport->fail(new TransportException('reset'));
        $this->transport->fail(new TransportException('reset again'));

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('reset again');
        $client->getUsage();
    }

    public function testCurlErrorClassification(): void
    {
        $timeout = TransportException::fromCurl(28, 'Operation timed out after 500 milliseconds', 'GET', 'https://api.example.test/usage');
        self::assertTrue($timeout->isTimeout());
        self::assertFalse($timeout->isConnectionFailure());
        self::assertSame('Network error on GET https://api.example.test/usage: Operation timed out after 500 milliseconds (curl error 28)', $timeout->getMessage());

        $refused = TransportException::fromCurl(7, 'Failed to connect', 'POST', 'https://api.example.test/jobs');
        self::assertTrue($refused->isConnectionFailure());
        self::assertFalse($refused->isTimeout());
    }
}
