<?php

declare(strict_types=1);

namespace TornadoApi\Http;

use TornadoApi\Exception\InvalidArgumentException;
use TornadoApi\Exception\LogicException;
use TornadoApi\Exception\TransportException;

/**
 * Default transport, built on the curl extension. It reuses one curl handle
 * so that consecutive requests share the same connection, except those that
 * must not be sent twice.
 */
final class CurlTransport implements Transport
{
    private ?\CurlHandle $handle = null;

    /**
     * @param float $timeout        maximum duration of one HTTP request, in seconds
     * @param float $connectTimeout maximum duration of the connection phase, in seconds
     */
    public function __construct(
        private readonly float $timeout = 60.0,
        private readonly float $connectTimeout = 10.0,
    ) {
        if (!\extension_loaded('curl')) {
            throw new LogicException('The curl extension is required by CurlTransport. Install ext-curl or pass a Psr18Transport to the client.');
        }
        if (!($timeout > 0) || !($connectTimeout > 0)) {
            throw new InvalidArgumentException('Timeouts must be greater than zero.');
        }
    }

    public function send(Request $request): Response
    {
        if ($this->handle === null) {
            $handle = curl_init();
            if ($handle === false) {
                throw new TransportException('Unable to initialise a curl handle.');
            }
            $this->handle = $handle;
        }
        $handle = $this->handle;
        curl_reset($handle);

        /** @var array<string, list<string>> $headers */
        $headers = [];
        $headerLines = [];
        foreach ($request->headers() as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }
        // Disable "Expect: 100-continue" on large bodies.
        $headerLines[] = 'Expect:';

        $options = [
            \CURLOPT_URL => $request->url(),
            \CURLOPT_CUSTOMREQUEST => $request->method(),
            \CURLOPT_HTTPHEADER => $headerLines,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_TIMEOUT_MS => (int) ceil(min($this->timeout, $request->maxDuration() ?? \INF) * 1000),
            \CURLOPT_CONNECTTIMEOUT_MS => (int) ceil($this->connectTimeout * 1000),
            \CURLOPT_NOSIGNAL => true,
            // When a reused connection drops, curl silently sends the request again,
            // whatever its method.
            \CURLOPT_FRESH_CONNECT => !$request->isIdempotent(),
            \CURLOPT_ENCODING => '',
            \CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                $trimmed = trim($line);
                if (str_starts_with($trimmed, 'HTTP/')) {
                    // A new status line (for example after "100 Continue"): start over.
                    $headers = [];
                } elseif (str_contains($trimmed, ':')) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $headers[strtolower(trim($name))][] = trim($value);
                }

                return \strlen($line);
            },
        ];
        $body = $request->body();
        if ($body !== null) {
            $options[\CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($handle, $options);

        $result = curl_exec($handle);
        if (!\is_string($result)) {
            $requestStarted = curl_getinfo($handle, \CURLINFO_PRETRANSFER_TIME) > 0 || curl_getinfo($handle, \CURLINFO_REQUEST_SIZE) > 0;
            $status = (int) curl_getinfo($handle, \CURLINFO_RESPONSE_CODE);
            throw TransportException::fromCurl(curl_errno($handle), curl_error($handle), $request->method(), $request->url(), $requestStarted, $status ?: null);
        }

        return new Response((int) curl_getinfo($handle, \CURLINFO_RESPONSE_CODE), $headers, $result);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['timeout' => $this->timeout, 'connectTimeout' => $this->connectTimeout];
    }
}
