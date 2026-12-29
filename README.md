# Tornado API PHP SDK

Every method, option and default: [REFERENCE.md](https://github.com/Velys-Software/tornado-php-sdk/blob/main/REFERENCE.md).

Official PHP client for [Tornado API](https://tornadoapi.io): send a YouTube or Spotify URL, and the video or audio file is delivered to your own storage (S3-compatible, Azure Blob, Google Cloud Storage, Alibaba OSS).

- Product page: https://tornadoapi.io/youtube-downloader-api
- API documentation: https://docs.tornadoapi.io

## Requirements

- PHP 8.1 or later, with `ext-json`
- `ext-curl` for the default HTTP transport, or any PSR-18 HTTP client (see [Using your own HTTP client](#using-your-own-http-client-psr-18))

No other runtime dependency.

## Installation

Install from GitHub by declaring the repository as a VCS source, then requiring the package:

```bash
composer config repositories.tornado-php vcs https://github.com/Velys-Software/tornado-php-sdk
composer require tornadoapi/tornado-php:^0.1
```

Or in your `composer.json`:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/Velys-Software/tornado-php-sdk" }
    ],
    "require": {
        "tornadoapi/tornado-php": "^0.1"
    }
}
```

Registry package coming soon.

## Quick start

```php
<?php
require 'vendor/autoload.php';

use TornadoApi\Client;
use TornadoApi\JobOptions;

$tornado = new Client((string) getenv('TORNADO_API_KEY'));
$created = $tornado->createJob('https://www.youtube.com/watch?v=VIDEO_ID', new JobOptions(format: 'mp4', maxResolution: '1080'));
$job = $tornado->waitForJob($created->jobId);
echo $job->rawStatus, ' ', $job->s3Url, PHP_EOL;
```

The API key is sent in the `x-api-key` header. Every request also carries the `User-Agent: tornado-sdk-php/0.1.1` header.

## Waiting for a job

`waitForJob()` polls `GET /jobs/{id}` until the job reaches a final status (`Completed`, `Failed`, `Warning`, `Skipped`, `Cancelled`, `CancelledByAdmin`) and returns it. It does not throw on `Failed` or `Warning`: inspect the job. If the job is still running when the maximum wait is reached, it throws `WaitTimeoutException`; the job keeps running on the API side.

```php
use TornadoApi\Exception\WaitTimeoutException;
use TornadoApi\Model\JobStatus;

try {
    $job = $tornado->waitForJob($jobId, timeout: 900, pollInterval: 3);
} catch (WaitTimeoutException $e) {
    $last = $e->getLastJob(); // last state read, for example Processing / Uploading; null if none could be read
    // keep the job ID and check it again later
    return;
}

switch ($job->status) {
    case JobStatus::Completed:
        // Signed URL: use it unchanged, including its query string. It expires.
        $url = $job->s3Url;
        break;
    case JobStatus::Warning:
        // Content verdict: branch on failureKind (geo_blocked, private, age_restricted, live_upcoming...)
        $kind = $job->failureKind;
        $startsAt = $job->failure?->scheduledStartUnix; // live_upcoming only
        break;
    case JobStatus::Failed:
        // destination_* kinds need a fix on your storage first; otherwise retryJob() creates a new job
        $retry = $tornado->retryJob($job->id);
        break;
    default:
        // Skipped, Cancelled, CancelledByAdmin, or a status this SDK version does not know ($job->status === null)
        break;
}
```

`timeout` (default 600 s) and `pollInterval` (default 3 s) are in seconds. The maximum wait also cuts a read in progress and its retries, within half a second; `getPrevious()` then gives the error of the last read. For long videos, prefer a webhook to a long wait.

## Webhooks

Webhooks are POST requests with a JSON body. Read the raw body once, check the request, then decode it. Deliveries can repeat: deduplicate before acting.

**Organization endpoints** created in the dashboard, in *Simple key* mode, carry the key shown at creation in the `X-Tornado-Webhook-Key` header:

```php
use TornadoApi\Webhook;

$rawBody = (string) file_get_contents('php://input');
$receivedKey = $_SERVER['HTTP_X_TORNADO_WEBHOOK_KEY'] ?? null;

if (!Webhook::verifyKey($receivedKey, (string) getenv('TORNADO_WEBHOOK_KEY'))) {
    http_response_code(401);
    exit;
}

$event = Webhook::decodePayload($rawBody);
// {"event": "job.completed", "delivery_id": "...", "at": "...", "data": {"job_id": "..."}}
if ($event['event'] === Webhook::ORG_JOB_COMPLETED) {
    $job = $tornado->getJob($event['data']['job_id']);
}
http_response_code(200);
```

**Per-job webhooks** (`webhookUrl` option) send events typed by their `type` field: `job_processing`, `job_completed`, `job_failed`, `job_warning`, `job_skipped`, `batch_completed`, `progress` (constants on `Webhook`). When signing is enabled for your key, requests carry `X-Tornado-Signature: t=<unix-seconds>,v1=<hex-hmac>`. The SDK parses that header and checks the timestamp window:

```php
use TornadoApi\Webhook;

$signature = Webhook::parseSignatureHeader($_SERVER['HTTP_X_TORNADO_SIGNATURE'] ?? '');
if (!Webhook::isTimestampWithinTolerance($signature->timestamp, toleranceSeconds: 300)) {
    http_response_code(400);
    exit;
}
// $signature->v1: compare with the HMAC of the raw body, computed as described
// in the signing contract of your account (not part of the public docs).
```

The public documentation does not specify the HMAC algorithm or the exact signed string, so this version of the SDK does not compute the HMAC itself.

A `job_completed` event can carry the same content notice as `$job->contentNotice`: read it with `Webhook::contentNotice($event)`.

## Other calls

```php
use TornadoApi\BulkItem;
use TornadoApi\BulkOptions;
use TornadoApi\Clip;
use TornadoApi\JobOptions;
use TornadoApi\Model\JobStatus;
use TornadoApi\Storage;

// Up to 100 jobs sharing the same options. The returned batchId is a grouping
// reference only: follow each job with getJob().
$videos = ['https://www.youtube.com/watch?v=aaa', new BulkItem('https://www.youtube.com/watch?v=bbb', filename: 'second')];
$options = new BulkOptions(folder: 'imports', format: 'mp4', maxResolution: '720');
$bulk = $tornado->createBulkJobs($videos, $options);
if ($bulk->rejectedJobs !== []) {
    // Positions in $videos that could not be queued: send only those again.
    $rejected = array_map(static fn (int $position) => $videos[$position], $bulk->rejectedJobs);
    $second = $tornado->createBulkJobs($rejected, $options); // can reject some again: check its rejectedJobs too
}

// Playlists, channels and Spotify shows create a batch. Listing a large one can
// take minutes: see "Large playlists, channels and shows".
$created = $tornado->createJob('https://open.spotify.com/show/7iQXmUT7XGuZSzAMjoNWlX', new JobOptions(paused: true));
if ($created->isBatch()) {
    $tornado->renameBatchJobs($created->batchId, [$created->jobIds[0] => '01 - Introduction']);
    $tornado->startBatch($created->batchId);
    $batch = $tornado->waitForBatch($created->batchId, timeout: 3600);
    echo $batch->completedEpisodes, '/', $batch->totalEpisodes, PHP_EOL;
}

// Several excerpts from one download, delivered to inline storage.
$tornado->createJob('https://www.youtube.com/watch?v=VIDEO_ID', new JobOptions(
    clips: [new Clip('00:00:10', '00:00:40'), new Clip('120', '150')],
    storage: Storage::s3('https://s3.us-east-1.amazonaws.com', 'my-bucket', 'us-east-1', $accessKey, $secretKey),
));

$page = $tornado->listJobs(limit: 50, offset: 0, status: JobStatus::Failed);
$tornado->cancelJob($jobId);         // "cancelled" (was queued) or "cancelling" (in flight)
$tornado->deleteJobFile($jobId);     // pass the same Storage for inline S3-compatible storage
$meta = $tornado->getMetadata('https://www.youtube.com/watch?v=VIDEO_ID');
$short = $tornado->isShort('https://www.youtube.com/shorts/SHORT_ID');
$show = $tornado->spotifyShowHasVideo('11VjrLJfoiNvgjjqov4RWh');
$usage = $tornado->getUsage();
```

Every option of `POST /jobs` is available on `JobOptions` (named arguments, camelCase). Options left to `null` are not sent and the API applies its default. Values are passed through unchanged: the API validates them.

Two notices tell that a file differs from what you asked for, without being an error: `reencodingNotice` (on creation results and on jobs: a requested conversion is not applied) and `contentNotice` (on jobs: the file does not start at the beginning of a live replay; see `estimatedStartSeconds`). Fields the SDK does not model are available in the `raw` array of every result object.

Not covered in 0.1.1: the account storage configuration endpoints (`/user/*`).

## Errors

Every exception implements `TornadoApi\Exception\ExceptionInterface`.

| Exception | When |
|---|---|
| `InvalidRequestException` | HTTP 400, 413, 415, 422 |
| `AuthenticationException` | HTTP 401 |
| `PermissionDeniedException` | HTTP 403 (quota, budget or key paused, suspended subscription, IP not allowed...) |
| `NotFoundException` | HTTP 404 |
| `ConflictException` | HTTP 409 |
| `RateLimitException` | HTTP 429 |
| `ServerException` | HTTP 5xx |
| `ApiException` | parent of the classes above, and any other HTTP error status |
| `TransportException` | no complete HTTP response: DNS, connection, TLS, timeout, cut response (`isTimeout()`, `isConnectionFailure()`, `getResponseStatus()`) |
| `UnexpectedResponseException` | a success status with a body that is not a JSON object |
| `WaitTimeoutException` | `waitForJob()` / `waitForBatch()` reached their maximum wait |
| `InvalidArgumentException` | invalid SDK argument, nothing was sent |
| `WebhookException` | malformed webhook header or body |

`ApiException` exposes `getStatusCode()`, `getErrorCode()` (the `error` field: a stable code such as `rate_limit_exceeded` or `budget_paused`, or a sentence), `getApiMessage()` (the `message` field), `getBody()` (decoded JSON), `getRawBody()` and `getRetryAfter()`.

```php
use TornadoApi\Exception\PermissionDeniedException;

try {
    $tornado->createJob($url);
} catch (PermissionDeniedException $e) {
    if ($e->getErrorCode() === 'budget_paused') {
        // raise the cap in the dashboard
    }
}
```

## Retries and timeouts

```php
use TornadoApi\Client;

$tornado = new Client(
    $apiKey,
    timeout: 60,             // seconds per HTTP request (default transport)
    connectTimeout: 10,      // seconds for the connection phase (default transport)
    maxRetries: 3,           // retries after the first attempt; 0 disables them
    initialRetryDelay: 0.5,  // doubled at each retry, with jitter
    maxRetryDelay: 30,       // longest wait; a longer Retry-After is not waited for
);
```

- HTTP 429 is retried after the `Retry-After` header, or the `retry_after` body field, or an increasing delay.
- HTTP 5xx and network errors are retried the same way, except for the calls that create jobs (`createJob`, `createBulkJobs`, `retryJob`): the API documents that a 503 can follow a write whose acknowledgement was lost, so a blind retry could create the job twice. With the default transport, those calls are still retried when the connection could not be opened at all; PSR-18 does not tell whether a request was sent, so with [your own HTTP client](#using-your-own-http-client-psr-18) they fail at the first network error. Pass `retryJobCreationOnServerError: true` to retry them on 5xx and network errors too, at the risk of duplicates.
- Once a success status has arrived for a job-creating call, it is never sent again, whatever the options. If the rest of the response is lost, the exception says that the job was created but that its ID was lost: look for it with `listJobs()`. With `Psr18Transport`, this works only if your client reports the status of the cut answer, as Guzzle and Symfony do. With another client, such as Buzz, the creation is sent again when the option is on.
- `cancelJob()` is retried. When an earlier attempt may have reached the API and the next one is refused with 400, the SDK reads the job and reports a success if it is `Cancelled`. In the same case, `deleteJobFile()` throws the first failure instead of a misleading "no file to delete".

### Large playlists, channels and shows

`createJob()` answers once every item is listed, which can take minutes for a large playlist, channel or Spotify show. Give it more time with a dedicated client:

```php
use TornadoApi\Client;

$patient = new Client($apiKey, timeout: 120); // with a PSR-18 client, raise the timeout of that client
```

Beyond about 2 minutes, a gateway can answer 5xx while the batch is still created. After a timeout or a 5xx, look for the batch before sending the request again: `listJobs()` returns the newest jobs first, and the jobs of a batch share the same `batchId`.

## Using your own HTTP client (PSR-18)

Wrap any PSR-18 client in `Psr18Transport`. Timeouts, proxies and TLS settings then come from that client: `waitForJob()` and `waitForBatch()` cannot cut its request in progress, and can end one request later than their maximum wait. Configure it not to follow redirects, and not to retry POST or DELETE requests on its own.

Guzzle and Symfony HttpClient use curl and keep connections open. When a reused connection drops, curl silently sends the request again, whatever its method, and the SDK cannot see it: `createJob()`, `createBulkJobs()` or `retryJob()` would then **create the job twice**. Set `CURLOPT_FRESH_CONNECT` as below to prevent it for all three; each call then opens its own connection. The default transport already does this where it is needed.

With Guzzle, under `curl`:

```php
use GuzzleHttp\Client as GuzzleClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use TornadoApi\Client;
use TornadoApi\Http\Psr18Transport;

$psr18Client = new GuzzleClient([
    'timeout' => 60,
    'curl' => [CURLOPT_FRESH_CONNECT => true],
]);
$factory = new Psr17Factory(); // any PSR-17 factory
$tornado = new Client($apiKey, transport: new Psr18Transport($psr18Client, $factory, $factory));
```

With Symfony HttpClient, under `extra.curl`:

```php
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use TornadoApi\Client;
use TornadoApi\Http\Psr18Transport;

$factory = new Psr17Factory();
$psr18Client = new Psr18Client(HttpClient::create([
    'timeout' => 60,
    'max_redirects' => 0,
    'extra' => ['curl' => [CURLOPT_FRESH_CONNECT => true]],
]), $factory, $factory);
$tornado = new Client($apiKey, transport: new Psr18Transport($psr18Client, $factory, $factory));
```

## API key handling

The API key never appears in `var_dump()`, `print_r()`, `var_export()` or `json_encode()` output, in exception messages or in stack traces. The client, request and storage objects refuse to be serialized. Inline storage credentials and cookies are protected the same way. The SDK writes no logs.

## Development

```bash
composer install
vendor/bin/phpunit
```

The tests run against a simulated API (a mock transport and PHP's built-in web server). They make no call to the real API.

## Content and rights

Only submit content you own, have licensed, or are otherwise authorized to use. A public URL does not grant the right to copy or reuse its content. Use of the API is subject to the [Terms of Service](https://tornadoapi.io/terms) and the [Acceptable Use Policy](https://tornadoapi.io/acceptable-use). Rights holders can report content at [tornadoapi.io/notice-and-takedown](https://tornadoapi.io/notice-and-takedown).

## License

MIT. See [LICENSE](LICENSE).
