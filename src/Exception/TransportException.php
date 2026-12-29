<?php

declare(strict_types=1);

namespace TornadoApi\Exception;

/**
 * No complete HTTP response was received: DNS failure, refused connection, TLS
 * error, timeout, cut response, or an error raised by a PSR-18 client.
 */
class TransportException extends \RuntimeException implements ExceptionInterface
{
    private const CURLE_COULDNT_RESOLVE_PROXY = 5;
    private const CURLE_COULDNT_RESOLVE_HOST = 6;
    private const CURLE_COULDNT_CONNECT = 7;
    private const CURLE_OPERATION_TIMEDOUT = 28;

    public function __construct(
        string $message,
        private readonly bool $timeout = false,
        private readonly bool $connectionFailed = false,
        int $code = 0,
        private readonly ?int $responseStatus = null,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @param bool     $requestStarted false when curl timed out before it could send anything
     * @param int|null $responseStatus HTTP status received before the error
     */
    public static function fromCurl(int $errno, string $error, string $method, string $url, bool $requestStarted = true, ?int $responseStatus = null): self
    {
        $detail = $error !== '' ? $error : 'unknown error';

        return new self(
            sprintf('Network error on %s %s: %s (curl error %d)', $method, $url, $detail, $errno),
            $errno === self::CURLE_OPERATION_TIMEDOUT,
            \in_array($errno, [self::CURLE_COULDNT_RESOLVE_PROXY, self::CURLE_COULDNT_RESOLVE_HOST, self::CURLE_COULDNT_CONNECT], true)
                || ($errno === self::CURLE_OPERATION_TIMEDOUT && !$requestStarted),
            $errno,
            $responseStatus,
        );
    }

    /**
     * True when the request hit the configured timeout.
     */
    public function isTimeout(): bool
    {
        return $this->timeout;
    }

    /**
     * True when no connection could be opened (DNS or connect failure or timeout): the
     * request was certainly not received by the API.
     */
    public function isConnectionFailure(): bool
    {
        return $this->connectionFailed;
    }

    /**
     * HTTP status of the response when it was cut after its status line, null
     * when none arrived or when the PSR-18 client did not report it.
     */
    public function getResponseStatus(): ?int
    {
        return $this->responseStatus;
    }
}
