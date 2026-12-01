<?php

declare(strict_types=1);

namespace TornadoApi;

/**
 * Parsed `X-Tornado-Signature` header of a media-job webhook:
 * `t=<unix-seconds>,v1=<hex-hmac>`.
 */
final class WebhookSignature
{
    /**
     * @param list<string> $v1 every `v1` value of the header, lower-cased
     */
    public function __construct(
        public readonly int $timestamp,
        public readonly array $v1,
    ) {
    }
}
