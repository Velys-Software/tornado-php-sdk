<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

use TornadoApi\Http\Response;

/**
 * The API answered with an HTTP error status (4xx or 5xx).
 *
 * The documented error body is JSON with an `error` field (a stable code such
 * as `rate_limit_exceeded`, or a sentence) and sometimes a `message` field.
 * Some rejections have an empty or plain-text body: {@see getRawBody()} keeps it.
 */
class ApiException extends \RuntimeException implements ExceptionInterface
{
    private const MAX_DETAIL_LENGTH = 300;

    public function __construct(
        string $message,
        private readonly int $statusCode,
        private readonly string $method,
        private readonly string $path,
        private readonly ?string $errorCode = null,
        private readonly ?string $apiMessage = null,
        private readonly mixed $body = null,
        private readonly string $rawBody = '',
        private readonly ?float $retryAfter = null,
    ) {
        parent::__construct($message, $statusCode);
    }

    /**
     * Builds the exception subclass that matches the HTTP status.
     *
     * @param float $now current Unix time, used to read a `Retry-After` HTTP date
     */
    public static function fromResponse(Response $response, string $method, string $path, float $now): self
    {
        $status = $response->status;
        $decoded = null;
        $trimmed = trim($response->body);
        if ($trimmed !== '') {
            try {
                $decoded = json_decode($trimmed, true, 512, \JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $decoded = null;
            }
        }

        $errorCode = null;
        $apiMessage = null;
        if (\is_array($decoded)) {
            $errorCode = isset($decoded['error']) && \is_string($decoded['error']) ? $decoded['error'] : null;
            $apiMessage = isset($decoded['message']) && \is_string($decoded['message']) ? $decoded['message'] : null;
        }

        if ($errorCode !== null && $apiMessage !== null && $apiMessage !== $errorCode) {
            $detail = $errorCode . ': ' . $apiMessage;
        } elseif ($errorCode !== null || $apiMessage !== null) {
            $detail = (string) ($errorCode ?? $apiMessage);
        } elseif (!\is_array($decoded) && $trimmed !== '' && $trimmed !== 'null') {
            $detail = $trimmed;
        } else {
            $detail = '';
        }
        $detail = preg_replace('/\s+/', ' ', $detail) ?? $detail;
        if (\strlen($detail) > self::MAX_DETAIL_LENGTH) {
            // Do not cut a multi-byte character: json_encode() would refuse the message.
            for ($end = self::MAX_DETAIL_LENGTH; $end > 0 && (\ord($detail[$end]) & 0xC0) === 0x80; --$end);
            $detail = substr($detail, 0, $end) . '...';
        }

        $message = sprintf('Tornado API returned HTTP %d for %s %s', $status, $method, $path)
            . ($detail !== '' ? ': ' . $detail : '');

        $retryAfter = self::parseRetryAfter($response->header('Retry-After'), $now);
        if ($retryAfter === null && \is_array($decoded)
            && isset($decoded['retry_after']) && (\is_int($decoded['retry_after']) || \is_float($decoded['retry_after']))
            && $decoded['retry_after'] >= 0) {
            $retryAfter = (float) $decoded['retry_after'];
        }

        $class = match (true) {
            \in_array($status, [400, 413, 415, 422], true) => InvalidRequestException::class,
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionDeniedException::class,
            $status === 404 => NotFoundException::class,
            $status === 409 => ConflictException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            default => self::class,
        };

        return new $class($message, $status, $method, $path, $errorCode, $apiMessage, $decoded, $response->body, $retryAfter);
    }

    /**
     * Reads a `Retry-After` header: delay in seconds, or an HTTP date.
     */
    public static function parseRetryAfter(?string $value, float $now): ?float
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (is_numeric($value)) {
            $seconds = (float) $value;

            return $seconds >= 0 ? $seconds : null;
        }
        // IMF-fixdate, for example "Thu, 01 Jan 2026 00:00:30 GMT" (not DATE_RFC7231, deprecated in PHP 8.5).
        $date = \DateTimeImmutable::createFromFormat('D, d M Y H:i:s \G\M\T', $value, new \DateTimeZone('UTC'));
        if ($date === false) {
            return null;
        }

        return max(0.0, (float) $date->getTimestamp() - $now);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * The `error` field of the JSON body: a stable code (`invalid_api_key`,
     * `rate_limit_exceeded`, `budget_paused`...) or a human-readable sentence.
     */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * The `message` field of the JSON body, when present.
     */
    public function getApiMessage(): ?string
    {
        return $this->apiMessage;
    }

    /**
     * The decoded JSON body (array, or null when the body was empty, `null` or not JSON).
     */
    public function getBody(): mixed
    {
        return $this->body;
    }

    public function getRawBody(): string
    {
        return $this->rawBody;
    }

    /**
     * Seconds to wait before retrying, from the `Retry-After` header or the
     * `retry_after` body field, when the API sent one.
     */
    public function getRetryAfter(): ?float
    {
        return $this->retryAfter;
    }
}
