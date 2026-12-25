<?php

/*
 * Keep-alive HTTP server for the connection reuse tests: it answers the first
 * request of each connection, then reads the next one and either answers it too
 * (/is-short), never answers it (path containing "hang") or closes the
 * connection without a response. The body of the answer is cut when the request
 * contains "cut", and never ends when it contains "stall". Prints its port,
 * then one "connection METHOD path" line per request received.
 */

declare(strict_types=1);

$server = stream_socket_server('tcp://127.0.0.1:0');
$name = (string) stream_socket_get_name($server, false);
echo substr($name, (int) strrpos($name, ':') + 1), "\n";

$connections = [];
$answered = [];
$numbers = [];
while (true) {
    $read = [$server, ...$connections];
    $write = $except = null;
    if (stream_select($read, $write, $except, 30) === 0) {
        exit(1);
    }
    foreach ($read as $stream) {
        if ($stream === $server) {
            $connection = stream_socket_accept($server);
            $connections[(int) $connection] = $connection;
            $numbers[(int) $connection] = count($numbers) + 1;
            continue;
        }
        $id = (int) $stream;
        $line = fgets($stream);
        if ($line === false) {
            fclose($stream);
            unset($connections[$id], $answered[$id]);
            continue;
        }
        $length = 0;
        while (($header = trim((string) fgets($stream))) !== '') {
            if (stripos($header, 'content-length:') === 0) {
                $length = (int) substr($header, 15);
            }
        }
        $sent = $length > 0 ? stream_get_contents($stream, $length) : '';
        [$method, $path] = explode(' ', $line);
        echo $numbers[$id], ' ', $method, ' ', $path, "\n";
        if (!isset($answered[$id]) || $path === '/is-short') {
            $answered[$id] = true;
            $body = '{"job_id":"j1","client_name":"Test"}';
            $incomplete = preg_match('/cut|stall/', $path . $sent) === 1;
            fwrite($stream, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: " . (strlen($body) + ($incomplete ? 1 : 0)) . "\r\n\r\n" . $body);
            if (str_contains($path . $sent, 'cut')) {
                fclose($stream);
                unset($connections[$id], $answered[$id]);
            }
        } elseif (!str_contains($path, 'hang')) {
            fclose($stream);
            unset($connections[$id], $answered[$id]);
        }
    }
}
