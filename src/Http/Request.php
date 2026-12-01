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

    /**
     * @param array<string, string> $headers headers other than the API key
     */
    public function __construct(
        private readonly string $method,
        private readonly string $url,
        private readonly array $headers,
        private readonly Secret $apiKey,
        #[\SensitiveParameter] ?string $body = null,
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
