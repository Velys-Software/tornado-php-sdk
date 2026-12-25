<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Unit;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use TornadoApi\Client;
use TornadoApi\Http\Request;
use TornadoApi\Http\Response;
use TornadoApi\Http\Transport;
use TornadoApi\Tests\Support\FakeClock;
use TornadoApi\Tests\Support\Readme;

final class ReadmeTest extends TestCase
{
    public function testEveryVersionIsTheVersionOfTheSdk(): void
    {
        preg_match_all('/\b\d+\.\d+\.\d+\b/', Readme::text(), $versions);
        self::assertSame([Client::VERSION], array_values(array_unique($versions[0])));

        preg_match_all('/\^(\d+\.\d+)\b/', Readme::text(), $constraints);
        self::assertSame([implode('.', \array_slice(explode('.', Client::VERSION), 0, 2))], array_values(array_unique($constraints[1])));
    }

    #[RequiresPhpExtension('curl')]
    public function testEveryPhpExampleRuns(): void
    {
        // Answers by route; the second video of a bulk creation is rejected.
        $transport = new class implements Transport {
            /** @var list<string> */
            public array $requests = [];

            public function send(Request $request): Response
            {
                $route = $request->method() . ' ' . parse_url($request->url(), \PHP_URL_PATH);
                $this->requests[] = $route . ' ' . $request->body();
                $body = match (true) {
                    $route === 'POST /jobs/bulk' => ['batch_id' => 'b1', 'total_jobs' => 1, 'job_ids' => ['j1']]
                        + (str_contains((string) $request->body(), 'v=aaa') ? ['rejected_jobs' => [1]] : []),
                    $route === 'POST /jobs' && str_contains((string) $request->body(), '/show/') => ['batch_id' => 'b1', 'episode_jobs' => ['j1']],
                    str_starts_with($route, 'GET /batch/') => ['id' => 'b1', 'status' => 'completed'],
                    default => ['id' => 'j1', 'job_id' => 'j1', 'status' => 'Completed'],
                };

                return new Response(200, [], json_encode($body, \JSON_THROW_ON_ERROR));
            }
        };
        putenv('TORNADO_WEBHOOK_KEY=whk_test');
        $_SERVER['HTTP_X_TORNADO_WEBHOOK_KEY'] = 'whk_test';
        $_SERVER['HTTP_X_TORNADO_SIGNATURE'] = 't=' . time() . ',v1=abcdef';

        try {
            foreach (Readme::phpBlocks() as $block) {
                Readme::run($block, [
                    'tornado' => new Client('sk_test_key', transport: $transport, clock: new FakeClock()),
                    'requestBody' => '{"event":"job.completed","data":{"job_id":"j1"}}',
                    'apiKey' => 'sk_test_key',
                    'accessKey' => 'ak',
                    'secretKey' => 'sk',
                    'jobId' => 'j1',
                    'url' => 'https://www.youtube.com/watch?v=x',
                ]);
            }
        } finally {
            putenv('TORNADO_WEBHOOK_KEY');
            unset($_SERVER['HTTP_X_TORNADO_WEBHOOK_KEY'], $_SERVER['HTTP_X_TORNADO_SIGNATURE']);
        }

        $bulk = array_values(array_filter($transport->requests, static fn (string $request): bool => str_starts_with($request, 'POST /jobs/bulk')));
        self::assertCount(2, $bulk);
        self::assertStringContainsString('{"jobs":[{"url":"https://www.youtube.com/watch?v=bbb","filename":"second"}],"folder":"imports"', $bulk[1]);
    }
}
