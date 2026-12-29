<?php

declare(strict_types=1);

namespace TornadoApi\Http;

use TornadoApi\Internal\Secret;

/**
 * An HTTP request built by the client and handed to a {@see Transport}.
 *
 * The API key and the body (which can carry storage credentials or cookies)
 * are kept out of var_dump(), print_r(), var_export() and serialize() output.
 */
final class Request
{
    public const API_KEY_HEADER = 'x-api-key';

    private ?Secret $body;
    private ?float $maxDuration = null;

    /**
     * @param array<string, string> $headers    headers other than the API key
     * @param bool                  $idempotent see {@see isIdempotent()}
     */
    public function __construct(
        private readonly string $method,
        private readonly string $url,
        private readonly array $headers,
        private readonly Secret $apiKey,
        #[\SensitiveParameter] ?string $body = null,
        private readonly bool $idempotent = true,
    ) {
        $this->body = $body === null ? null : new Secret($body);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function url(): string
    {
        return $this->url;
    }

    /**
     * All headers to send, including the API key.
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers + [self::API_KEY_HEADER => $this->apiKey->reveal()];
    }

    public function body(): ?string
    {
        return $this->body?->reveal();
    }

    /**
     * False when a second copy of the request could create a job twice or be
     * refused because the first copy was applied. A transport must then never
     * send it again on its own: only the client decides.
     */
    public function isIdempotent(): bool
    {
        return $this->idempotent;
    }

    /**
     * Longest time this request may take, in seconds, when it is shorter than the
     * timeout of the transport; null when only that timeout applies.
     */
    public function maxDuration(): ?float
    {
        return $this->maxDuration;
    }

    public function withMaxDuration(float $seconds): self
    {
        $request = clone $this;
        $request->maxDuration = $seconds;

        return $request;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'method' => $this->method,
            'url' => $this->url,
            'headers' => $this->headers + [self::API_KEY_HEADER => '[redacted]'],
            'body' => $this->body === null ? null : '[redacted]',
        ];
    }
}
