<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TornadoApi\BulkItem;
use TornadoApi\BulkOptions;
use TornadoApi\Client;
use TornadoApi\Clip;
use TornadoApi\Exception\InvalidArgumentException;
use TornadoApi\JobOptions;
use TornadoApi\Model\BatchStatus;
use TornadoApi\Model\JobStatus;
use TornadoApi\Storage;
use TornadoApi\Tests\Support\ClientFactory;

final class EndpointsTest extends TestCase
{
    use ClientFactory;

    private const API_KEY = 'sk_test_0123456789abcdef';

    public function testCreateJobSendsOnlyTheUrlByDefault(): void
    {
        $client = $this->client();
        $this->transport->json(201, ['job_id' => '550e8400-e29b-41d4-a716-446655440000']);

        $result = $client->createJob('https://www.youtube.com/watch?v=dQw4w9WgXcQ');

        $request = $this->transport->last();
        self::assertSame('POST', $request->method());
        self::assertSame('https://api.example.test/jobs', $request->url());
        self::assertSame(['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'], $this->transport->lastJson());
        self::assertSame(self::API_KEY, $request->headers()['x-api-key']);
        self::assertSame(Client::USER_AGENT, $request->headers()['User-Agent']);
        self::assertSame('application/json', $request->headers()['Content-Type']);
        self::assertSame('application/json', $request->headers()['Accept']);
        self::assertSame('550e8400-e29b-41d4-a716-446655440000', $result->jobId);
        self::assertSame(['550e8400-e29b-41d4-a716-446655440000'], $result->jobIds);
        self::assertFalse($result->isBatch());
    }

    public function testUserAgentConstant(): void
    {
        self::assertSame('tornado-sdk-php/' . Client::VERSION, Client::USER_AGENT);
    }

    public function testCreateJobSerializesEveryDocumentedOption(): void
    {
        $client = $this->client();
        $this->transport->json(201, ['job_id' => 'j1']);

        $client->createJob('https://www.youtube.com/watch?v=x', new JobOptions(
            format: 'mkv',
            videoCodec: 'h265',
            audioCodec: 'opus',
            audioBitrate: '256k',
            videoQuality: 20,
            filename: 'my-video',
            folder: 'music',
            webhookUrl: 'https://example.test/hook',
            audioOnly: false,
            downloadSubtitles: true,
            downloadThumbnail: true,
            qualityPreset: 'high',
            maxResolution: '1080',
            clips: [new Clip('00:00:10', '00:00:20'), new Clip('60', '90')],
            liveRecording: true,
            liveFromStart: true,
            maxDuration: 3600,
            waitForVideo: true,
            enableProgressWebhook: true,
            storageProvider: 'gcs',
            paused: true,
            cookies: "# Netscape HTTP Cookie File\n.youtube.com\tTRUE\t/\tTRUE\t0\tSID\tabc",
        ));

        self::assertSame([
            'url' => 'https://www.youtube.com/watch?v=x',
            'format' => 'mkv',
            'video_codec' => 'h265',
            'audio_codec' => 'opus',
            'audio_bitrate' => '256k',
            'video_quality' => 20,
            'filename' => 'my-video',
            'folder' => 'music',
            'webhook_url' => 'https://example.test/hook',
            'audio_only' => false,
            'download_subtitles' => true,
            'download_thumbnail' => true,
            'quality_preset' => 'high',
            'max_resolution' => '1080',
            'live_recording' => true,
            'live_from_start' => true,
            'max_duration' => 3600,
            'wait_for_video' => true,
            'enable_progress_webhook' => true,
            'storage_provider' => 'gcs',
            'paused' => true,
            'clips' => [
                ['clip_start' => '00:00:10', 'clip_end' => '00:00:20'],
                ['clip_start' => '60', 'clip_end' => '90'],
            ],
            'cookies' => "# Netscape HTTP Cookie File\n.youtube.com\tTRUE\t/\tTRUE\t0\tSID\tabc",
        ], $this->transport->lastJson());
    }

    public function testCreateJobWithInlineStorage(): void
    {
        $client = $this->client();
        $this->transport->json(201, ['job_id' => 'j1']);

        $client->createJob('https://www.youtube.com/watch?v=x', new JobOptions(
            clipStart: '00:01:30',
            clipEnd: '00:03:00',
            storage: Storage::s3('https://s3.us-east-1.amazonaws.com', 'my-videos', 'us-east-1', 'AKIAEXAMPLE', 'secretEXAMPLE', 'downloads/', 'videos'),
        ));

        self::assertSame([
            'url' => 'https://www.youtube.com/watch?v=x',
            'clip_start' => '00:01:30',
            'clip_end' => '00:03:00',
            'storage' => [
                'provider' => 's3',
                'endpoint' => 'https://s3.us-east-1.amazonaws.com',
                'bucket' => 'my-videos',
                'region' => 'us-east-1',
                'folder_prefix' => 'downloads/',
                'base_folder' => 'videos',
                'access_key' => 'AKIAEXAMPLE',
                'secret_key' => 'secretEXAMPLE',
            ],
        ], $this->transport->lastJson());
    }

    public function testStorageProviders(): void
    {
        self::assertSame(
            ['provider' => 'blob', 'account_name' => 'acc', 'container' => 'c', 'sas_token' => 'sv=1'],
            Storage::blob('acc', 'c', sasToken: 'sv=1')->toArray(),
        );
        self::assertSame(
            ['provider' => 'gcs', 'project_id' => 'p', 'bucket' => 'b', 'folder_prefix' => 'f/', 'service_account_json' => '{"type":"service_account"}'],
            Storage::gcs('p', 'b', '{"type":"service_account"}', 'f/')->toArray(),
        );
        self::assertSame(
            ['provider' => 'oss', 'endpoint' => 'https://oss-cn-hangzhou.aliyuncs.com', 'bucket' => 'b', 'access_key_id' => 'id', 'access_key_secret' => 'secret'],
            Storage::oss('https://oss-cn-hangzhou.aliyuncs.com', 'b', 'id', 'secret')->toArray(),
        );
    }

    public function testClipsMustBeClipObjects(): void
    {
        $this->expectException(InvalidArgumentException::class);
        /** @phpstan-ignore-next-line */
        new JobOptions(clips: [['clip_start' => '1', 'clip_end' => '2']]);
    }

    public function testCreateJobReturnsSpotifyBatch(): void
    {
        $client = $this->client();
        $this->transport->json(201, [
            'batch_id' => 'batch-1',
            'total_episodes' => 142,
            'paused' => true,
            'episodes' => [
                ['job_id' => 'uuid-1', 'url' => 'https://open.spotify.com/episode/abc', 'title' => 'Episode 1', 'description' => 'Intro', 'release_date' => '2024-01-15'],
                ['job_id' => 'uuid-2', 'url' => 'https://open.spotify.com/episode/def', 'title' => 'Episode 2'],
            ],
            'episode_jobs' => ['uuid-1', 'uuid-2'],
        ]);

        $result = $client->createJob('https://open.spotify.com/show/7iQXmUT7XGuZSzAMjoNWlX', new JobOptions(paused: true));

        self::assertTrue($result->isBatch());
        self::assertNull($result->jobId);
        self::assertSame('batch-1', $result->batchId);
        self::assertSame(142, $result->totalEpisodes);
        self::assertTrue($result->paused);
        self::assertSame(['uuid-1', 'uuid-2'], $result->jobIds);
        self::assertCount(2, $result->episodes);
        self::assertSame('Episode 1', $result->episodes[0]->title);
        self::assertSame('2024-01-15', $result->episodes[0]->releaseDate);
        self::assertNull($result->episodes[1]->description);
    }

    public function testCreateJobReturnsYoutubeChannelBatch(): void
    {
        $client = $this->client();
        $this->transport->json(201, [
            'batch_id' => 'batch-2',
            'total_videos' => 536,
            'video_jobs' => ['a', 'b', 'c'],
            'channel_id' => 'UCHnyfMqiRRG1u-2MsSQLbXA',
            'playlist_id' => 'UUHnyfMqiRRG1u-2MsSQLbXA',
        ]);

        $result = $client->createJob('https://www.youtube.com/@veritasium');

        self::assertTrue($result->isBatch());
        self::assertSame(536, $result->totalVideos);
        self::assertSame(['a', 'b', 'c'], $result->jobIds);
        self::assertSame('UCHnyfMqiRRG1u-2MsSQLbXA', $result->channelId);
        self::assertSame('UUHnyfMqiRRG1u-2MsSQLbXA', $result->playlistId);
    }

    public function testGetJobParsesACompletedJob(): void
    {
        $client = $this->client();
        $this->transport->json(200, [
            'id' => '550e8400-e29b-41d4-a716-446655440000',
            'url' => 'https://youtube.com/watch?v=dQw4w9WgXcQ',
            'status' => 'Completed',
            's3_url' => 'https://cdn.example.com/videos/video.mp4?X-Amz-Algorithm=x',
            'subtitle_url' => null,
            'error' => null,
            'step' => 'Finished',
            'title' => 'Rick Astley - Never Gonna Give You Up',
            'release_date' => '2009-10-25T00:00:00Z',
            'folder' => 'music-videos',
            'download_speed_mbps' => 45.2,
            'upload_speed_mbps' => 120,
            'download_duration_ms' => 3200,
            'total_duration_ms' => 8050,
            'file_size' => 52428800,
            'native_video_codec' => 'avc1',
            'download_strategy' => 'primary',
            'download_retries' => 1,
            'requested_quality' => 'best',
            'actual_quality' => '1080p',
            'webhook_status' => 'delivered',
            'created_at' => 1705507200000,
            'finished_at' => 1705507260000,
            'format' => 'mp4',
            'clip_files' => [
                ['clip_start' => '10', 'clip_end' => '20', 's3_key' => 'videos/a.mp4', 's3_url' => 'https://x/a', 'file_size' => 100],
            ],
        ]);

        $job = $client->getJob('550e8400-e29b-41d4-a716-446655440000');

        self::assertSame('GET', $this->transport->last()->method());
        self::assertSame('https://api.example.test/jobs/550e8400-e29b-41d4-a716-446655440000', $this->transport->last()->url());
        self::assertNull($this->transport->last()->body());
        self::assertArrayNotHasKey('Content-Type', $this->transport->last()->headers());
        self::assertSame(JobStatus::Completed, $job->status);
        self::assertTrue($job->isCompleted());
        self::assertTrue($job->isFinal());
        self::assertSame('https://cdn.example.com/videos/video.mp4?X-Amz-Algorithm=x', $job->s3Url);
        self::assertSame('Finished', $job->step);
        self::assertSame(52428800, $job->fileSize);
        self::assertSame('1080p', $job->actualQuality);
        self::assertSame(1705507260000, $job->finishedAt);
        self::assertSame(45.2, $job->metrics->downloadSpeedMbps);
        self::assertSame(120.0, $job->metrics->uploadSpeedMbps);
        self::assertSame(3200, $job->metrics->downloadDurationMs);
        self::assertSame('primary', $job->metrics->downloadStrategy);
        self::assertNull($job->metrics->muxDurationMs);
        self::assertSame('mp4', $job->raw['format']);
        self::assertCount(1, $job->clipFiles);
        self::assertSame('videos/a.mp4', $job->clipFiles[0]->s3Key);
        self::assertSame(100, $job->clipFiles[0]->fileSize);
    }

    public function testGetJobParsesATypedWarning(): void
    {
        $client = $this->client();
        $this->transport->json(200, [
            'id' => 'j1',
            'url' => 'https://youtube.com/watch?v=x',
            'status' => 'Warning',
            'error' => 'This video is geo-restricted.',
            'error_type' => 'warning',
            'failure_kind' => 'geo_blocked',
            'failure' => [
                'kind' => 'geo_blocked',
                'message' => 'This video is geo-restricted.',
                'allowed_countries' => ['US', 'CA'],
                'detected_by' => 'precheck',
            ],
            'step' => 'Warning',
        ]);

        $job = $client->getJob('j1');

        self::assertSame(JobStatus::Warning, $job->status);
        self::assertTrue($job->isFinal());
        self::assertFalse($job->isCompleted());
        self::assertSame('warning', $job->errorType);
        self::assertSame('geo_blocked', $job->failureKind);
        self::assertNotNull($job->failure);
        self::assertSame(['US', 'CA'], $job->failure->allowedCountries);
        self::assertSame([], $job->failure->blockedCountries);
        self::assertSame('precheck', $job->failure->detectedBy);
        self::assertNull($job->failure->scheduledStartUnix);
    }

    public function testUnknownJobStatusIsKeptAndNotFinal(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['id' => 'j1', 'url' => 'u', 'status' => 'Archived']);

        $job = $client->getJob('j1');

        self::assertNull($job->status);
        self::assertSame('Archived', $job->rawStatus);
        self::assertFalse($job->isFinal());
    }

    public function testIdentifiersAreUrlEncoded(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['id' => 'a/b', 'status' => 'Pending']);

        $client->getJob('a/b?c');

        self::assertSame('https://api.example.test/jobs/a%2Fb%3Fc', $this->transport->last()->url());
    }

    public function testEmptyIdentifierIsRejectedLocally(): void
    {
        $client = $this->client();
        $this->expectException(InvalidArgumentException::class);
        $client->getJob('');
    }

    public function testIdentifiersThatWouldChangeTheRouteAreRejected(): void
    {
        foreach (['.', '..'] as $id) {
            try {
                $this->client()->cancelJob($id);
                self::fail("Accepted: $id");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testListJobs(): void
    {
        $client = $this->client();
        $this->transport->json(200, [
            'jobs' => [
                ['id' => 'a', 'url' => 'u1', 'status' => 'Completed', 's3_key' => 'videos/my-video.mp4', 'error' => null, 'error_type' => null, 'step' => 'Finished', 'created_at' => 1, 'finished_at' => 2, 'file_size' => 3],
                ['id' => 'b', 'url' => 'u2', 'status' => 'Processing', 's3_key' => null, 'step' => 'Downloading', 'finished_at' => null, 'file_size' => null],
            ],
            'total' => 142,
            'limit' => 50,
            'offset' => 100,
        ]);

        $list = $client->listJobs(limit: 50, offset: 100, status: JobStatus::CancelledByAdmin);

        self::assertSame('https://api.example.test/jobs?limit=50&offset=100&status=cancelled_by_admin', $this->transport->last()->url());
        self::assertSame(142, $list->total);
        self::assertSame(50, $list->limit);
        self::assertSame(100, $list->offset);
        self::assertCount(2, $list->jobs);
        self::assertSame('videos/my-video.mp4', $list->jobs[0]->s3Key);
        self::assertSame(JobStatus::Processing, $list->jobs[1]->status);
        self::assertNull($list->jobs[1]->fileSize);
    }

    public function testListJobsWithoutFiltersAndWithAStringStatus(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['jobs' => [], 'total' => 0, 'limit' => 20, 'offset' => 0]);
        $this->transport->json(200, ['jobs' => [], 'total' => 0, 'limit' => 20, 'offset' => 0]);

        $client->listJobs();
        self::assertSame('https://api.example.test/jobs', $this->transport->last()->url());

        $client->listJobs(status: 'failed');
        self::assertSame('https://api.example.test/jobs?status=failed', $this->transport->last()->url());
    }

    public function testJobStatusFilterValues(): void
    {
        $values = array_map(static fn (JobStatus $status): string => $status->filterValue(), JobStatus::cases());

        self::assertSame(['pending', 'processing', 'completed', 'failed', 'warning', 'skipped', 'cancelled', 'cancelled_by_admin'], $values);
    }

    public function testCancelJob(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['message' => 'Cancellation requested', 'job_id' => 'j1', 'status' => 'cancelling']);

        $result = $client->cancelJob('j1');

        self::assertSame('DELETE', $this->transport->last()->method());
        self::assertSame('https://api.example.test/jobs/j1', $this->transport->last()->url());
        self::assertNull($this->transport->last()->body());
        self::assertSame('cancelling', $result->status);
        self::assertSame('j1', $result->jobId);
    }

    public function testRetryJob(): void
    {
        $client = $this->client();
        $this->transport->json(201, ['job_id' => 'new', 'original_job_id' => 'old', 'message' => 'Job re-queued successfully']);

        $result = $client->retryJob('old');

        self::assertSame('POST', $this->transport->last()->method());
        self::assertSame('https://api.example.test/jobs/old/retry', $this->transport->last()->url());
        self::assertNull($this->transport->last()->body());
        self::assertSame('new', $result->jobId);
        self::assertSame('old', $result->originalJobId);
    }

    public function testDeleteJobFileWithAndWithoutStorage(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['message' => 'File deleted successfully', 'job_id' => 'j1', 'deleted_key' => 'videos/my-video.mp4']);
        $this->transport->json(200, ['message' => 'Clips deleted successfully', 'job_id' => 'j1', 'deleted_files' => 2]);

        $single = $client->deleteJobFile('j1');
        self::assertSame('DELETE', $this->transport->last()->method());
        self::assertSame('https://api.example.test/jobs/j1/file', $this->transport->last()->url());
        self::assertNull($this->transport->last()->body());
        self::assertSame('videos/my-video.mp4', $single->deletedKey);
        self::assertNull($single->deletedFiles);

        $clips = $client->deleteJobFile('j1', Storage::s3('https://r2.example.test', 'b', 'auto', 'ak', 'sk'));
        self::assertSame(['storage' => ['provider' => 's3', 'endpoint' => 'https://r2.example.test', 'bucket' => 'b', 'region' => 'auto', 'access_key' => 'ak', 'secret_key' => 'sk']], $this->transport->lastJson());
        self::assertSame(2, $clips->deletedFiles);
    }

    public function testCreateBulkJobs(): void
    {
        $client = $this->client();
        $this->transport->json(201, ['batch_id' => 'b1', 'total_jobs' => 3, 'job_ids' => ['1', '2', '3']]);

        $result = $client->createBulkJobs(
            ['https://youtube.com/watch?v=video1', new BulkItem('https://youtube.com/watch?v=video2', 'second'), new BulkItem('https://youtube.com/watch?v=video3')],
            new BulkOptions(folder: 'my-downloads', format: 'mp4', maxResolution: '1080', audioOnly: false, webhookUrl: 'https://example.test/hook'),
        );

        self::assertSame('https://api.example.test/jobs/bulk', $this->transport->last()->url());
        self::assertSame([
            'jobs' => [
                ['url' => 'https://youtube.com/watch?v=video1'],
                ['url' => 'https://youtube.com/watch?v=video2', 'filename' => 'second'],
                ['url' => 'https://youtube.com/watch?v=video3'],
            ],
            'folder' => 'my-downloads',
            'format' => 'mp4',
            'audio_only' => false,
            'max_resolution' => '1080',
            'webhook_url' => 'https://example.test/hook',
        ], $this->transport->lastJson());
        self::assertSame('b1', $result->batchId);
        self::assertSame(3, $result->totalJobs);
        self::assertSame(['1', '2', '3'], $result->jobIds);
        self::assertSame([], $result->rejectedJobs);
    }

    public function testCreateBulkJobsReportsRejectedItems(): void
    {
        $client = $this->client();
        $this->transport->json(201, ['batch_id' => 'b1', 'total_jobs' => 1, 'job_ids' => ['1'], 'rejected_jobs' => [1]]);

        $result = $client->createBulkJobs(['https://youtube.com/watch?v=video1', 'https://youtube.com/watch?v=video2']);

        self::assertSame([1], $result->rejectedJobs);
    }

    public function testBulkRejectsUnknownItems(): void
    {
        $client = $this->client();
        $this->expectException(InvalidArgumentException::class);
        /** @phpstan-ignore-next-line */
        $client->createBulkJobs([['url' => 'https://youtube.com/watch?v=x']]);
    }

    public function testGetBatch(): void
    {
        $client = $this->client();
        $this->transport->json(200, [
            'id' => 'b1',
            'show_url' => 'https://open.spotify.com/show/7iQXmUT7XGuZSzAMjoNWlX',
            'status' => 'processing',
            'folder' => 'huberman',
            'total_episodes' => 142,
            'completed_episodes' => 45,
            'failed_episodes' => 2,
            'episode_jobs' => ['uuid-1', 'uuid-2'],
        ]);

        $batch = $client->getBatch('b1');

        self::assertSame('https://api.example.test/batch/b1', $this->transport->last()->url());
        self::assertSame(BatchStatus::Processing, $batch->status);
        self::assertSame(0, $batch->skippedEpisodes);
        self::assertSame(47, $batch->doneEpisodes());
        self::assertEqualsWithDelta(33.098, $batch->progressPercent(), 0.001);
        self::assertFalse($batch->isFinal());
        self::assertSame(['uuid-1', 'uuid-2'], $batch->episodeJobs);
    }

    public function testRenameAndStartBatch(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['updated' => 2, 'errors' => ['Job xyz does not belong to this batch']]);
        $this->transport->json(200, ['batch_id' => 'b1', 'started_jobs' => 142, 'status' => 'processing']);

        $renamed = $client->renameBatchJobs('b1', ['uuid-1' => '01 - Introduction', 'uuid-2' => '02 - Getting Started']);
        self::assertSame('PATCH', $this->transport->last()->method());
        self::assertSame('https://api.example.test/batch/b1/jobs', $this->transport->last()->url());
        self::assertSame(['renames' => [
            ['job_id' => 'uuid-1', 'filename' => '01 - Introduction'],
            ['job_id' => 'uuid-2', 'filename' => '02 - Getting Started'],
        ]], $this->transport->lastJson());
        self::assertSame(2, $renamed->updated);
        self::assertSame(['Job xyz does not belong to this batch'], $renamed->errors);

        $started = $client->startBatch('b1');
        self::assertSame('POST', $this->transport->last()->method());
        self::assertSame('https://api.example.test/batch/b1/start', $this->transport->last()->url());
        self::assertSame(142, $started->startedJobs);
        self::assertSame('processing', $started->status);
    }

    public function testMetadata(): void
    {
        $client = $this->client();
        $this->transport->json(200, [
            'title' => 'Rick Astley - Never Gonna Give You Up (Official Video)',
            'duration' => 213.0,
            'width' => 1920,
            'height' => 1080,
            'extractor' => 'YouTube',
            'uploader' => 'Rick Astley',
            'thumbnail' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg',
            'description' => null,
            'view_count' => 1500000000,
            'like_count' => 15000000,
            'upload_date' => '20091025',
            'filesize_approx' => 52428800,
        ]);

        $meta = $client->getMetadata('https://www.youtube.com/watch?v=dQw4w9WgXcQ');

        self::assertSame('POST', $this->transport->last()->method());
        self::assertSame('https://api.example.test/metadata', $this->transport->last()->url());
        self::assertSame(['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'], $this->transport->lastJson());
        self::assertSame(213.0, $meta->duration);
        self::assertSame(1920, $meta->width);
        self::assertSame(1500000000, $meta->viewCount);
        self::assertSame('20091025', $meta->uploadDate);
        self::assertNull($meta->description);
    }

    public function testIsShort(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['is_short' => true, 'video_type' => 'short', 'width' => 1080, 'height' => 1920, 'aspect_ratio' => 1.778, 'duration_seconds' => 33]);

        $result = $client->isShort('https://www.youtube.com/shorts/SXHMnicI6Pg');

        self::assertSame('https://api.example.test/is-short', $this->transport->last()->url());
        self::assertSame(['url' => 'https://www.youtube.com/shorts/SXHMnicI6Pg'], $this->transport->lastJson());
        self::assertTrue($result->isShort);
        self::assertSame('short', $result->videoType);
        self::assertSame(1.778, $result->aspectRatio);
        self::assertSame(33, $result->durationSeconds);
    }

    public function testSpotifyShowHasVideo(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['show_id' => '11VjrLJfoiNvgjjqov4RWh', 'has_video' => true, 'episodes_scanned' => 100, 'total_episodes' => 100, 'determinate' => true, 'cached' => false]);

        $result = $client->spotifyShowHasVideo('11VjrLJfoiNvgjjqov4RWh');

        self::assertSame('GET', $this->transport->last()->method());
        self::assertSame('https://api.example.test/spotify/show/11VjrLJfoiNvgjjqov4RWh/hasVideo', $this->transport->last()->url());
        self::assertTrue($result->hasVideo);
        self::assertTrue($result->determinate);
        self::assertFalse($result->cached);
        self::assertSame(100, $result->episodesScanned);
    }

    public function testUsage(): void
    {
        $client = $this->client();
        $this->transport->json(200, [
            'client_name' => 'Limited Key',
            'usage_count' => 100,
            'storage_usage_gb' => 5,
            'storage_reserved_gb' => 0.0,
            'storage_effective_usage_gb' => 5.0,
            'billing_period_start' => 1704067200,
            'billing_period_end' => 1706745600,
            'current_period_usage_gb' => 12,
            'max_resolution_limit' => '1080',
            'max_duration_limit_seconds' => 600,
            'max_filesize_limit_bytes' => 524288000,
            'max_filesize_limit_mb' => 500.0,
        ]);

        $usage = $client->getUsage();

        self::assertSame('https://api.example.test/usage', $this->transport->last()->url());
        self::assertSame('Limited Key', $usage->clientName);
        self::assertSame(100, $usage->usageCount);
        self::assertSame(5.0, $usage->storageUsageGb);
        self::assertSame(12, $usage->currentPeriodUsageGb);
        self::assertSame('1080', $usage->maxResolutionLimit);
        self::assertSame(600, $usage->maxDurationLimitSeconds);
        self::assertSame(500.0, $usage->maxFilesizeLimitMb);
        self::assertNull($usage->storageLimitGb);
        self::assertNull($usage->note);
    }

    public function testMarketplaceUsage(): void
    {
        $client = $this->client();
        $this->transport->json(200, ['client_name' => 'marketplace_user', 'usage_count' => 0, 'storage_usage_gb' => 0.0, 'note' => 'Detailed usage stats are not available for marketplace users']);

        $usage = $client->getUsage();

        self::assertSame('Detailed usage stats are not available for marketplace users', $usage->note);
        self::assertNull($usage->storageReservedGb);
    }

    public function testClipsWithGapsInTheirKeysAreSentAsAList(): void
    {
        $clips = [new Clip('0', '5'), new Clip('10', '20')];
        unset($clips[0]);

        self::assertSame('[{"clip_start":"10","clip_end":"20"}]', json_encode((new JobOptions(clips: $clips))->toArray()['clips']));
    }

    public function testIntegerBeyondTheNativeRangeReadsAsNull(): void
    {
        $client = $this->client();
        $this->transport->raw(200, '{"client_name":"Test","storage_limit_bytes":9223372036854775808}');

        self::assertNull($client->getUsage()->storageLimitBytes);
    }
}
