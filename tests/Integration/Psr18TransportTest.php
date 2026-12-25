<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Integration;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response as PsrResponse;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use TornadoApi\Client;
use TornadoApi\Exception\RateLimitException;
use TornadoApi\Exception\TransportException;
use TornadoApi\Http\Psr18Transport;
use TornadoApi\JobOptions;
use TornadoApi\Tests\Support\FakeClock;

final class Psr18TransportTest extends TestCase
{
    private const KEY = 'sk_test_psr18_key';

    /**
     * @param list<ResponseInterface|\Throwable> $responses
     *
     * @return array{Client, object}
     */
    private function client(array $responses, int $maxRetries = 3): array
    {
        $psrClient = new class($responses) implements ClientInterface {
            /** @var list<RequestInterface> */
            public array $requests = [];

            /**
             * @param list<ResponseInterface|\Throwable> $responses
             */
            public function __construct(private array $responses)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;
                $next = array_shift($this->responses);
                if ($next instanceof \Throwable) {
                    throw $next;
                }
                if ($next === null) {
                    throw new \LogicException('No response queued.');
                }

                return $next;
            }
        };
        $factory = new Psr17Factory();
        $client = new Client(
            self::KEY,
            baseUrl: 'https://api.example.test',
            maxRetries: $maxRetries,
            transport: new Psr18Transport($psrClient, $factory, $factory),
            clock: new FakeClock(),
        );

        return [$client, $psrClient];
    }

    public function testRequestsAreBuiltAndResponsesRead(): void
    {
        [$client, $psr] = $this->client([new PsrResponse(201, ['Content-Type' => 'application/json'], '{"job_id":"j1"}')]);

        $result = $client->createJob('https://www.youtube.com/watch?v=x', new JobOptions(audioOnly: true, format: 'mp3'));

        self::assertSame('j1', $result->jobId);
        $request = $psr->requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.example.test/jobs', (string) $request->getUri());
        self::assertSame('tornado-sdk-php/0.1.0', $request->getHeaderLine('User-Agent'));
        self::assertSame(self::KEY, $request->getHeaderLine('x-api-key'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame(['url' => 'https://www.youtube.com/watch?v=x', 'format' => 'mp3', 'audio_only' => true], json_decode((string) $request->getBody(), true));
    }

    public function testResponseHeadersReachTheRetryLogic(): void
    {
        [$client, $psr] = $this->client([
            new PsrResponse(429, ['Retry-After' => '4'], '{"error":"rate_limit_exceeded"}'),
        ], maxRetries: 0);

        try {
            $client->getUsage();
            self::fail('An exception was expected.');
        } catch (RateLimitException $e) {
            self::assertSame(4.0, $e->getRetryAfter());
        }
        self::assertCount(1, $psr->requests);
    }

    public function testClientExceptionsBecomeTransportExceptionsWithoutTheRequest(): void
    {
        $networkError = new class('Could not resolve host') extends \RuntimeException implements NetworkExceptionInterface {
            public function getRequest(): RequestInterface
            {
                return (new Psr17Factory())->createRequest('GET', 'https://api.example.test/usage')->withHeader('x-api-key', 'sk_test_psr18_key');
            }
        };
        [$client] = $this->client([$networkError], maxRetries: 0);

        try {
            $client->getUsage();
            self::fail('An exception was expected.');
        } catch (TransportException $e) {
            self::assertStringContainsString('Could not resolve host', $e->getMessage());
            self::assertNull($e->getPrevious());
            self::assertStringNotContainsString(self::KEY, (string) $e);
        }
    }

    public function testBodyReadFailuresBecomeTransportExceptions(): void
    {
        // Clients that stream the response raise network errors only when the body is read.
        $body = $this->createStub(StreamInterface::class);
        $body->method('__toString')->willThrowException(new \RuntimeException('Unable to read stream contents: transfer closed'));
        [$client, $psr] = $this->client([
            (new PsrResponse(200))->withBody($body),
            new PsrResponse(200, [], '{"client_name":"Test"}'),
            (new PsrResponse(201))->withBody($body),
        ]);

        self::assertSame('Test', $client->getUsage()->clientName);
        self::assertCount(2, $psr->requests);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('transfer closed');
        $client->createJob('https://www.youtube.com/watch?v=x');
    }
}
