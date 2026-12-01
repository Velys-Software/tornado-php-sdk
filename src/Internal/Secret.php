<?php

declare(strict_types=1);

namespace TornadoApi\Internal;

/**
 * Holds a sensitive string (API key, storage credential, cookies, request body)
 * so that it never shows up in var_dump(), print_r(), var_export(), json_encode()
 * or serialize() output.
 *
 * The value lives inside a closure: closures expose no properties to
 * var_export() or json_encode(), and __debugInfo() covers var_dump()/print_r().
 *
 * @internal
 */
final class Secret
{
    private const REDACTED = '[redacted]';

    private \Closure $reveal;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $this->reveal = static fn (): string => $value;
    }

    public function reveal(): string
    {
        return ($this->reveal)();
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
