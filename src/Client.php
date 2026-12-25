<?php

declare(strict_types=1);

namespace TornadoApi;

use TornadoApi\Clock\Clock;
use TornadoApi\Clock\SystemClock;
use TornadoApi\Exception\ApiException;
use TornadoApi\Exception\ExceptionInterface;
use TornadoApi\Exception\InvalidArgumentException;
use TornadoApi\Exception\InvalidRequestException;
use TornadoApi\Exception\RateLimitException;
use TornadoApi\Exception\ServerException;
use TornadoApi\Exception\TransportException;
use TornadoApi\Exception\UnexpectedResponseException;
use TornadoApi\Exception\WaitTimeoutException;
use TornadoApi\Http\CurlTransport;
use TornadoApi\Http\Request;
use TornadoApi\Http\Transport;
use TornadoApi\Internal\Secret;
use TornadoApi\Model\Batch;
use TornadoApi\Model\BatchRenameResult;
use TornadoApi\Model\BatchStartResult;
use TornadoApi\Model\BulkResult;
use TornadoApi\Model\CancelResult;
use TornadoApi\Model\CreateJobResult;
use TornadoApi\Model\DeleteFileResult;
use TornadoApi\Model\IsShortResult;
use TornadoApi\Model\Job;
use TornadoApi\Model\JobList;
use TornadoApi\Model\JobStatus;
use TornadoApi\Model\Metadata;
use TornadoApi\Model\RetryResult;
use TornadoApi\Model\SpotifyShowVideo;
use TornadoApi\Model\Usage;

/**
 * Tornado API client.
 *
 *     $tornado = new TornadoApi\Client(getenv('TORNADO_API_KEY'));
 *     $created = $tornado->createJob('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
 *     $job = $tornado->waitForJob($created->jobId);
 *
 * Retries: a request answered with 429 is retried after `Retry-After` (header
 * or `retry_after` body field) or an increasing delay. A 5xx answer or a
 * network error is retried the same way, except for the calls that create
 * jobs (`createJob`, `createBulkJobs`, `retryJob`): the API documents that a
 * 503 can follow a write whose acknowledgement was lost, so a blind retry
 * could create the job twice. Set `retryJobCreationOnServerError` to change that.
 * Once a success status has arrived, those calls are never sent again.
 */
final class Client
{
    public const VERSION = '0.1.1';
    public const USER_AGENT = 'tornado-sdk-php/' . self::VERSION;
    public const DEFAULT_BASE_URL = 'https://api.tornadoapi.io';

    /** Seconds left to a read started just before the end of a wait. */
    private const SHORTEST_LAST_READ = 0.5;

    private readonly Secret $apiKey;
    private readonly string $baseUrl;
    private readonly Transport $transport;
    private readonly Clock $clock;

    /**
     * @param string         $apiKey                        sent in the `x-api-key` header, never logged or displayed
     * @param string         $baseUrl                       API root URL
     * @param float          $timeout                       maximum duration of one HTTP request, in seconds (default transport only)
     * @param float          $connectTimeout                maximum duration of the connection phase, in seconds (default transport only)
     * @param int            $maxRetries                    retries after the first attempt, 0 to disable
     * @param float          $initialRetryDelay             first backoff delay in seconds, doubled at each retry (with jitter)
     * @param float          $maxRetryDelay                 longest wait between two attempts; a `Retry-After` above it is not waited for
     * @param bool           $retryJobCreationOnServerError also retry job-creating calls on 5xx and network errors
     * @param Transport|null $transport                     defaults to {@see CurlTransport}
     * @param Clock|null     $clock                         defaults to {@see SystemClock}
     */
    public function __construct(
        #[\SensitiveParameter] string $apiKey,
        string $baseUrl = self::DEFAULT_BASE_URL,
        float $timeout = 60.0,
        float $connectTimeout = 10.0,
        private readonly int $maxRetries = 3,
        private readonly float $initialRetryDelay = 0.5,
        private readonly float $maxRetryDelay = 30.0,
        private readonly bool $retryJobCreationOnServerError = false,
        ?Transport $transport = null,
        ?Clock $clock = null,
    ) {
        $apiKey = trim($apiKey);
        $keyIsUsable = $apiKey !== '' && preg_match('/[\x00-\x20\x7F]/', $apiKey) !== 1;
        $this->apiKey = new Secret($apiKey);
        // Drop the local copy before anything can throw: on PHP 8.1, which has no
        // #[\SensitiveParameter], stack traces show the current value of arguments.
        $apiKey = '';
        if (!$keyIsUsable) {
            throw new InvalidArgumentException('The API key must be a non-empty string without spaces or control characters.');
        }

        $baseUrl = rtrim(trim($baseUrl), '/');
        $scheme = strtolower((string) parse_url($baseUrl, \PHP_URL_SCHEME));
        if (filter_var($baseUrl, \FILTER_VALIDATE_URL) === false || !\in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('The base URL must be an absolute http(s) URL.');
        }
        if ($maxRetries < 0) {
            throw new InvalidArgumentException('maxRetries must be zero or more.');
        }
        if ($initialRetryDelay < 0 || $maxRetryDelay < 0) {
            throw new InvalidArgumentException('Retry delays must be zero or more seconds.');
        }

        $this->baseUrl = $baseUrl;
        $this->transport = $transport ?? new CurlTransport($timeout, $connectTimeout);
        $this->clock = $clock ?? new SystemClock();
    }

    // ------------------------------------------------------------------ Jobs

    /**
     * `POST /jobs`: creates a download job. A YouTube playlist (`list=PL…`,
     * `UU…`, `OL…`), a channel URL or a Spotify show creates a whole batch:
     * check {@see CreateJobResult::isBatch()}.
     *
     * Listing a large playlist, channel or show can take minutes: raise the
     * client's `timeout`. Beyond about 2 minutes a gateway can answer 5xx while
     * the batch is still created: look for it with {@see listJobs()} before
     * calling again.
     */
    public function createJob(string $url, ?JobOptions $options = null): CreateJobResult
    {
        $body = ['url' => $url] + ($options?->toArray() ?? []);

        return CreateJobResult::fromArray($this->request('POST', '/jobs', json: $body, createsJob: true));
    }

    /**
     * `GET /jobs/{id}`: current status of a job.
     */
    public function getJob(string $jobId): Job
    {
        return Job::fromArray($this->request('GET', '/jobs/' . self::segment($jobId)));
    }

    /**
     * Polls `GET /jobs/{id}` until the job reaches a final status (Completed,
     * Failed, Warning, Skipped, Cancelled, CancelledByAdmin) and returns it.
     * It does not throw on Failed or Warning: inspect the returned job.
     *
     * @param float $timeout      maximum wait in seconds; it also cuts a read in progress, except with a {@see Http\Psr18Transport}
     * @param float $pollInterval delay between two reads (the documentation suggests 2 to 5 seconds)
     *
     * @throws WaitTimeoutException when the job is still running after `$timeout`
     */
    public function waitForJob(string $jobId, float $timeout = 600.0, float $pollInterval = 3.0): Job
    {
        return $this->poll(
            '/jobs/' . self::segment($jobId),
            Job::fromArray(...),
            $timeout,
            $pollInterval,
            static fn (?Job $last, ?ExceptionInterface $cause): WaitTimeoutException => new WaitTimeoutException(
                sprintf('Job %s has no final status after %s s (last status: %s).', $jobId, self::seconds($timeout), ($last?->rawStatus ?? '') === '' ? 'unknown' : $last->rawStatus),
                lastJob: $last,
                previous: $cause,
            ),
        );
    }

    /**
     * `GET /jobs`: one page of jobs, newest first.
     *
     * @param int|null              $limit  1 to 100 (the API caps larger values at 100)
     * @param JobStatus|string|null $status filter; a string is sent as is (for example `completed`)
     */
    public function listJobs(?int $limit = null, ?int $offset = null, JobStatus|string|null $status = null): JobList
    {
        $query = [];
        if ($limit !== null) {
            $query['limit'] = $limit;
        }
        if ($offset !== null) {
            $query['offset'] = $offset;
        }
        if ($status !== null) {
            $query['status'] = $status instanceof JobStatus ? $status->filterValue() : $status;
        }

        return JobList::fromArray($this->request('GET', '/jobs', query: $query));
    }

    /**
     * `DELETE /jobs/{id}`: cancels a queued or in-flight job. An in-flight job
     * answers `cancelling`: poll it to read its final status.
     */
    public function cancelJob(string $jobId): CancelResult
    {
        $lostAttempt = null;
        try {
            return CancelResult::fromArray($this->request('DELETE', '/jobs/' . self::segment($jobId), idempotent: false, lostAttempt: $lostAttempt));
        } catch (InvalidRequestException $e) {
            // The lost attempt may have cancelled the job, which makes the next one fail.
            if ($lostAttempt === null || $e->getStatusCode() !== 400 || !$this->isCancelled($jobId)) {
                throw $e;
            }

            return CancelResult::fromArray(['message' => 'Job cancelled by an earlier attempt', 'job_id' => $jobId, 'status' => 'cancelled']);
        }
    }

    private function isCancelled(string $jobId): bool
    {
        try {
            return $this->getJob($jobId)->status === JobStatus::Cancelled;
        } catch (ExceptionInterface) {
            return false;
        }
    }

    /**
     * `POST /jobs/{id}/retry`: creates a new job from a Failed, Warning or
     * client-Cancelled job. Cookies of the original job are not reused.
     */
    public function retryJob(string $jobId): RetryResult
    {
        return RetryResult::fromArray($this->request('POST', '/jobs/' . self::segment($jobId) . '/retry', createsJob: true));
    }

    /**
     * `DELETE /jobs/{id}/file`: deletes the delivered file (or every excerpt of
     * a multi-clip job). For a job delivered with inline S3-compatible storage,
     * pass the same storage again.
     */
    public function deleteJobFile(string $jobId, ?Storage $storage = null): DeleteFileResult
    {
        $body = $storage === null ? null : ['storage' => $storage->toArray()];

        $lostAttempt = null;
        try {
            return DeleteFileResult::fromArray($this->request('DELETE', '/jobs/' . self::segment($jobId) . '/file', json: $body, idempotent: false, lostAttempt: $lostAttempt));
        } catch (InvalidRequestException $e) {
            // The lost attempt may have deleted the file: "no file to delete" would mislead.
            throw $e->getStatusCode() === 400 && $lostAttempt !== null ? $lostAttempt : $e;
        }
    }

    // ------------------------------------------------------------------ Bulk

    /**
     * `POST /jobs/bulk`: creates up to 100 jobs sharing the same options.
     *
     * @param list<string|BulkItem> $jobs URLs, or BulkItem for a per-job filename
     */
    public function createBulkJobs(array $jobs, ?BulkOptions $options = null): BulkResult
    {
        $items = [];
        foreach ($jobs as $job) {
            if (\is_string($job)) {
                $items[] = ['url' => $job];
            } elseif ($job instanceof BulkItem) {
                $items[] = $job->toArray();
            } else {
                throw new InvalidArgumentException('Each bulk job must be a URL string or a ' . BulkItem::class . ' instance.');
            }
        }
        $body = ['jobs' => $items] + ($options?->toArray() ?? []);

        return BulkResult::fromArray($this->request('POST', '/jobs/bulk', json: $body, createsJob: true));
    }

    // ------------------------------------------------------------------ Batches

    /**
     * `GET /batch/{id}`: progress of a playlist, channel or Spotify show batch.
     * The `batch_id` returned by bulk creation is not a batch resource.
     */
    public function getBatch(string $batchId): Batch
    {
        return Batch::fromArray($this->request('GET', '/batch/' . self::segment($batchId)));
    }

    /**
     * Polls `GET /batch/{id}` until the batch is `completed` or `finished`, or
     * until every episode is done.
     *
     * @throws WaitTimeoutException when the batch is still running after `$timeout`
     */
    public function waitForBatch(string $batchId, float $timeout = 3600.0, float $pollInterval = 10.0): Batch
    {
        return $this->poll(
            '/batch/' . self::segment($batchId),
            Batch::fromArray(...),
            $timeout,
            $pollInterval,
            static fn (?Batch $last, ?ExceptionInterface $cause): WaitTimeoutException => new WaitTimeoutException(
                sprintf('Batch %s is not finished after %s s (%s).', $batchId, self::seconds($timeout), $last === null ? 'no state read' : sprintf('%d of %d episodes done', $last->doneEpisodes(), $last->totalEpisodes)),
                lastBatch: $last,
                previous: $cause,
            ),
        );
    }

    /**
     * `PATCH /batch/{id}/jobs`: renames episodes of a paused batch.
     *
     * @param array<string, string> $filenames new filename (without extension) keyed by job ID
     */
    public function renameBatchJobs(string $batchId, array $filenames): BatchRenameResult
    {
        $renames = [];
        foreach ($filenames as $jobId => $filename) {
            $renames[] = ['job_id' => (string) $jobId, 'filename' => $filename];
        }

        return BatchRenameResult::fromArray($this->request('PATCH', '/batch/' . self::segment($batchId) . '/jobs', json: ['renames' => $renames]));
    }

    /**
     * `POST /batch/{id}/start`: starts a paused batch. Safe to call again.
     */
    public function startBatch(string $batchId): BatchStartResult
    {
        return BatchStartResult::fromArray($this->request('POST', '/batch/' . self::segment($batchId) . '/start'));
    }

    // ------------------------------------------------------------------ Metadata

    /**
     * `POST /metadata`: video information without downloading.
     */
    public function getMetadata(string $url): Metadata
    {
        return Metadata::fromArray($this->request('POST', '/metadata', json: ['url' => $url]));
    }

    /**
     * `POST /is-short`: classifies a YouTube URL as `short`, `video` or `live`.
     */
    public function isShort(string $url): IsShortResult
    {
        return IsShortResult::fromArray($this->request('POST', '/is-short', json: ['url' => $url]));
    }

    /**
     * `GET /spotify/show/{id}/hasVideo`: whether a Spotify show has any video episode.
     *
     * @param string $showId base62 ID from the show URL
     */
    public function spotifyShowHasVideo(string $showId): SpotifyShowVideo
    {
        return SpotifyShowVideo::fromArray($this->request('GET', '/spotify/show/' . self::segment($showId) . '/hasVideo'));
    }

    // ------------------------------------------------------------------ Account

    /**
     * `GET /usage`: usage counters and key limits.
     */
    public function getUsage(): Usage
    {
        return Usage::fromArray($this->request('GET', '/usage'));
    }

    // ------------------------------------------------------------------ Internals

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->baseUrl,
            'apiKey' => '[redacted]',
            'maxRetries' => $this->maxRetries,
            'transport' => $this->transport::class,
        ];
    }

    /**
     * @return array<never>
     */
    public function __serialize(): array
    {
        throw new \LogicException('The Tornado API client cannot be serialized.');
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('The Tornado API client cannot be unserialized.');
    }

    /**
     * Reads `$path` until its state is final. `$timeout` also limits the read in
     * progress and its retries.
     *
     * @template T of Job|Batch
     *
     * @param \Closure(array<string, mixed>): T                          $read
     * @param \Closure(T|null, ExceptionInterface|null): WaitTimeoutException $timedOut
     *
     * @return T
     */
    private function poll(string $path, \Closure $read, float $timeout, float $pollInterval, \Closure $timedOut): Job|Batch
    {
        if (!($timeout > 0) || !($pollInterval > 0)) {
            throw new InvalidArgumentException('The timeout and the poll interval must be greater than zero.');
        }
        $deadline = $this->clock->now() + $timeout;
        $last = null;
        while (true) {
            try {
                $last = $read($this->request('GET', $path, deadline: $deadline));
            } catch (TransportException|RateLimitException|ServerException $e) {
                // curl counts in milliseconds: it can end the last attempt just before the deadline.
                if ($deadline - $this->clock->now() > 0.001) {
                    throw $e;
                }
                throw $timedOut($last, $e);
            }
            if ($last->isFinal()) {
                return $last;
            }
            $remaining = $deadline - $this->clock->now();
            if ($remaining <= 0) {
                throw $timedOut($last, null);
            }
            $this->clock->sleep(min($pollInterval, $remaining));
        }
    }

    /**
     * Sends a request with retries and returns the decoded JSON object.
     *
     * @param array<string, string|int>               $query
     * @param array<string, mixed>|null               $json
     * @param bool                                    $createsJob  not sent again when the API may have received it, unless the client opted in
     * @param bool                                    $idempotent  see {@see Request::isIdempotent()}; always false when `$createsJob`
     * @param ServerException|TransportException|null $lostAttempt receives the first failure after which the API may have applied the request
     * @param float|null                              $deadline    {@see Clock::now()} after which nothing is retried; also limits each attempt
     *
     * @return array<string, mixed>
     */
    private function request(
        string $method,
        string $path,
        array $query = [],
        #[\SensitiveParameter] ?array $json = null,
        bool $createsJob = false,
        bool $idempotent = true,
        ServerException|TransportException|null &$lostAttempt = null,
        ?float $deadline = null,
    ): array {
        $url = $this->baseUrl . $path . ($query === [] ? '' : '?' . http_build_query($query, '', '&', \PHP_QUERY_RFC3986));
        $headers = ['Accept' => 'application/json', 'User-Agent' => self::USER_AGENT];
        $body = null;
        if ($json !== null) {
            try {
                $body = json_encode($json, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
            } catch (\JsonException $e) {
                $json = null;
                throw new InvalidArgumentException('The request cannot be encoded as JSON: ' . $e->getMessage());
            }
            $headers['Content-Type'] = 'application/json';
        }
        // The body can hold storage credentials or cookies: keep it out of the
        // stack traces of the exceptions thrown below on PHP 8.1, which has no
        // #[\SensitiveParameter].
        $json = null;
        $request = new Request($method, $url, $headers, $this->apiKey, $body, $idempotent && !$createsJob);
        $retryOnServerError = !$createsJob || $this->retryJobCreationOnServerError;

        for ($attempt = 0; ; ++$attempt) {
            if ($deadline !== null) {
                $request = $request->withMaxDuration(max(self::SHORTEST_LAST_READ, $deadline - $this->clock->now()));
            }
            try {
                $response = $this->transport->send($request);
            } catch (TransportException $e) {
                $status = $e->getResponseStatus() ?? 0;
                if ($createsJob && $status >= 200 && $status < 300) {
                    throw new TransportException(self::lostJobMessage($e), $e->isTimeout(), code: $e->getCode(), responseStatus: $status);
                }
                if (!$e->isConnectionFailure()) {
                    $lostAttempt ??= $e;
                }
                if ($attempt >= $this->maxRetries || !($retryOnServerError || $e->isConnectionFailure()) || !$this->sleepBefore($deadline, $this->backoff($attempt))) {
                    throw $e;
                }
                continue;
            }

            if ($response->status >= 200 && $response->status < 300) {
                try {
                    return self::decode($response->body, $method, $path);
                } catch (UnexpectedResponseException $e) {
                    throw $createsJob ? new UnexpectedResponseException(self::lostJobMessage($e)) : $e;
                }
            }

            $error = ApiException::fromResponse($response, $method, $path, $this->clock->unixTime());
            if ($error instanceof ServerException) {
                $lostAttempt ??= $error;
            }
            $retryable = $response->status === 429 || ($response->status >= 500 && $retryOnServerError);
            if (!$retryable || $attempt >= $this->maxRetries) {
                throw $error;
            }
            $delay = $error->getRetryAfter() ?? $this->backoff($attempt);
            if ($delay > $this->maxRetryDelay || !$this->sleepBefore($deadline, $delay)) {
                throw $error;
            }
        }
    }

    /**
     * Sleeps `$delay`, or only until `$deadline` and returns false when it comes first.
     */
    private function sleepBefore(?float $deadline, float $delay): bool
    {
        $remaining = $deadline === null ? \INF : $deadline - $this->clock->now();
        $this->clock->sleep(max(0.0, min($delay, $remaining)));

        return $delay < $remaining;
    }

    private static function lostJobMessage(TransportException|UnexpectedResponseException $e): string
    {
        return 'The API created the job, but its ID was lost with the response: look for it with listJobs() instead of sending the request again. ' . $e->getMessage();
    }

    /**
     * Exponential backoff with jitter: a random delay between half and all of
     * initialRetryDelay * 2^attempt, capped at maxRetryDelay.
     */
    private function backoff(int $attempt): float
    {
        $ceiling = min($this->maxRetryDelay, $this->initialRetryDelay * (2 ** min($attempt, 30)));

        return $ceiling / 2 + $ceiling / 2 * (mt_rand() / mt_getrandmax());
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $body, string $method, string $path): array
    {
        try {
            $data = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new UnexpectedResponseException(sprintf('%s %s returned a body that is not valid JSON: %s', $method, $path, $e->getMessage()));
        }
        if (!\is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new UnexpectedResponseException(sprintf('%s %s returned JSON that is not an object.', $method, $path));
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    private static function segment(string $id): string
    {
        if ($id === '') {
            throw new InvalidArgumentException('The identifier must not be empty.');
        }
        if ($id === '.' || $id === '..') {
            // Encoding leaves dots as they are: the URL would lead to another route.
            throw new InvalidArgumentException('The identifier is not valid.');
        }

        return rawurlencode($id);
    }

    private static function seconds(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
