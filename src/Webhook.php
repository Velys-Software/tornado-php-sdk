<?php

declare(strict_types=1);

namespace TornadoApi;

use TornadoApi\Exception\WebhookException;
use TornadoApi\Internal\Data;
use TornadoApi\Model\ContentNotice;

/**
 * Helpers for receiving Tornado API webhooks.
 *
 * Two delivery families exist (see https://docs.tornadoapi.io/features/webhooks):
 *
 * - Organization endpoints created in the dashboard. In "Simple key" mode
 *   every request carries the `X-Tornado-Webhook-Key` header, to compare with
 *   the key shown once at creation: {@see verifyKey()}.
 * - The `webhook_url` given with a job. When signing is enabled for the key,
 *   requests carry `X-Tornado-Signature: t=<unix-seconds>,v1=<hex-hmac>`:
 *   {@see parseSignatureHeader()} and {@see isTimestampWithinTolerance()}
 *   cover the parts of that contract the public documentation describes.
 *   The documentation does not state the HMAC algorithm nor the exact signed
 *   string, so this SDK does not compute the HMAC.
 *
 * In both families, deliveries can repeat: deduplicate before acting.
 */
final class Webhook
{
    public const KEY_HEADER = 'X-Tornado-Webhook-Key';
    public const SIGNATURE_HEADER = 'X-Tornado-Signature';

    /** Media-job (`webhook_url`) event types, field `type`. */
    public const JOB_PROCESSING = 'job_processing';
    public const JOB_COMPLETED = 'job_completed';
    public const JOB_FAILED = 'job_failed';
    public const JOB_WARNING = 'job_warning';
    public const JOB_SKIPPED = 'job_skipped';
    public const BATCH_COMPLETED = 'batch_completed';
    public const PROGRESS = 'progress';

    /** Organization endpoint event names, field `event`. */
    public const ORG_JOB_COMPLETED = 'job.completed';
    public const ORG_JOB_FAILED = 'job.failed';

    private function __construct()
    {
    }

    /**
     * "Simple key" verification of an organization endpoint: true only when the
     * received `X-Tornado-Webhook-Key` value equals the saved key. A missing or
     * empty value, or an empty expected key, is rejected. Constant-time comparison.
     *
     * @param string|null $receivedKey for example `$_SERVER['HTTP_X_TORNADO_WEBHOOK_KEY'] ?? null`
     */
    public static function verifyKey(
        #[\SensitiveParameter] ?string $receivedKey,
        #[\SensitiveParameter] string $expectedKey,
    ): bool {
        if ($expectedKey === '' || $receivedKey === null || $receivedKey === '') {
            return false;
        }

        return hash_equals($expectedKey, $receivedKey);
    }

    /**
     * Parses `t=<unix-seconds>,v1=<hex-hmac>`. Several `v1` entries are kept;
     * unknown entries are ignored.
     *
     * @throws WebhookException when `t` or `v1` is missing or malformed
     */
    public static function parseSignatureHeader(string $header): WebhookSignature
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (\count($pair) !== 2) {
                continue;
            }
            [$name, $value] = [trim($pair[0]), trim($pair[1])];
            if ($name === 't') {
                if (preg_match('/^\d{1,18}$/', $value) !== 1) {
                    throw new WebhookException('The signature timestamp "t" must be a Unix time in seconds.');
                }
                $timestamp = (int) $value;
            } elseif ($name === 'v1') {
                if (preg_match('/^[0-9a-fA-F]+$/', $value) !== 1) {
                    throw new WebhookException('The signature "v1" must be hexadecimal.');
                }
                $signatures[] = strtolower($value);
            }
        }
        if ($timestamp === null) {
            throw new WebhookException('The signature header has no "t" entry.');
        }
        if ($signatures === []) {
            throw new WebhookException('The signature header has no "v1" entry.');
        }

        return new WebhookSignature($timestamp, $signatures);
    }

    /**
     * Replay protection: true when the signature timestamp is at most
     * `$toleranceSeconds` away from now. The documentation asks receivers to
     * reject timestamps outside their accepted window without fixing its size:
     * choose it.
     *
     * @param int|null $now Unix time in seconds; defaults to time()
     */
    public static function isTimestampWithinTolerance(int $timestamp, int $toleranceSeconds, ?int $now = null): bool
    {
        if ($toleranceSeconds < 0) {
            throw new Exception\InvalidArgumentException('The tolerance must be zero or more seconds.');
        }

        return abs(($now ?? time()) - $timestamp) <= $toleranceSeconds;
    }

    /**
     * Decodes the raw request body (`file_get_contents('php://input')`).
     *
     * @return array<string, mixed>
     *
     * @throws WebhookException when the body is not a JSON object
     */
    public static function decodePayload(string $rawBody): array
    {
        try {
            $payload = json_decode($rawBody, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new WebhookException('The webhook body is not valid JSON: ' . $e->getMessage());
        }
        if (!\is_array($payload) || ($payload !== [] && array_is_list($payload))) {
            throw new WebhookException('The webhook body is not a JSON object.');
        }

        /** @var array<string, mixed> $payload */
        return $payload;
    }

    /**
     * The `content_notice` of a decoded `job_completed` event, null on every
     * event that does not carry one.
     *
     * @param array<string, mixed> $payload
     */
    public static function contentNotice(array $payload): ?ContentNotice
    {
        $notice = Data::object($payload, 'content_notice');

        return $notice === null ? null : ContentNotice::fromArray($notice);
    }
}
