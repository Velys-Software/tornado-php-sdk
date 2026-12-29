<?php

declare(strict_types=1);

namespace TornadoApi\Internal;

/**
 * Holds a sensitive string (API key, storage credential, cookies, request body)
 * so that it never shows up in var_dump(), print_r(), var_export(), json_encode()
 * or serialize() output.
 *
 * The value lives in a static map, out of reach of the tools that read private
 * properties or closure variables, such as dump() and dd() of symfony/var-dumper.
 *
 * @internal
 */
final class Secret
{
    private const REDACTED = '[redacted]';

    /** @var \WeakMap<object, string>|null */
    private static ?\WeakMap $values = null;
    private static int $count = 0;

    private object $key;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        // The number keeps two secrets from being equal with ==.
        $this->key = (object) ['id' => ++self::$count];
        self::$values ??= new \WeakMap();
        self::$values[$this->key] = $value;
    }

    public function reveal(): string
    {
        return self::$values[$this->key];
    }

    /**
     * @return array{value: string}
     */
    public function __debugInfo(): array
    {
        return ['value' => self::REDACTED];
    }

    /**
     * @return array<never>
     */
    public function __serialize(): array
    {
        throw new \LogicException('Tornado API secrets cannot be serialized.');
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('Tornado API secrets cannot be unserialized.');
    }
}
