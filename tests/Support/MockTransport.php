<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Support;

use TornadoApi\Exception\TransportException;
use TornadoApi\Http\Request;
use TornadoApi\Http\Response;
use TornadoApi\Http\Transport;

/**
 * Transport that answers from a queue and records every request.
 */
final class MockTransport implements Transport
{
    /** @var list<Response|TransportException> */
    private array $queue = [];

    /** @var list<Request> */
    public array $requests = [];

    /**
     * @param array<string, string> $headers
     */
    public function json(int $status, mixed $body, array $headers = []): self
    {
        return $this->raw($status, json_encode($body, JSON_THROW_ON_ERROR), $headers + ['Content-Type' => 'application/json']);
    }

    /**
     * @param array<string, string> $headers
     */
    public function raw(int $status, string $body = '', array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers, $body);

        return $this;
    }

    public function fail(TransportException $exception): self
    {
        $this->queue[] = $exception;

        return $this;
    }

    public function send(Request $request): Response
    {
        $this->requests[] = $request;
        if ($this->queue === []) {
            throw new \LogicException(sprintf('No response queued for %s %s', $request->method(), $request->url()));
        }
        $next = array_shift($this->queue);
        if ($next instanceof TransportException) {
            throw $next;
        }

        return $next;
    }

    public function last(): Request
    {
        if ($this->requests === []) {
            throw new \LogicException('No request was sent.');
        }

        return $this->requests[array_key_last($this->requests)];
    }

    /**
     * @return array<string, mixed>
     */
    public function lastJson(): array
    {
        $body = $this->last()->body();
        if ($body === null) {
            throw new \LogicException('The last request has no body.');
        }

        return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }

    public function remaining(): int
    {
        return \count($this->queue);
    }
}
