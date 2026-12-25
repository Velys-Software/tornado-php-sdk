<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TornadoApi\Client;
use TornadoApi\Exception\InvalidArgumentException;
use TornadoApi\Exception\NotFoundException;
use TornadoApi\Exception\ServerException;
use TornadoApi\Exception\TransportException;
use TornadoApi\Exception\WaitTimeoutException;
use TornadoApi\Model\BatchStatus;
use TornadoApi\Model\JobStatus;
use TornadoApi\Tests\Support\ClientFactory;

final class WaitTest extends TestCase
{
    use ClientFactory;

    private const API_KEY = 'sk_test_0123456789abcdef';

    /**
     * @return array<string, mixed>
     */
    private static function job(string $status, string $step = 'Queued'): array
    {
        return ['id' => 'j1', 'url' => 'https://www.youtube.com/watch?v=x', 'status' => $status, 'step' => $step];
    }

    public function testWaitsUntilCompleted(): void
    {
        $client = $this->client();
        $this->transport->json(200, self::job('Pending'));
        $this->transport->json(200, self::job('Processing', 'Downloading'));
        $this->transport->json(200, self::job('Completed', 'Finished') + ['s3_url' => 'https://cdn.example.test/v.mp4']);

        $job = $client->waitForJob('j1', timeout: 60, pollInterval: 2);

        self::assertSame(JobStatus::Completed, $job->status);
        self::assertSame('https://cdn.example.test/v.mp4', $job->s3Url);
        self::assertSame([2.0, 2.0], $this->clock->sleeps);
        self::assertCount(3, $this->transport->requests);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function finalStatuses(): iterable
    {
        foreach (['Completed', 'Failed', 'Warning', 'Skipped', 'Cancelled', 'CancelledByAdmin'] as $status) {
            yield $status => [$status];
        }
    }

    #[DataProvider('finalStatuses')]
    public function testEveryDocumentedFinalStatusEndsTheWait(string $status): void
    {
        $client = $this->client();
        $this->transport->json(200, self::job('Processing'));
        $this->transport->json(200, self::job($status, $status));

        $job = $client->waitForJob('j1');

        self::assertSame($status, $job->rawStatus);
        self::assertTrue($job->isFinal());
        self::assertSame([3.0], $this->clock->sleeps);
    }

    public function testTimeoutRaisesWithTheLastJob(): void
    {
        $client = $this->client();
        for ($i = 0; $i < 10; ++$i) {
            $this->transport->json(200, self::job('Processing', 'Uploading'));
        }

        try {
            $client->waitForJob('j1', timeout: 10, pollInterval: 3);
            self::fail('An exception was expected.');
        } catch (WaitTimeoutException $e) {
            self::assertSame('Job j1 has no final status after 10 s (last status: Processing).', $e->getMessage());
            self::assertNotNull($e->getLastJob());
            self::assertSame('Uploading', $e->getLastJob()->step);
        }

        // 3 + 3 + 3 + 1: the last sleep stops at the deadline, then one last read.
        self::assertSame([3.0, 3.0, 3.0, 1.0], $this->clock->sleeps);
        self::assertCount(5, $this->transport->requests);
    }

    /**
     * @return iterable<string, array{\Closure(Client): mixed}>
     */
    public static function waitsOfTwoSeconds(): iterable
    {
        yield 'job' => [static fn (Client $client) => $client->waitForJob('j1', timeout: 2)];
        yield 'batch' => [static fn (Client $client) => $client->waitForBatch('b1', timeout: 2)];
    }

    #[DataProvider('waitsOfTwoSeconds')]
    public function testNothingIsRetriedAfterTheDeadline(\Closure $wait): void
    {
        $client = $this->client();
        $this->transport->json(503, ['error' => 'unavailable'], ['Retry-After' => '4']);

        try {
            $wait($client);
            self::fail('An exception was expected.');
        } catch (WaitTimeoutException $e) {
            self::assertInstanceOf(ServerException::class, $e->getPrevious());
            self::assertNull($e->getLastJob());
            self::assertNull($e->getLastBatch());
        }
        self::assertSame([2.0], $this->clock->sleeps);
        self::assertCount(1, $this->transport->requests);
    }

    public function testAnErrorBeforeTheDeadlineIsNotATimeout(): void
    {
        $client = $this->client(maxRetries: 1);
        $this->transport->json(200, self::job('Processing'));
        $this->transport->fail(new TransportException('reset'))->fail(new TransportException('reset'));

        $this->expectException(TransportException::class);
        $client->waitForJob('j1', timeout: 60);
    }

    public function testAnAttemptMayNotOutliveTheWait(): void
    {
        $client = $this->client();
        $this->transport->json(200, self::job('Processing'));
        $this->transport->json(200, self::job('Processing'));
        $this->transport->json(200, self::job('Completed'));

        $client->waitForJob('j1', timeout: 10, pollInterval: 6);

        self::assertSame([10.0, 4.0, 0.5], array_map(static fn ($request) => $request->maxDuration(), $this->transport->requests));
    }

    public function testErrorsWhilePollingPropagate(): void
    {
        $client = $this->client();
        $this->transport->raw(404, 'null');

        $this->expectException(NotFoundException::class);
        $client->waitForJob('j1');
    }

    public function testInvalidWaitArguments(): void
    {
        $client = $this->client();

        $this->expectException(InvalidArgumentException::class);
        $client->waitForJob('j1', timeout: 0);
    }

    public function testInvalidPollInterval(): void
    {
        $client = $this->client();

        $this->expectException(InvalidArgumentException::class);
        $client->waitForBatch('b1', pollInterval: -1);
    }

    public function testWaitForBatchUntilFinished(): void
    {
        $client = $this->client();
        $batch = ['id' => 'b1', 'show_url' => 'https://open.spotify.com/show/x', 'total_episodes' => 3, 'episode_jobs' => ['1', '2', '3']];
        $this->transport->json(200, $batch + ['status' => 'processing', 'completed_episodes' => 1, 'failed_episodes' => 0]);
        $this->transport->json(200, $batch + ['status' => 'finished', 'completed_episodes' => 2, 'failed_episodes' => 0, 'skipped_episodes' => 1]);

        $result = $client->waitForBatch('b1', timeout: 600, pollInterval: 10);

        self::assertSame(BatchStatus::Finished, $result->status);
        self::assertSame(1, $result->skippedEpisodes);
        self::assertSame(100.0, $result->progressPercent());
        self::assertSame([10.0], $this->clock->sleeps);
    }

    public function testBatchIsFinalWhenEveryEpisodeIsDone(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['id' => 'b1', 'status' => 'processing', 'total_episodes' => 2, 'completed_episodes' => 1, 'failed_episodes' => 1, 'skipped_episodes' => 0]);

        $result = $client->waitForBatch('b1');

        self::assertSame(BatchStatus::Processing, $result->status);
        self::assertTrue($result->isFinal());
        self::assertSame([], $this->clock->sleeps);
    }

    public function testWaitForBatchTimeout(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['id' => 'b1', 'status' => 'paused', 'total_episodes' => 5]);
        $this->transport->json(200, ['id' => 'b1', 'status' => 'paused', 'total_episodes' => 5]);

        try {
            $client->waitForBatch('b1', timeout: 5, pollInterval: 10);
            self::fail('An exception was expected.');
        } catch (WaitTimeoutException $e) {
            self::assertSame('Batch b1 is not finished after 5 s (0 of 5 episodes done).', $e->getMessage());
            self::assertSame(BatchStatus::Paused, $e->getLastBatch()?->status);
        }
        self::assertSame([5.0], $this->clock->sleeps);
    }
}
