<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Support;

use TornadoApi\Client;

/**
 * Builds a client wired to a MockTransport and a FakeClock. The using class
 * defines the API_KEY constant (traits cannot hold constants before PHP 8.2).
 */
trait ClientFactory
{
    private MockTransport $transport;
    private FakeClock $clock;

    private function client(int $maxRetries = 3, bool $retryJobCreationOnServerError = false, float $maxRetryDelay = 30.0): Client
    {
        $this->transport = new MockTransport();
        $this->clock = new FakeClock();

        return new Client(
            self::API_KEY,
            baseUrl: 'https://api.example.test',
            maxRetries: $maxRetries,
            maxRetryDelay: $maxRetryDelay,
            retryJobCreationOnServerError: $retryJobCreationOnServerError,
            transport: $this->transport,
            clock: $this->clock,
        );
    }
}
