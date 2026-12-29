<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TornadoApi\Exception\ApiException;
use TornadoApi\Exception\AuthenticationException;
use TornadoApi\Exception\ConflictException;
use TornadoApi\Exception\ExceptionInterface;
use TornadoApi\Exception\InvalidRequestException;
use TornadoApi\Exception\NotFoundException;
use TornadoApi\Exception\PermissionDeniedException;
use TornadoApi\Exception\RateLimitException;
use TornadoApi\Exception\ServerException;
use TornadoApi\Exception\UnexpectedResponseException;
use TornadoApi\Http\Response;
use TornadoApi\Tests\Support\ClientFactory;

final class ErrorsTest extends TestCase
{
    use ClientFactory;

    private const API_KEY = 'sk_test_0123456789abcdef';

    /**
     * @return iterable<string, array{int, class-string<ApiException>}>
     */
    public static function statusClasses(): iterable
    {
        yield '400' => [400, InvalidRequestException::class];
        yield '401' => [401, AuthenticationException::class];
        yield '403' => [403, PermissionDeniedException::class];
        yield '404' => [404, NotFoundException::class];
        yield '409' => [409, ConflictException::class];
        yield '413' => [413, InvalidRequestException::class];
        yield '415' => [415, InvalidRequestException::class];
        yield '422' => [422, InvalidRequestException::class];
        yield '429' => [429, RateLimitException::class];
        yield '500' => [500, ServerException::class];
        yield '502' => [502, ServerException::class];
        yield '503' => [503, ServerException::class];
        yield '504' => [504, ServerException::class];
        yield '418' => [418, ApiException::class];
    }

    /**
     * @param class-string<ApiException> $class
     */
    #[DataProvider('statusClasses')]
    public function testStatusMapsToTypedException(int $status, string $class): void
    {
        $client = $this->client(maxRetries: 0);
        $this->transport->json($status, ['error' => 'some_error']);

        try {
            $client->getUsage();
            self::fail('An exception was expected.');
        } catch (ApiException $e) {
            self::assertSame($class, $e::class);
            self::assertInstanceOf(ExceptionInterface::class, $e);
            self::assertSame($status, $e->getStatusCode());
            self::assertSame($status, $e->getCode());
            self::assertSame('some_error', $e->getErrorCode());
            self::assertSame('GET', $e->getMethod());
            self::assertSame('/usage', $e->getPath());
        }
    }

    public function testErrorCodeAndMessageAreExposed(): void
    {
        $client = $this->client(maxRetries: 0);
        $this->transport->json(403, [
            'error' => 'budget_paused',
            'message' => 'Monthly budget reached.',
            'billing_url' => 'https://dash.tornadoapi.io/dashboard/billing',
        ]);

        try {
            $client->createJob('https://www.youtube.com/watch?v=x');
            self::fail('An exception was expected.');
        } catch (PermissionDeniedException $e) {
            self::assertSame('budget_paused', $e->getErrorCode());
            self::assertSame('Monthly budget reached.', $e->getApiMessage());
            self::assertSame('Tornado API returned HTTP 403 for POST /jobs: budget_paused: Monthly budget reached.', $e->getMessage());
            self::assertIsArray($e->getBody());
            self::assertSame('https://dash.tornadoapi.io/dashboard/billing', $e->getBody()['billing_url']);
        }
    }

    public function testEmptyBodyOn401(): void
    {
        $client = $this->client(maxRetries: 0);
        $this->transport->raw(401);

        try {
            $client->getUsage();
            self::fail('An exception was expected.');
        } catch (AuthenticationException $e) {
            self::assertSame('Tornado API returned HTTP 401 for GET /usage', $e->getMessage());
            self::assertNull($e->getErrorCode());
            self::assertNull($e->getBody());
            self::assertSame('', $e->getRawBody());
        }
    }

    public function testNullBodyOn404(): void
    {
        $client = $this->client(maxRetries: 0);
        $this->transport->raw(404, 'null', ['Content-Type' => 'application/json']);

        try {
            $client->getJob('550e8400-e29b-41d4-a716-446655440000');
            self::fail('An exception was expected.');
        } catch (NotFoundException $e) {
            self::assertSame('Tornado API returned HTTP 404 for GET /jobs/550e8400-e29b-41d4-a716-446655440000', $e->getMessage());
            self::assertNull($e->getBody());
        }
    }

    public function testPlainTextBodies(): void
    {
        $client = $this->client(maxRetries: 0);
        $this->transport->raw(422, "Failed to deserialize the JSON body into the target type: missing field `url`\n", ['Content-Type' => 'text/plain']);
        $this->transport->raw(403, 'error code: 1010', ['Content-Type' => 'text/plain']);

        try {
            $client->getMetadata('https://www.youtube.com/watch?v=x');
            self::fail('An exception was expected.');
        } catch (InvalidRequestException $e) {
            self::assertSame('Tornado API returned HTTP 422 for POST /metadata: Failed to deserialize the JSON body into the target type: missing field `url`', $e->getMessage());
            self::assertNull($e->getErrorCode());
            self::assertStringStartsWith('Failed to deserialize', $e->getRawBody());
        }

        try {
            $client->getUsage();
            self::fail('An exception was expected.');
        } catch (PermissionDeniedException $e) {
            self::assertSame('Tornado API returned HTTP 403 for GET /usage: error code: 1010', $e->getMessage());
        }
    }

    public function testLongBodiesAreTruncatedInTheMessage(): void
    {
        $client = $this->client(maxRetries: 0);
        $this->transport->raw(400, str_repeat('x', 5000));

        try {
            $client->getUsage();
            self::fail('An exception was expected.');
        } catch (InvalidRequestException $e) {
            self::assertLessThan(400, \strlen($e->getMessage()));
            self::assertSame(5000, \strlen($e->getRawBody()));
        }
    }

    public function testSuccessWithInvalidJson(): void
    {
        $client = $this->client(maxRetries: 0);
        $this->transport->raw(200, '<html>oops</html>');

        $this->expectException(UnexpectedResponseException::class);
        $client->getUsage();
    }

    public function testSuccessWithJsonThatIsNotAnObject(): void
    {
        $client = $this->client(maxRetries: 0);
        $this->transport->raw(200, '[1,2,3]');

        $this->expectException(UnexpectedResponseException::class);
        $client->getUsage();
    }

    public function testRetryAfterParsing(): void
    {
        $now = 1_767_225_600.0; // 2026-01-01 00:00:00 UTC
        self::assertSame(2.0, ApiException::parseRetryAfter('2', $now));
        self::assertSame(0.5, ApiException::parseRetryAfter(' 0.5 ', $now));
        self::assertSame(30.0, ApiException::parseRetryAfter('Thu, 01 Jan 2026 00:00:30 GMT', $now));
        self::assertSame(0.0, ApiException::parseRetryAfter('Wed, 31 Dec 2025 23:00:00 GMT', $now));
        self::assertNull(ApiException::parseRetryAfter('soon', $now));
        self::assertNull(ApiException::parseRetryAfter('-1', $now));
        self::assertNull(ApiException::parseRetryAfter(null, $now));
    }

    public function testRetryAfterFromHeaderThenBody(): void
    {
        $fromHeader = ApiException::fromResponse(new Response(429, ['Retry-After' => '1'], '{"error":"rate_limit_exceeded","retry_after":5}'), 'GET', '/usage', 0.0);
        self::assertSame(1.0, $fromHeader->getRetryAfter());

        $fromBody = ApiException::fromResponse(new Response(503, [], '{"error":"Service is draining, try another node","retry_after":30}'), 'GET', '/usage', 0.0);
        self::assertSame(30.0, $fromBody->getRetryAfter());

        $none = ApiException::fromResponse(new Response(503, [], '{"error":"credential_encryption_unavailable","hint":"Retry later."}'), 'GET', '/usage', 0.0);
        self::assertNull($none->getRetryAfter());
    }

    public function testTruncationKeepsTheMessageValidUtf8(): void
    {
        foreach (['', 'x', 'xx', 'xxx'] as $prefix) {
            $body = json_encode(['error' => $prefix . str_repeat('é😀', 100)], JSON_THROW_ON_ERROR);
            $message = ApiException::fromResponse(new Response(400, [], $body), 'POST', '/jobs', 0.0)->getMessage();

            self::assertStringEndsWith('...', $message);
            self::assertSame(1, preg_match('//u', $message));
        }
    }
}
