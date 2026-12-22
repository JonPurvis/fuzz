<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use PHPUnit\Framework\Assert;

/**
 * Targets that crash, or appear to crash, in ways that are awkward to detect.
 */
final class MisbehavingTarget
{
    public static function alwaysCrashes(): never
    {
        throw new \Error('Always crashes.');
    }

    public static function crashesOnEmptyInput(string $input): void
    {
        if ($input === '') {
            throw new \Error('Empty input.');
        }
    }

    public static function failsAssertion(): never
    {
        Assert::fail('Invariant broken.');
    }

    public static function passesNegatedExpectation(string $input): void
    {
        expect($input)->not->toContain('a string longer than any input');
    }

    public static function skipsInput(): never
    {
        Assert::markTestSkipped('Not interested in this input.');
    }

    public static function triggersDeprecation(): void
    {
        // Frameworks often turn full error reporting back on when they boot.
        error_reporting(E_ALL);
        trigger_error('Old API.', E_USER_DEPRECATED);
    }

    public static function triggersWarning(): void
    {
        trigger_error('Something is wrong.', E_USER_WARNING);
    }

    public static function crashesWithPreviousException(): never
    {
        try {
            self::alwaysCrashes();
        } catch (\Error $error) {
            throw new \Error('Outer.', 0, $error);
        }
    }

    public static function printsCrash(): void
    {
        echo "CRASH in progress!\n";
    }

    public static function throwsBinaryMessage(): never
    {
        throw new \Error("Unexpected byte \xFF.");
    }

    public static function neverFinishes(): never
    {
        while (true) {
            usleep(10_000);
        }
    }

    public static function neverFinishesAndIgnoresTimeouts(): never
    {
        while (true) {
            try {
                self::neverFinishes();
            } catch (\Throwable) {
                // Swallow the timeout and carry on.
            }
        }
    }

    public static function alwaysThrowsException(): never
    {
        throw new \RuntimeException('Not set up.');
    }

    public static function alwaysThrowsDifferentExceptions(string $input): never
    {
        throw strlen($input) > 2 ? new \RuntimeException('Too long.') : new \LengthException('Too short.');
    }

    public static function callsExit(): never
    {
        exit(0);
    }

    public static function throwsParseError(): void
    {
        eval('this is not PHP');
    }

    public static function exhaustsMemory(): void
    {
        ini_set('memory_limit', '32M');
        str_repeat('a', 64 * 1024 * 1024);
    }
}
