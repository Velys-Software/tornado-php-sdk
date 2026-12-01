<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TornadoApi\Exception\InvalidArgumentException;
use TornadoApi\Exception\WebhookException;
use TornadoApi\Webhook;

final class WebhookTest extends TestCase
{
    public function testVerifyKeyAcceptsOnlyTheExactKey(): void
    {
        self::assertTrue(Webhook::verifyKey('whk_0123456789', 'whk_0123456789'));
        self::assertFalse(Webhook::verifyKey('whk_0123456788', 'whk_0123456789'));
        self::assertFalse(Webhook::verifyKey('whk_012345678', 'whk_0123456789'));
        self::assertFalse(Webhook::verifyKey('WHK_0123456789', 'whk_0123456789'));
    }

    public function testVerifyKeyRejectsMissingOrEmptyValues(): void
    {
        self::assertFalse(Webhook::verifyKey(null, 'whk_0123456789'));
        self::assertFalse(Webhook::verifyKey('', 'whk_0123456789'));
        self::assertFalse(Webhook::verifyKey('', ''));
        self::assertFalse(Webhook::verifyKey('anything', ''));
    }

    public function testParseSignatureHeader(): void
    {
        $signature = Webhook::parseSignatureHeader('t=1767225600,v1=5257a869e7ecebeda32affa62cdca3fa51cad7e77a0e56ff536d0ce8e108d8bd');

        self::assertSame(1767225600, $signature->timestamp);
        self::assertSame(['5257a869e7ecebeda32affa62cdca3fa51cad7e77a0e56ff536d0ce8e108d8bd'], $signature->v1);
    }

    public function testParseSignatureHeaderToleratesSpacesUnknownEntriesAndSeveralSignatures(): void
    {
        $signature = Webhook::parseSignatureHeader(' t=1767225600 , v0=zzz, v1=ABCDEF , v1=012345,foo ');

        self::assertSame(1767225600, $signature->timestamp);
        self::assertSame(['abcdef', '012345'], $signature->v1);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidHeaders(): iterable
    {
        yield 'empty' => [''];
        yield 'missing t' => ['v1=abcdef'];
        yield 'missing v1' => ['t=1767225600'];
        yield 'non numeric t' => ['t=yesterday,v1=abcdef'];
        yield 'negative t' => ['t=-5,v1=abcdef'];
        yield 'non hex v1' => ['t=1767225600,v1=not-hex'];
    }

    #[DataProvider('invalidHeaders')]
    public function testParseSignatureHeaderRejectsMalformedValues(string $header): void
    {
        $this->expectException(WebhookException::class);
        Webhook::parseSignatureHeader($header);
    }

    public function testTimestampTolerance(): void
    {
        $now = 1_767_225_600;
        self::assertTrue(Webhook::isTimestampWithinTolerance($now, 300, $now));
        self::assertTrue(Webhook::isTimestampWithinTolerance($now - 300, 300, $now));
        self::assertTrue(Webhook::isTimestampWithinTolerance($now + 300, 300, $now));
        self::assertFalse(Webhook::isTimestampWithinTolerance($now - 301, 300, $now));
        self::assertFalse(Webhook::isTimestampWithinTolerance($now + 301, 300, $now));
        self::assertTrue(Webhook::isTimestampWithinTolerance(time(), 5));
    }

    public function testNegativeToleranceIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Webhook::isTimestampWithinTolerance(0, -1);
    }

    public function testDecodePayloadOfAMediaJobWebhook(): void
    {
        $payload = Webhook::decodePayload('{"type":"job_completed","job_id":"550e8400-e29b-41d4-a716-446655440000","status":"completed","url":"https://youtube.com/watch?v=x","key":"videos/my-video.mp4","s3_url":null}');

        self::assertSame(Webhook::JOB_COMPLETED, $payload['type']);
        self::assertSame('videos/my-video.mp4', $payload['key']);
        self::assertNull($payload['s3_url']);
    }

    public function testDecodePayloadOfAnOrganizationWebhook(): void
    {
        $payload = Webhook::decodePayload('{"event":"job.completed","delivery_id":"d1","at":"2026-12-01T10:00:00Z","data":{"job_id":"j1"}}');

        self::assertSame(Webhook::ORG_JOB_COMPLETED, $payload['event']);
        self::assertSame(['job_id' => 'j1'], $payload['data']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'empty' => [''];
        yield 'not json' => ['type=job_completed'];
        yield 'list' => ['[1,2]'];
        yield 'scalar' => ['"job_completed"'];
    }

    #[DataProvider('invalidPayloads')]
    public function testDecodePayloadRejectsNonObjects(string $body): void
    {
        $this->expectException(WebhookException::class);
        Webhook::decodePayload($body);
    }
}
