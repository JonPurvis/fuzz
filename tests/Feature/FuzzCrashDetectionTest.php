<?php

declare(strict_types=1);

use Fuzz\Exceptions\FuzzCrashException;
use Fuzz\FuzzCall;
use Fuzz\ValueObjects\FuzzResult;
use Tests\Fixtures\MisbehavingTarget;
use Tests\Fixtures\SafeEcho;

use function Fuzz\fuzz;

/**
 * @param  array{0: string, 1: string}|null  $dirs
 */
function smallFuzz(Closure $target, ?array $dirs = null): FuzzCall
{
    [$library, $crashes] = $dirs ?? fuzzScratchDirs('fuzz-detection');

    return fuzz($target)
        ->runs(10)
        ->maxLen(8)
        ->seed(['abc'])
        ->libraryDir($library)
        ->crashDir($crashes);
}

it('ignores crash files left behind by an earlier run', function (bool $saveCrashes): void {
    $dirs = fuzzScratchDirs('fuzz-stale');

    expect(fn (): FuzzResult => smallFuzz(MisbehavingTarget::alwaysCrashes(...), $dirs)->run())
        ->toThrow(FuzzCrashException::class);

    $saved = glob($dirs[1].'/crash-*.txt');
    expect($saved)->toHaveCount(1);

    $result = smallFuzz(SafeEcho::handle(...), $dirs)->saveCrashes($saveCrashes)->run();

    expect($result->ok())->toBeTrue()
        ->and(glob($dirs[1].'/crash-*.txt'))->toBe($saved);
})->with([true, false]);

it('treats a failed assertion as a crash', function (): void {
    expect(fn (): FuzzResult => smallFuzz(MisbehavingTarget::failsAssertion(...))->run())
        ->toThrow(FuzzCrashException::class, 'Invariant broken.');
});

it('does not treat a passing negated expectation as a crash', function (): void {
    expect(smallFuzz(MisbehavingTarget::passesNegatedExpectation(...))->run()->ok())->toBeTrue();
});

it('does not treat a skipped input as a crash', function (): void {
    expect(smallFuzz(MisbehavingTarget::skipsInput(...))->run()->ok())->toBeTrue();
});

it('does not mistake target output for a crash', function (): void {
    expect(smallFuzz(MisbehavingTarget::printsCrash(...))->run()->ok())->toBeTrue();
});

it('accepts seeds that are not valid UTF-8', function (): void {
    expect(smallFuzz(SafeEcho::handle(...))->seed(["\xFF\xFE"])->run()->ok())->toBeTrue();
});

it('reports crashes whose message is not valid UTF-8', function (): void {
    expect(fn (): FuzzResult => smallFuzz(MisbehavingTarget::throwsBinaryMessage(...))->run())
        ->toThrow(FuzzCrashException::class, 'Unexpected byte');
});

it('reports the payload when empty input crashes', function (): void {
    expect(fn (): FuzzResult => smallFuzz(MisbehavingTarget::crashesOnEmptyInput(...))->seed([''])->run())
        ->toThrow(FuzzCrashException::class, 'Payload (0 bytes)');
});

it('reports fatal errors as crashes with their payload', function (): void {
    expect(fn (): FuzzResult => smallFuzz(MisbehavingTarget::exhaustsMemory(...))->run())
        ->toThrow(function (FuzzCrashException $exception): void {
            expect($exception->getMessage())->toContain('Allowed memory size')
                ->toContain('Payload (3 bytes)')
                ->toContain('Crash saved:');
        });
});

it('reports the input when the target ends the process', function (): void {
    expect(fn (): FuzzResult => smallFuzz(MisbehavingTarget::callsExit(...))->run())
        ->toThrow(function (FuzzCrashException $exception): void {
            expect($exception->getMessage())->toContain('exit()')
                ->toContain('Payload (3 bytes)')
                ->toContain('Crash saved:');
        });
});

it('reports the input when the target throws a ParseError', function (): void {
    expect(fn (): FuzzResult => smallFuzz(MisbehavingTarget::throwsParseError(...))->run())
        ->toThrow(function (FuzzCrashException $exception): void {
            expect($exception->getMessage())->toContain('ParseError')
                ->toContain('Payload (3 bytes)');
        });
});

it('stops a target that never finishes and reports the input', function (string $method): void {
    $target = Closure::fromCallable([MisbehavingTarget::class, $method]);

    expect(fn (): FuzzResult => smallFuzz($target)->timeout(1)->run())
        ->toThrow(function (FuzzCrashException $exception): void {
            expect($exception->getMessage())->toContain('Timeout of 1 seconds exceeded')
                ->toContain('Payload (3 bytes)')
                ->toContain('Crash saved:');
        });
})->with(['neverFinishes', 'neverFinishesAndIgnoresTimeouts']);

it('does not treat deprecations as crashes', function (): void {
    expect(smallFuzz(MisbehavingTarget::triggersDeprecation(...))->run()->ok())->toBeTrue();
});

it('treats warnings as crashes', function (): void {
    expect(fn (): FuzzResult => smallFuzz(MisbehavingTarget::triggersWarning(...))->run())
        ->toThrow(function (FuzzCrashException $exception): void {
            expect($exception->getMessage())->toContain('Something is wrong.')
                ->toContain('trigger_error')
                ->not->toContain('FuzzWorker')
                ->not->toContain('php-fuzzer');
        });
});

it('leaves its own frames out of the stack trace', function (): void {
    expect(fn (): FuzzResult => smallFuzz(MisbehavingTarget::crashesWithPreviousException(...))->run())
        ->toThrow(function (FuzzCrashException $exception): void {
            expect($exception->getMessage())->toContain('Outer.')
                ->toContain('Always crashes.')
                ->toContain('MisbehavingTarget::alwaysCrashes()')
                ->not->toContain('TargetRecorder')
                ->not->toContain('php-fuzzer');
        });
});

it('accepts inline dictionary words containing control characters', function (): void {
    expect(smallFuzz(SafeEcho::handle(...))->withDictionary(["\r\n", "\0", '"', '\\'])->run()->ok())->toBeTrue();
});
