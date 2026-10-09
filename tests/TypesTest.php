<?php

declare(strict_types=1);

namespace Lekkin\Sdk\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The generated methods are only as typed as their PHPDoc shapes. Run PHPStan
 * over tests/types/misuse.php and check it flags exactly the lines marked ERROR.
 */
final class TypesTest extends TestCase
{
    public function testTheGeneratedShapesCatchMisuse(): void
    {
        $root = dirname(__DIR__);
        $fixture = __DIR__ . '/types/misuse.php';
        $cmd = sprintf(
            '%s %s analyse --no-progress --level 8 --error-format=json --autoload-file %s --memory-limit=1G %s 2>/dev/null',
            escapeshellarg(PHP_BINARY),
            escapeshellarg("$root/vendor/bin/phpstan"),
            escapeshellarg("$root/vendor/autoload.php"),
            escapeshellarg($fixture),
        );
        $result = json_decode((string) shell_exec($cmd), true);
        self::assertIsArray($result, 'PHPStan did not produce JSON');

        $flagged = [];
        foreach ($result['files'] ?? [] as $file) {
            foreach ($file['messages'] as $message) {
                $flagged[] = $message['line'];
            }
        }
        sort($flagged);

        $expected = [];
        foreach (file($fixture) ?: [] as $i => $line) {
            if (str_contains($line, '// ERROR')) {
                $expected[] = $i + 1;
            }
        }

        self::assertNotSame([], $expected);
        self::assertSame($expected, array_values(array_unique($flagged)));
    }
}
