<?php

/*
 * Simulated Tornado API for the integration tests, served by PHP's built-in
 * web server (see tests/Support/BuiltinServer.php). It records every request
 * and implements a few deterministic scenarios. It never contacts the real API.
 */

declare(strict_types=1);

const VALID_KEY = 'sk_test_valid_key';

$stateDir = getenv('TORNADO_TEST_STATE_DIR') ?: sys_get_temp_dir();
$method = $_SERVER['REQUEST_METHOD'];
$uri = $_SERVER['REQUEST_URI'];
$path = (string) parse_url($uri, PHP_URL_PATH);
$query = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');
$headers = array_change_key_case(getallheaders(), CASE_LOWER);
$body = (string) file_get_contents('php://input');

file_put_contents(
    $stateDir . '/requests.jsonl',
    json_encode(['method' => $method, 'path' => $path, 'query' => $query, 'headers' => $headers, 'body' => $body]) . "\n",
    FILE_APPEND | LOCK_EX,
);

/**
 * @param array<string, string> $extraHeaders
 */
function respond(int $status, mixed $json, array $extraHeaders = []): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    foreach ($extraHeaders as $name => $value) {
        header($name . ': ' . $value);
    }
    echo json_encode($json);
}

function respondText(int $status, string $text): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $text;
}

function counter(string $stateDir, string $name): int
{
    $file = $stateDir . '/counter-' . $name;
    $value = is_file($file) ? (int) file_get_contents($file) + 1 : 1;
    file_put_contents($file, (string) $value);

    return $value;
}

function completedJob(string $id): array
{
    return [
        'id' => $id,
        'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'status' => 'Completed',
        's3_url' => 'https://cdn.example.test/videos/video.mp4?X-Amz-Signature=abc',
        'subtitle_url' => null,
        'error' => null,
        'step' => 'Finished',
        'file_size' => 52428800,
        'actual_quality' => '1080p',
        'created_at' => 1705507200000,
        'finished_at' => 1705507260000,
    ];
}

$apiKey = $headers['x-api-key'] ?? '';
if ($apiKey === '') {
    http_response_code(401);

    return;
}
if ($apiKey !== VALID_KEY) {
    respond(401, ['error' => 'invalid_api_key']);

    return;
}

$decoded = $body === '' ? null : json_decode($body, true);

if ($method === 'POST' && $path === '/jobs') {
    $url = is_array($decoded) ? (string) ($decoded['url'] ?? '') : '';
    if (str_contains($url, 'unprocessable')) {
        respondText(422, 'Failed to deserialize the JSON body into the target type');
    } elseif (str_contains($url, 'draining')) {
        respond(503, ['error' => 'Service is draining, try another node', 'retry_after' => 30], ['Retry-After' => '30']);
    } elseif (str_contains($url, 'open.spotify.com/show/')) {
        respond(201, [
            'batch_id' => 'batch-1',
            'total_episodes' => 2,
            'paused' => true,
            'episodes' => [
                ['job_id' => 'ep-1', 'url' => 'https://open.spotify.com/episode/abc', 'title' => 'Episode 1'],
                ['job_id' => 'ep-2', 'url' => 'https://open.spotify.com/episode/def', 'title' => 'Episode 2'],
            ],
            'episode_jobs' => ['ep-1', 'ep-2'],
        ]);
    } else {
        respond(201, ['job_id' => '550e8400-e29b-41d4-a716-446655440000']);
    }

    return;
}

if ($method === 'GET' && $path === '/jobs') {
    parse_str($query, $params);
    respond(200, [
        'jobs' => [completedJob('550e8400-e29b-41d4-a716-446655440000')],
        'total' => 1,
        'limit' => (int) ($params['limit'] ?? 20),
        'offset' => (int) ($params['offset'] ?? 0),
    ]);

    return;
}

if ($method === 'GET' && $path === '/jobs/missing') {
    http_response_code(404);
    header('Content-Type: application/json');
    echo 'null';

    return;
}

if ($method === 'GET' && $path === '/jobs/flaky') {
    if (counter($stateDir, 'flaky') === 1) {
        respond(429, [
            'error' => 'rate_limit_exceeded',
            'message' => 'Too many requests for this authenticated client. Retry after 1 second.',
            'retry_after' => 1,
        ], ['Retry-After' => '1']);
    } else {
        respond(200, completedJob('flaky'));
    }

    return;
}

if ($method === 'GET' && $path === '/jobs/slow') {
    sleep(2);
    respond(200, completedJob('slow'));

    return;
}

if ($method === 'GET' && $path === '/jobs/sequence') {
    $statuses = ['Pending', 'Processing', 'Completed'];
    $index = min(counter($stateDir, 'sequence'), count($statuses)) - 1;
    respond(200, ['id' => 'sequence', 'url' => 'https://www.youtube.com/watch?v=x', 'status' => $statuses[$index], 'step' => 'Queued']);

    return;
}

if ($method === 'POST' && preg_match('#^/jobs/([^/]+)/retry$#', $path, $m) === 1) {
    respond(201, ['job_id' => 'new-job', 'original_job_id' => rawurldecode($m[1]), 'message' => 'Job re-queued successfully']);

    return;
}

if ($method === 'DELETE' && preg_match('#^/jobs/([^/]+)/file$#', $path, $m) === 1) {
    respond(200, ['message' => 'File deleted successfully', 'job_id' => rawurldecode($m[1]), 'deleted_key' => 'videos/my-video.mp4']);

    return;
}

if ($method === 'DELETE' && preg_match('#^/jobs/([^/]+)$#', $path, $m) === 1) {
    respond(200, ['message' => 'Job cancelled successfully', 'job_id' => rawurldecode($m[1]), 'status' => 'cancelled']);

    return;
}

if ($method === 'GET' && preg_match('#^/jobs/([^/]+)$#', $path, $m) === 1) {
    respond(200, completedJob(rawurldecode($m[1])));

    return;
}

if ($method === 'GET' && $path === '/usage') {
    respond(200, ['client_name' => 'Test', 'usage_count' => 3, 'storage_usage_gb' => 1.5]);

    return;
}

respond(404, ['error' => 'Not found']);
