<?php

declare(strict_types=1);

namespace TornadoApi\Tests\Support;

/**
 * Reads the README and runs its PHP examples.
 */
final class Readme
{
    public static function text(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../README.md');
    }

    /**
     * @return list<string>
     */
    public static function phpBlocks(): array
    {
        preg_match_all('/^```php\n(.*?)^```$/ms', self::text(), $matches);

        return $matches[1];
    }

    /**
     * The only PHP example that contains the given text.
     */
    public static function phpBlock(string $text): string
    {
        $blocks = array_values(array_filter(self::phpBlocks(), static fn (string $block): bool => str_contains($block, $text)));
        if (\count($blocks) !== 1) {
            throw new \LogicException(sprintf('%d README examples contain "%s".', \count($blocks), $text));
        }

        return $blocks[0];
    }

    /**
     * Runs an example and returns its variables. The client it reads from the
     * environment is replaced by the `tornado` variable: nothing reaches the API.
     *
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed>
     */
    public static function run(string $block, array $variables): array
    {
        $code = str_replace(
            ["<?php\nrequire 'vendor/autoload.php';\n", "new Client((string) getenv('TORNADO_API_KEY'))", "file_get_contents('php://input')"],
            ['', '$tornado', '$requestBody'],
            $block,
        );

        return (static function () use ($code, $variables): array {
            extract($variables);
            ob_start();
            try {
                eval($code);
            } finally {
                ob_end_clean();
            }

            return get_defined_vars();
        })();
    }
}
