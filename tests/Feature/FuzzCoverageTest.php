<?php

declare(strict_types=1);

use Fuzz\Exceptions\FuzzCrashException;
use Fuzz\Exceptions\FuzzException;
use Fuzz\ValueObjects\FuzzResult;
use Tests\Fixtures\CrashOnEmpty;
use Tests\Fixtures\LongInputBranch;
use Tests\Fixtures\Slugger;

use function Fuzz\fuzz;

final class DefinedInTestFile
{
    public static function handle(string $input): void
    {
        Slugger::make($input);
    }
}

function coverageFuzz(Closure $target): FuzzResult
{
    [$library, $crashes] = fuzzScratchDirs('fuzz-coverage');

    return fuzz($target)->runs(10)->maxLen(8)->seed(['abc'])->libraryDir($library)->crashDir($crashes)->run();
}

it('tracks coverage inside a class method target', function (): void {
    expect(coverageFuzz(Slugger::make(...))->features)->toBeGreaterThan(0)
        ->and(coverageFuzz(Slugger::make(...))->features)->toBeGreaterThan(0);
});

it('tracks coverage in code that a closure calls', function (): void {
    $result = coverageFuzz(function (string $input): void {
        Slugger::make($input);
    });

    expect($result->features)->toBeGreaterThan(0);
});

it('explains that the worker must be able to autoload the class', function (): void {
    expect(fn (): FuzzResult => coverageFuzz(DefinedInTestFile::handle(...)))
        ->toThrow(FuzzException::class, 'Unable to load the fuzz target DefinedInTestFile::handle()');
});

it('points at the file and line of a class method that crashes', function (): void {
    expect(fn (): FuzzResult => coverageFuzz(CrashOnEmpty::headKey(...)))
        ->toThrow(FuzzCrashException::class, 'CrashOnEmpty.php:13');
});

it('ignores warnings from the fuzzer itself', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-overflow');

    // Mutating the largest 64-bit integer overflows it, which php-fuzzer doesn't
    // expect and PHP 8.5 warns about.
    $result = fuzz(LongInputBranch::shorten(...))
        ->seed(["\x7F".str_repeat("\xFF", 7)])
        ->runs(10000)
        ->maxLen(8)
        ->libraryDir($library)
        ->crashDir($crashes)
        ->run();

    expect($result->ok())->toBeTrue();
});
