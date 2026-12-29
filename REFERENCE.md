# Tornado PHP SDK reference

Describes version 0.1.1 of the SDK.

This page lists the main types and methods of the SDK. For a guided introduction, read the [README](README.md). For the meaning of every API field, read the [API documentation](https://docs.tornadoapi.io).

## Contents

- [Installation](#installation)
- [Client and options](#client-and-options)
- [Methods](#methods)
- [Job options](#job-options)
- [Job fields](#job-fields)
- [Waiting for completion](#waiting-for-completion)
- [Bulk requests and batches](#bulk-requests-and-batches)
- [Errors](#errors)
- [Retries and timeouts](#retries-and-timeouts)
- [Webhooks](#webhooks)
- [Examples](#examples)
- [Development and tests](#development-and-tests)
- [Publishing](#publishing)

## Installation

```bash
composer config repositories.tornado-php vcs https://github.com/Velys-Software/tornado-php-sdk
composer require tornadoapi/tornado-php:^0.1
```

- Namespace `TornadoApi`, version 0.1.1.
- PHP 8.1 or later with `ext-json`. The default transport needs `ext-curl`; a PSR-18 client can replace it.

## Client and options

```php
use TornadoApi\Client;

$tornado = new Client(getenv('TORNADO_API_KEY') ?: '');
```

| Constructor parameter | Default | Meaning |
|---|---|---|
| `apiKey` | required | API key, sent in the `x-api-key` header |
| `baseUrl` | `Client::DEFAULT_BASE_URL` (`https://api.tornadoapi.io`) | API base URL |
| `timeout` | `60.0` | Timeout of one HTTP attempt, in seconds |
| `connectTimeout` | `10.0` | Timeout of the connection, in seconds |
| `maxRetries` | `3` | Extra attempts after the first one |
| `initialRetryDelay` | `0.5` | First wait, in seconds |
| `maxRetryDelay` | `30.0` | Longest wait, in seconds |
| `retryJobCreationOnServerError` | `false` | Also retry creation calls after an ambiguous failure |
| `transport` | `null` (cURL) | A `TornadoApi\Http\Transport` |
| `clock` | `null` (system) | A `TornadoApi\Clock\Clock`, useful in tests |

The SDK reads no environment variable by itself. To use your own HTTP client, pass `new Psr18Transport($client, $requestFactory, $streamFactory)`. In that case, set its timeouts on that client, and configure it not to follow redirects and not to retry on its own. A client based on curl, such as Guzzle, also needs `CURLOPT_FRESH_CONNECT`: see [Retries and timeouts](#retries-and-timeouts).

## Methods

| Method | Route | Returns |
|---|---|---|
| `createJob(string $url, ?JobOptions $options)` | `POST /jobs` | `CreateJobResult` |
| `getJob(string $jobId)` | `GET /jobs/{id}` | `Job` |
| `waitForJob($jobId, timeout, pollInterval)` | polls `GET /jobs/{id}` | `Job` |
| `listJobs(limit, offset, status)` | `GET /jobs` | `JobList` |
| `cancelJob($jobId)` | `DELETE /jobs/{id}` | `CancelResult` |
| `retryJob($jobId)` | `POST /jobs/{id}/retry` | `RetryResult` |
| `deleteJobFile($jobId, ?Storage $storage)` | `DELETE /jobs/{id}/file` | `DeleteFileResult` |
| `createBulkJobs(array $jobs, ?BulkOptions $options)` | `POST /jobs/bulk` | `BulkResult` |
| `getBatch($batchId)` | `GET /batch/{id}` | `Batch` |
| `waitForBatch($batchId, timeout, pollInterval)` | polls `GET /batch/{id}` | `Batch` |
| `renameBatchJobs($batchId, array $filenames)` | `PATCH /batch/{id}/jobs` | `BatchRenameResult` |
| `startBatch($batchId)` | `POST /batch/{id}/start` | `BatchStartResult` |
| `getMetadata(string $url)` | `POST /metadata` | `Metadata` |
| `isShort(string $url)` | `POST /is-short` | `IsShortResult` |
| `spotifyShowHasVideo(string $showId)` | `GET /spotify/show/{id}/hasVideo` | `SpotifyShowVideo` |
| `getUsage()` | `GET /usage` | `Usage` |

Every parameter of `listJobs` is optional; the status is a `JobStatus` case or a string. Results are read-only objects in `TornadoApi\Model`, with the original data in `raw`.

`CreateJobResult::isBatch()` tells whether the URL created a batch. `jobIds` lists every job in both cases.

The SDK does not manage account settings (saved destinations, notifications); use the dashboard.

## Job options

Use named arguments: `new JobOptions(format: 'mp4', folder: 'my-folder')`, and `BulkOptions` for a bulk request.

| Option | API field | Bulk | Meaning |
|---|---|---|---|
| `format` | `format` | yes | Output container: `mp4`, `mkv`, `webm`, `mov`, `m4a`, `mp3`, `ogg`, `opus` |
| `videoCodec` | `video_codec` | yes | `copy`, `h264`, `h265`, `hevc`, `vp9`, `vp8` |
| `audioCodec` | `audio_codec` | yes | `copy`, `aac`, `opus`, `mp3`, `vorbis` |
| `audioBitrate` | `audio_bitrate` | yes | Audio bitrate, for example `192k` |
| `videoQuality` | `video_quality` | yes | CRF value, 0 to 51 (lower is better); used only when the video codec is not `copy` |
| `qualityPreset` | `quality_preset` | yes | `highest`, `high`, `medium`, `low`, `lowest` |
| `maxResolution` | `max_resolution` | yes | `best`, `2160`, `1440`, `1080`, `720`, `480`, `360`, `240`, `144`, `lowest` |
| `filename` | `filename` | per item | Output file name; for bulk, set it on each item |
| `folder` | `folder` | yes | Folder prefix of the delivered file |
| `audioOnly` | `audio_only` | yes | Deliver audio only; set the format explicitly |
| `downloadSubtitles` | `download_subtitles` | yes | Also deliver subtitles |
| `downloadThumbnail` | `download_thumbnail` | yes | Also deliver the thumbnail. Do not rely on it for YouTube: the job can complete without one |
| `clipStart` | `clip_start` | yes | Start of a single clip, for example `00:01:30` |
| `clipEnd` | `clip_end` | yes | End of a single clip |
| `clips` | `clips` | no | Several clips (1 to 100) from one source; cannot be combined with the single clip fields |
| `liveRecording` | `live_recording` | yes | Record a live stream |
| `liveFromStart` | `live_from_start` | yes | Record the live stream from its beginning |
| `maxDuration` | `max_duration` | yes | Maximum recording time of a live stream, in seconds. On-demand videos are delivered, and billed, in full |
| `waitForVideo` | `wait_for_video` | yes | Wait for a scheduled stream |
| `webhookUrl` | `webhook_url` | yes | URL that receives the job notifications |
| `enableProgressWebhook` | `enable_progress_webhook` | no | Also send `progress` notifications |
| `storage` | `storage` | no | Destination credentials for this job only |
| `storageProvider` | `storage_provider` | no | Use a destination saved on your account; exclusive with inline storage |
| `paused` | `paused` | no | Create a Spotify show batch without starting it |
| `cookies` | `cookies` | no | Cookies used for this job, treated as a secret |

`clips` is an array of `new Clip($clipStart, $clipEnd)`. `storage` is built with a factory:

- `Storage::s3($endpoint, $bucket, $region, $accessKey, $secretKey)`
- `Storage::blob($accountName, $container, accountKey: ..., sasToken: ...)`
- `Storage::gcs($projectId, $bucket, $serviceAccountJson)`
- `Storage::oss($endpoint, $bucket, $accessKeyId, $accessKeySecret)`

Each also accepts `folderPrefix` and `baseFolder`.

## Job fields

The main properties of `Job` are:

| Field | Meaning |
|---|---|
| `id` | Job ID |
| `status` | Current status, see [Waiting for completion](#waiting-for-completion) |
| `step` | Processing step while the job runs |
| `s3Url` | Delivery URL of the main file; use it unchanged, query string included. Filled by `getJob` and `waitForJob`, empty in `listJobs` |
| `s3Key` | Storage key of the main file. Filled by `listJobs` only, empty after `getJob` and `waitForJob` |
| `subtitleUrl` | Delivery URL of the subtitles |
| `thumbnailUrl` | Delivery URL of the thumbnail |
| `clipFiles` | One entry per clip, in request order |
| `contentNotice` | Set on a full-video job whose file starts later than the video, because the first part of a live replay could not be retrieved |
| `reencodingNotice` | Set when the file was delivered without the conversion asked for |
| `fileSize` | Size of the delivered file, in bytes |
| `error` | Human-readable reason; the text can change |
| `errorType` | `error` or `warning` |
| `failureKind` | Stable reason code, for example `private` or `geo_blocked` |
| `failure` | Details of the typed failure |
| `title` | Title of the source |
| `batchId` | Parent batch, if any |
| `requestedQuality` | Quality requested |
| `actualQuality` | Quality delivered |
| `createdAt` | Creation time (Unix milliseconds) |
| `finishedAt` | End time (Unix milliseconds) |
| `webhookStatus` | State of the notification delivery |

`status` is a `JobStatus` case, or `null` for a value unknown to this version; `rawStatus` always holds the text. `metrics` holds the timing measurements. `raw` holds the whole response, including the options sent at creation. `isFinal()` and `isCompleted()` test the status.

## Waiting for completion

`waitForJob` and `waitForBatch` poll until a final status, then return the object, whatever that status is. A failed job is not an exception: check `status`.

| Status | Final | Meaning |
|---|---|---|
| `Pending` | no | Queued |
| `Processing` | no | In progress |
| `Completed` | yes | The file was delivered |
| `Failed` | yes | Technical failure, destination refusal or account refusal |
| `Warning` | yes | The content cannot be delivered (private, geo-blocked, and so on) |
| `Skipped` | yes | The job was skipped |
| `Cancelled` | yes | Cancelled through the API |
| `CancelledByAdmin` | yes | Cancelled by Tornado |

| Method | `timeout` | `pollInterval` |
|---|---|---|
| `waitForJob` | 600 seconds | 3 seconds |
| `waitForBatch` | 3600 seconds | 10 seconds |

When the time is over, a `WaitTimeoutException` is thrown; `getLastJob()` and `getLastBatch()` return the last state read, or `null` if no read succeeded. The limit also cuts a read in progress and its retries, within half a second; `getPrevious()` then gives the error of that read. With `Psr18Transport`, a request in progress is not cut, so the wait can end one request later.

## Bulk requests and batches

A bulk request and a batch are different things:

- A **bulk request** submits 1 to 100 URLs that share the same options. Its `batch_id` groups the jobs, but it cannot be read with `GET /batch/{id}`: follow each returned job ID. The API can accept only part of the list: compare the returned total with the number of URLs you sent. `rejectedJobs` then gives the positions, from 0, of the items to submit again. It is empty when every item was accepted.
- A **batch** is created by the API when the URL of a job is a playlist, a channel or a Spotify show. It has its own status and counters. A video link that also names a playlist (`watch?v=…&list=PL…`) counts as a playlist: every video is downloaded, and each one is billed.

| Batch status | Meaning |
|---|---|
| `paused` | Created with the paused option, not started |
| `processing` | Children are running |
| `completed` | Every child succeeded |
| `finished` | Every child is done, some failed or were skipped |

Each item given to `createBulkJobs` is a URL string or `new BulkItem($url, $filename)`.

`Batch::isFinal()` is the test used by `waitForBatch`. `doneEpisodes()` and `progressPercent()` give the progress. `renameBatchJobs` takes an array that maps each job ID to its new file name, and works on a paused batch only.

## Errors

Exceptions are in `TornadoApi\Exception`. All implement `ExceptionInterface`.

| Exception | Raised for |
|---|---|
| `ApiException` | HTTP error, base of the seven classes below, down to `ServerException` |
| `InvalidRequestException` | 400, 413, 415, 422 |
| `AuthenticationException` | 401 |
| `PermissionDeniedException` | 403 |
| `NotFoundException` | 404 |
| `ConflictException` | 409 |
| `RateLimitException` | 429 |
| `ServerException` | 5xx |
| `TransportException` | No complete HTTP response; see `isTimeout()`, `isConnectionFailure()` and `getResponseStatus()`, the status received before the answer was cut |
| `UnexpectedResponseException` | The response could not be read |
| `WaitTimeoutException` | A wait reached its limit |
| `InvalidArgumentException`, `LogicException` | Incorrect use of the SDK |
| `WebhookException` | Invalid webhook header or body |

`ApiException` has `getStatusCode()`, `getErrorCode()`, `getApiMessage()`, `getRetryAfter()`, `getMethod()`, `getPath()`, `getBody()` and `getRawBody()`.

Branch on the status and on the failure kind, not on the text of the error.

## Retries and timeouts

| Situation | Reads and repeatable calls | `createJob`, `createBulkJobs`, `retryJob` |
|---|---|---|
| 429 | retried | retried |
| 5xx | retried | not retried, unless the option is on |
| Network error or timeout | retried | not retried, unless the option is on |
| Connection not opened | retried | retried |

The option is `retryJobCreationOnServerError`. Turning it on can create a job twice.

With `Psr18Transport`, a connection that could not be opened counts as a network error for creation calls, because PSR-18 does not tell it apart: it is not retried, unless the option is on. curl can also send a request again by itself when a reused connection drops, which **can create a job twice**. The default transport prevents it. With your own client based on curl, set `CURLOPT_FRESH_CONNECT` to `true`; the [README](README.md) shows how for Guzzle and Symfony.

Once a success status has arrived for a creation, nothing is sent again, even with the option on and even if the rest of the answer is cut. The exception says that the ID was lost: find the job with `listJobs`. With `Psr18Transport`, this works only if your client reports the status of the cut answer, as Guzzle and Symfony do. With another client, such as Buzz, the creation is sent again when the option is on.

When the answer to `cancelJob` or `deleteJobFile` is lost, the next attempt can get a 400 because the first one worked. `cancelJob` then reads the job once and succeeds if it is `Cancelled`. `deleteJobFile` throws the first failure, not the misleading 400.

The wait doubles at each attempt, with random jitter between 50% and 100%. When the API gives a delay (`Retry-After` in seconds or as a date, or `retry_after` in the body), the client uses it. A delay above `maxRetryDelay` is not waited: the exception is thrown at once.

The cURL transport does not follow redirects.

**Before you submit again after an error:** an error without a response does not prove that nothing was created. The API can keep creating jobs, for example for a long channel, after the client gave up. Look at `listJobs` first, because a second submission is downloaded and billed too. The jobs of a batch carry its batch ID.

**Large playlists, channels and shows** can take minutes to list, and the API answers only once the list is complete. Use a client created with `timeout: 120` for that call. Beyond about 2 minutes, a gateway can answer 5xx while the batch is still being created.

The end of a wait does not stop the job: it continues on the server. [Cancelling a job](https://docs.tornadoapi.io/api-reference/jobs/cancel) while it downloads is billed for the data already downloaded.

## Webhooks

Tornado has two families of notifications. Endpoints created for an organization in the dashboard use one of two modes, chosen there: a shared key in the `X-Tornado-Webhook-Key` header, or an HMAC signature in `X-Tornado-Signature`. In signature mode the shared key is not sent, so check the mode of your endpoint first. Notifications sent to the `webhook_url` of a job can carry an `X-Tornado-Signature` header of the form `t=<unix-seconds>,v1=<hex-hmac>` when signing is enabled for your key.

| Family | Event | Sent when |
|---|---|---|
| Job (`type`) | `job_processing` | The job started |
| Job | `job_completed` | The file was delivered |
| Job | `job_failed` | The job ended as `Failed` |
| Job | `job_warning` | The job ended as `Warning` |
| Job | `job_skipped` | The job ended as `Skipped` |
| Job | `progress` | The stage changed, only with the progress option |
| Job | `batch_completed` | Every child of a batch is done |
| Organization (`event`) | `job.completed` | A job completed |
| Organization | `job.failed` | A job failed or ended with a warning |

| Static method of `Webhook` | Role |
|---|---|
| `verifyKey(?string $receivedKey, string $expectedKey)` | Compares the shared key in constant time; returns a boolean |
| `parseSignatureHeader(string $header)` | Returns a `WebhookSignature` with `timestamp` and `v1` |
| `isTimestampWithinTolerance(int $timestamp, int $toleranceSeconds, ?int $now = null)` | Checks the age of the timestamp |
| `decodePayload(string $rawBody)` | Returns the event as an array |
| `contentNotice(array $payload)` | Returns the `ContentNotice` of a decoded `job_completed` event, or `null` |

Constants: `Webhook::KEY_HEADER`, `Webhook::SIGNATURE_HEADER`, one per job event (`Webhook::JOB_COMPLETED`, `Webhook::BATCH_COMPLETED`, and so on), `Webhook::ORG_JOB_COMPLETED` and `Webhook::ORG_JOB_FAILED`.

The SDK parses the signature header but does not compute the HMAC. Compute it on the raw body as described by the signing contract of your key.

Deliveries can be repeated. Deduplicate job events by event type and job ID (batch ID for `batch_completed`), and organization events by `delivery_id`. Answer with a 2xx status quickly and do long work in the background.

## Examples

Create a job and wait for it:

```php
use TornadoApi\Client;
use TornadoApi\Exception\WaitTimeoutException;
use TornadoApi\JobOptions;

$tornado = new Client(getenv('TORNADO_API_KEY') ?: '');
$created = $tornado->createJob('https://www.youtube.com/watch?v=VIDEO_ID', new JobOptions(format: 'mp4', maxResolution: '1080'));

if (!$created->isBatch()) {
    try {
        $job = $tornado->waitForJob($created->jobId, timeout: 900);
        echo $job->isCompleted() ? $job->s3Url : $job->rawStatus . ': ' . $job->error;
    } catch (WaitTimeoutException $e) {
        echo 'Still ' . $e->getLastJob()?->rawStatus;
    }
}
```

Submit several URLs:

```php
use TornadoApi\BulkItem;
use TornadoApi\BulkOptions;

$jobs = ['https://www.youtube.com/watch?v=VIDEO_ID', new BulkItem('https://www.youtube.com/watch?v=VIDEO_ID_2', 'second')];
$bulk = $tornado->createBulkJobs($jobs, new BulkOptions(folder: 'my-folder'));
print_r($bulk->jobIds);
$again = array_map(static fn (int $position) => $jobs[$position], $bulk->rejectedJobs); // submit these again
```

Verify an organization webhook (endpoint in shared key mode):

```php
use TornadoApi\Webhook;

$received = $_SERVER['HTTP_X_TORNADO_WEBHOOK_KEY'] ?? null;
if (!Webhook::verifyKey($received, getenv('TORNADO_WEBHOOK_KEY') ?: '')) {
    http_response_code(401);
    exit;
}
$event = Webhook::decodePayload(file_get_contents('php://input') ?: '');
if (($event['event'] ?? null) === Webhook::ORG_JOB_COMPLETED) {
    error_log('Completed: ' . $event['data']['job_id']);
}
http_response_code(200);
```

## Development and tests

```bash
composer install
vendor/bin/phpunit
```

Unit tests use a mock transport; integration tests use local PHP servers or an in-memory PSR-18 client. None calls the real API. `tests/Unit/DocumentedFieldsTest.php` compares the results with the fields of the API documentation. GitHub Actions runs the tests on PHP 8.1 and 8.6.

| Path | Content |
|---|---|
| `src/Client.php` | Methods, retries, waits |
| `src/JobOptions.php`, `src/BulkOptions.php`, `src/Storage.php` | Requests |
| `src/Model/` | Results and enums |
| `src/Exception/` | Exceptions |
| `src/Http/` | cURL and PSR-18 transports |
| `src/Webhook.php` | Webhook helpers |

## Publishing

Composer reads the versions from the Git tags of this repository: for example `v0.1.1`. Change `Client::VERSION`, run the tests, then create the tag. The repository contains no release automation.
