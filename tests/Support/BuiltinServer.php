<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Support;

/**
 * Runs tests/Server/router.php with PHP's built-in web server, on a free
 * local port, for the duration of the test run.
 */
final class BuiltinServer
{
    /** @var resource|null */
    private static $process = null;
    private static int $port = 0;
    private static string $stateDir = '';

    public static function start(): void
    {
        if (self::$process !== null) {
            return;
        }

        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new \RuntimeException("Cannot reserve a local port: $error");
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        self::$port = (int) substr($name, strrpos($name, ':') + 1);

        self::$stateDir = sys_get_temp_dir() . '/tornado-php-sdk-tests-' . bin2hex(random_bytes(6));
        mkdir(self::$stateDir, 0700, true);

        $command = [\PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/../Server/router.php'];
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', self::$stateDir . '/server.log', 'w']],
            $pipes,
            null,
            ['TORNADO_TEST_STATE_DIR' => self::$stateDir],
        );
        if (!\is_resource($process)) {
            throw new \RuntimeException('Cannot start the PHP built-in server.');
        }
        self::$process = $process;
        register_shutdown_function([self::class, 'stop']);

        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $connection = @fsockopen('127.0.0.1', self::$port, $errno, $error, 0.2);
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(50_000);
        }
        self::stop();
        throw new \RuntimeException('The PHP built-in server did not start.');
    }

    public static function stop(): void
    {
        if (self::$process !== null) {
            proc_terminate(self::$process);
            proc_close(self::$process);
            self::$process = null;
        }
        if (self::$stateDir !== '' && is_dir(self::$stateDir)) {
            foreach (glob(self::$stateDir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir(self::$stateDir);
            self::$stateDir = '';
        }
    }

    public static function baseUrl(): string
    {
        return 'http://127.0.0.1:' . self::$port;
    }

    /**
     * Forgets recorded requests and scenario counters.
     */
    public static function reset(): void
    {
        // No GLOB_BRACE: it does not exist on musl-based systems such as Alpine.
        $files = array_merge(glob(self::$stateDir . '/requests.jsonl') ?: [], glob(self::$stateDir . '/counter-*') ?: []);
        foreach ($files as $file) {
            unlink($file);
        }
    }

    /**
     * @return list<array{method: string, path: string, query: string, headers: array<string, string>, body: string}>
     */
    public static function requests(): array
    {
        $file = self::$stateDir . '/requests.jsonl';
        if (!is_file($file)) {
            return [];
        }
        $requests = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $requests[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        }

        return $requests;
    }

    /**
     * A local port with nothing listening on it.
     */
    public static function closedPort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new \RuntimeException("Cannot reserve a local port: $error");
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }
}
