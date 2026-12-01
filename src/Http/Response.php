<?php

declare(strict_types=1);

namespace TornadoApi\Http;

/**
 * An HTTP response as returned by a {@see Transport}.
 */
final class Response
{
    /** @var array<string, list<string>> header values keyed by lower-case name */
    private array $headers = [];

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(
        public readonly int $status,
        array $headers = [],
        public readonly string $body = '',
    ) {
        foreach ($headers as $name => $value) {
            $key = strtolower((string) $name);
            foreach ((array) $value as $item) {
                $this->headers[$key][] = (string) $item;
            }
        }
    }

    /**
     * First value of a header, case-insensitive, or null when absent.
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    /**
     * @return array<string, list<string>>
     */
    public function headers(): array
    {
        return $this->headers;
    }
}
