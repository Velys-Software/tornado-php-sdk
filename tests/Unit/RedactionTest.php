<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TornadoApi\Client;
use TornadoApi\Exception\ApiException;
use TornadoApi\Exception\InvalidArgumentException;
use TornadoApi\Http\Request;
use TornadoApi\JobOptions;
use TornadoApi\Storage;
use TornadoApi\Tests\Support\FakeClock;
use TornadoApi\Tests\Support\MockTransport;

/**
 * The API key (and other credentials) must never appear in a dump, an export,
 * an exception message or a stack trace.
 */
final class RedactionTest extends TestCase
{
    private const KEY = 'sk_live_SUPERSECRET_0123456789';

    /**
     * Every way PHP code commonly turns an object into text.
     *
     * @return array<string, string>
     */
    private static function renderings(object $value): array
    {
        ob_start();
        var_dump($value);
        $varDump = (string) ob_get_clean();

        return [
            'var_dump' => $varDump,
            'print_r' => print_r($value, true),
            'var_export' => var_export($value, true),
            'json_encode' => (string) json_encode($value),
            'get_object_vars' => var_export(get_object_vars($value), true),
        ];
    }

    /**
     * What dump() and dd() of symfony/var-dumper show: private properties,
     * whatever __debugInfo() returns, and the variables captured by closures.
     */
    private static function deepDump(mixed $value): string
    {
        if ($value instanceof \Closure) {
            $value = (new \ReflectionFunction($value))->getStaticVariables();
        }
        if (\is_object($value)) {
            $value = (array) $value;
        }

        return \is_array($value) ? implode("\n", array_map(self::deepDump(...), $value)) : var_export($value, true);
    }

    private static function assertNoSecret(string $haystack, string ...$secrets): void
    {
        foreach ($secrets as $secret) {
            self::assertStringNotContainsString($secret, $haystack);
        }
    }

    public function testClientRenderingsHideTheKey(): void
    {
        $client = new Client(self::KEY, transport: new MockTransport(), clock: new FakeClock());

        foreach (self::renderings($client) as $name => $text) {
            self::assertNoSecret($text, self::KEY);
            self::assertNotSame('', $text, $name);
        }
        self::assertStringContainsString('[redacted]', print_r($client, true));
    }

    public function testClientCannotBeSerialized(): void
    {
        $client = new Client(self::KEY, transport: new MockTransport(), clock: new FakeClock());

        $this->expectException(\LogicException::class);
        serialize($client);
    }

    public function testRequestRenderingsHideKeyAndBody(): void
    {
        $transport = new MockTransport();
        $transport->json(201, ['job_id' => 'j1']);
        $client = new Client(self::KEY, transport: $transport, clock: new FakeClock());
        $client->createJob('https://www.youtube.com/watch?v=x', new JobOptions(
            cookies: 'COOKIE_SECRET_VALUE',
            storage: Storage::s3('https://s3.example.test', 'b', 'us-east-1', 'ACCESS_SECRET_VALUE', 'SECRET_SECRET_VALUE'),
        ));
        $request = $transport->last();
        self::assertInstanceOf(Request::class, $request);

        foreach (self::renderings($request) as $text) {
            self::assertNoSecret($text, self::KEY, 'COOKIE_SECRET_VALUE', 'ACCESS_SECRET_VALUE', 'SECRET_SECRET_VALUE');
        }
        // The transport still gets the real values.
        self::assertSame(self::KEY, $request->headers()['x-api-key']);
        self::assertStringContainsString('COOKIE_SECRET_VALUE', (string) $request->body());
    }

    public function testOptionsAndStorageRenderingsHideCredentials(): void
    {
        $storage = Storage::blob('account', 'container', 'ACCOUNT_KEY_SECRET', 'SAS_SECRET');
        $options = new JobOptions(format: 'mp4', storage: $storage, cookies: 'COOKIE_SECRET_VALUE');

        foreach ([$storage, $options] as $object) {
            foreach (self::renderings($object) as $text) {
                self::assertNoSecret($text, 'ACCOUNT_KEY_SECRET', 'SAS_SECRET', 'COOKIE_SECRET_VALUE');
            }
        }
        self::assertTrue($options->hasCookies());
        self::assertStringContainsString('[format] => mp4', print_r($options, true));
        self::assertStringContainsString('[cookies] => [redacted]', print_r($options, true));
        self::assertSame('ACCOUNT_KEY_SECRET', $storage->toArray()['account_key']);
    }

    public function testStorageCannotBeSerialized(): void
    {
        $this->expectException(\LogicException::class);
        serialize(Storage::gcs('p', 'b', '{"private_key":"x"}'));
    }

    public function testApiErrorsDoNotContainTheKey(): void
    {
        $transport = new MockTransport();
        $transport->json(401, ['error' => 'invalid_api_key', 'message' => 'This API key has been revoked']);
        $client = new Client(self::KEY, maxRetries: 0, transport: $transport, clock: new FakeClock());

        try {
            $client->getUsage();
            self::fail('An exception was expected.');
        } catch (ApiException $e) {
            self::assertNoSecret((string) $e, self::KEY);
            self::assertNoSecret(print_r($e->getTrace(), true), self::KEY);
            self::assertNoSecret(var_export($e->getBody(), true), self::KEY);
        }
    }

    public function testRequestBodyCredentialsStayOutOfErrorTraces(): void
    {
        $transport = new MockTransport();
        $transport->json(400, ['error' => 'Storage credentials validation failed: access denied']);
        $client = new Client(self::KEY, maxRetries: 0, transport: $transport, clock: new FakeClock());

        try {
            $client->createJob('https://www.youtube.com/watch?v=x', new JobOptions(
                cookies: 'COOKIE_SECRET_VALUE',
                storage: Storage::oss('https://oss.example.test', 'b', 'ID_SECRET_VALUE', 'KEY_SECRET_VALUE'),
            ));
            self::fail('An exception was expected.');
        } catch (ApiException $e) {
            $trace = print_r($e->getTrace(), true) . var_export($e->getTrace(), true) . $e;
            self::assertNoSecret($trace, self::KEY, 'COOKIE_SECRET_VALUE', 'ID_SECRET_VALUE', 'KEY_SECRET_VALUE');
        }
    }

    public function testOptionErrorsDoNotLeakCookiesInTraces(): void
    {
        try {
            /** @phpstan-ignore-next-line */
            new JobOptions(clips: ['00:10-00:20'], cookies: 'COOKIE_SECRET_VALUE');
            self::fail('An exception was expected.');
        } catch (InvalidArgumentException $e) {
            self::assertNoSecret(print_r($e->getTrace(), true) . $e, 'COOKIE_SECRET_VALUE');
        }
    }

    public function testConstructorErrorsDoNotLeakTheKeyInTraces(): void
    {
        self::assertSame('0', \ini_get('zend.exception_ignore_args'), 'Arguments must be captured for this test to mean anything.');

        try {
            new Client(self::KEY, baseUrl: 'ftp://example.test', transport: new MockTransport());
            self::fail('An exception was expected.');
        } catch (InvalidArgumentException $e) {
            self::assertNoSecret((string) $e, self::KEY);
            self::assertNoSecret(print_r($e->getTrace(), true), self::KEY);
        }
    }

    public function testInvalidKeysAreRejectedWithoutEchoingThem(): void
    {
        try {
            new Client("sk_live_bad\r\nX-Injected: yes", transport: new MockTransport());
            self::fail('An exception was expected.');
        } catch (InvalidArgumentException $e) {
            self::assertNoSecret((string) $e, 'sk_live_bad');
            self::assertNoSecret(print_r($e->getTrace(), true), 'sk_live_bad');
        }

        $this->expectException(InvalidArgumentException::class);
        new Client('   ', transport: new MockTransport());
    }

    public function testSurroundingWhitespaceIsTrimmed(): void
    {
        $transport = new MockTransport();
        $transport->json(200, ['client_name' => 'x']);
        $client = new Client("  sk_test_key\n", transport: $transport, clock: new FakeClock());

        $client->getUsage();

        self::assertSame('sk_test_key', $transport->last()->headers()['x-api-key']);
    }

    public function testDeepDumpersDoNotShowCredentials(): void
    {
        $transport = new MockTransport();
        $transport->json(201, ['job_id' => 'j1']);
        $client = new Client(self::KEY, transport: $transport, clock: new FakeClock());
        $options = new JobOptions(
            cookies: 'COOKIE_SECRET_VALUE',
            storage: Storage::s3('https://s3.example.test', 'bucket-name', 'us-east-1', 'ACCESS_SECRET_VALUE', 'SECRET_SECRET_VALUE'),
        );
        $client->createJob('https://www.youtube.com/watch?v=x', $options);

        $dump = self::deepDump([$client, $options, $transport->last()]);

        self::assertStringContainsString('bucket-name', $dump);
        self::assertNoSecret($dump, self::KEY, 'COOKIE_SECRET_VALUE', 'ACCESS_SECRET_VALUE', 'SECRET_SECRET_VALUE');
    }

    public function testStoragesWithDifferentCredentialsAreNotEqual(): void
    {
        $storage = Storage::blob('account', 'container', 'KEY_ONE');

        self::assertFalse($storage == Storage::blob('account', 'container', 'KEY_TWO'));
        self::assertSame($storage->toArray(), (clone $storage)->toArray());
    }
}
