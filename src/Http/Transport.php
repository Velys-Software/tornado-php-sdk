<?php

declare(strict_types=1);

namespace TornadoApi\Http;

use TornadoApi\Exception\TransportException;

/**
 * Sends one HTTP request and returns the response, whatever its status code.
 *
 * Implementations must not follow redirects (the API key would travel to the
 * redirect target) and must throw {@see TransportException} when no complete
 * HTTP response was received, with its status code if one had arrived. Retries
 * are handled by the client, not here: see {@see Request::isIdempotent()}. A
 * request with a {@see Request::maxDuration()} should end within that time.
 */
interface Transport
{
    /**
     * @throws TransportException
     */
    public function send(Request $request): Response;
}
