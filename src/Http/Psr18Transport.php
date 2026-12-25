<?php

declare(strict_types=1);

namespace TornadoApi\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use TornadoApi\Exception\TransportException;

/**
 * Sends requests through any PSR-18 HTTP client (Guzzle, Symfony HttpClient,
 * Buzz...). Requires `psr/http-client` and PSR-17 factories.
 *
 * Timeouts, proxies and TLS settings are those of the PSR-18 client you pass:
 * configure them there. Make sure that client does not follow redirects
 * automatically, otherwise the `x-api-key` header could be sent to another host.
 */
final class Psr18Transport implements Transport
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {
    }

    public function send(Request $request): Response
    {
        $psrRequest = $this->requestFactory->createRequest($request->method(), $request->url());
        foreach ($request->headers() as $name => $value) {
            $psrRequest = $psrRequest->withHeader($name, $value);
        }
        $body = $request->body();
        if ($body !== null) {
            $psrRequest = $psrRequest->withBody($this->streamFactory->createStream($body));
        }

        try {
            $psrResponse = $this->client->sendRequest($psrRequest);
        } catch (ClientExceptionInterface $e) {
            // The original exception is deliberately not chained: PSR-18 request
            // exceptions carry the PSR-7 request, and therefore the API key.
            throw new TransportException(sprintf(
                'HTTP client error on %s %s (%s): %s',
                $request->method(),
                $request->url(),
                $e::class,
                $e->getMessage(),
            ));
        }

        try {
            $responseBody = (string) $psrResponse->getBody();
        } catch (\RuntimeException $e) {
            // Clients that stream the response raise network errors here.
            throw new TransportException(sprintf(
                'HTTP client error on %s %s (%s): %s',
                $request->method(),
                $request->url(),
                $e::class,
                $e->getMessage(),
            ));
        }

        $headers = [];
        foreach ($psrResponse->getHeaders() as $name => $values) {
            $headers[(string) $name] = array_values(array_map('strval', $values));
        }

        return new Response($psrResponse->getStatusCode(), $headers, $responseBody);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['client' => $this->client::class];
    }
}
