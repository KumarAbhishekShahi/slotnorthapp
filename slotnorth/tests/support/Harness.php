<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use RuntimeException;
use Throwable;

final class Failure extends RuntimeException
{
}

final class NotRun extends RuntimeException
{
}

final class Harness
{
    /** @var list<array{id: string, title: string, work: callable}> */
    private static array $tests = [];

    public static int $checks = 0;

    public static function add(string $id, string $title, callable $work): void
    {
        self::$tests[] = ['id' => $id, 'title' => $title, 'work' => $work];
    }

    public static function run(string $filter): int
    {
        $count = ['pass' => 0, 'FAIL' => 0, 'not run' => 0];
        foreach (self::$tests as $test) {
            if ($filter !== '' && !str_starts_with($test['id'], $filter)) {
                continue;
            }
            $why = '';
            try {
                ($test['work'])();
                $result = 'pass';
            } catch (NotRun $reason) {
                $result = 'not run';
                $why = $reason->getMessage();
            } catch (Throwable $error) {
                $result = 'FAIL';
                $why = $error::class . ': ' . $error->getMessage() . ' (' . basename($error->getFile()) . ':' . $error->getLine() . ')';
                foreach ($error->getTrace() as $frame) {
                    if (str_ends_with($frame['file'] ?? '', 'Test.php')) {
                        $why .= ' at ' . basename($frame['file']) . ':' . $frame['line'];
                        break;
                    }
                }
            }
            $count[$result]++;
            printf("%-8s %-9s %s\n", $result, $test['id'], $test['title']);
            if ($why !== '') {
                echo '         ' . $why . "\n";
            }
        }
        printf("\n%d passed, %d failed, %d not run, %d checks, PHP %s\n", $count['pass'], $count['FAIL'], $count['not run'], self::$checks, PHP_VERSION);

        return $count['FAIL'] === 0 && $count['pass'] > 0 ? 0 : 1;
    }
}

function test(string $id, string $title, callable $work): void
{
    Harness::add($id, $title, $work);
}

function same(mixed $expected, mixed $actual, string $what = ''): void
{
    Harness::$checks++;
    if ($expected !== $actual) {
        throw new Failure(trim($what . ' expected ' . var_export($expected, true) . ', got ' . mb_substr(var_export($actual, true), 0, 300)));
    }
}

function ok(bool $condition, string $what): void
{
    Harness::$checks++;
    if (!$condition) {
        throw new Failure('Not true: ' . $what);
    }
}

function contains(string $needle, string $text): void
{
    ok(str_contains($text, $needle), 'text contains ' . $needle);
}

function lacks(string $needle, string $text): void
{
    ok(!str_contains($text, $needle), 'text does not contain ' . $needle);
}

/** @param class-string<Throwable> $class */
function throws(string $class, callable $work): void
{
    Harness::$checks++;
    try {
        $work();
    } catch (Throwable $error) {
        if ($error instanceof $class) {
            return;
        }
        throw $error;
    }
    throw new Failure('Expected ' . $class);
}
