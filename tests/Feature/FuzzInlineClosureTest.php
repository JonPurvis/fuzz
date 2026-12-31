<?php

declare(strict_types=1);

use Fuzz\Exceptions\FuzzCrashException;
use Fuzz\Exceptions\FuzzException;
use Fuzz\FuzzCall;
use Fuzz\ValueObjects\FuzzResult;
use Laravel\SerializableClosure\SerializableClosure;
use Tests\Fixtures\Slugger;

use function Fuzz\fuzz;

function inlineFuzz(Closure $target): FuzzCall
{
    [$library, $crashes] = fuzzScratchDirs('fuzz-inline');

    return fuzz($target)->runs(10)->maxLen(8)->seed(['a b'])->libraryDir($library)->crashDir($crashes);
}

it('runs a closure written inside a test', function (): void {
    $result = inlineFuzz(function (string $input): void {
        expect(Slugger::make($input))->not->toContain(' ');
    })->run();

    expect($result->ok())->toBeTrue();
});

it('runs a static closure written inside a test', function (): void {
    $result = inlineFuzz(static function (string $input): void {
        Slugger::make($input);
    })->run();

    expect($result->ok())->toBeTrue();
});

it('runs an arrow function that uses a variable from the test', function (): void {
    $suffix = '!';

    $result = inlineFuzz(
        fn (string $input): string => Slugger::make($input.$suffix),
    )->run();

    expect($result->ok())->toBeTrue();
});

it('runs a closure that uses another closure from the test', function (): void {
    $slug = fn (string $input): string => Slugger::make($input);

    $result = inlineFuzz(function (string $input) use ($slug): void {
        $slug($input);
    })->run();

    expect($result->ok())->toBeTrue();
});

it('reports crashes in a closure written inside a test', function (): void {
    $call = inlineFuzz(function (string $input): never {
        throw new Error('Inline crash.');
    });

    expect(fn (): FuzzResult => $call->run())->toThrow(FuzzCrashException::class, 'Inline crash.');
});

it('explains that a target cannot use $this', function (): void {
    $call = inlineFuzz(function (string $input): void {
        $this->assertNotEmpty($input);
    });

    expect(fn (): FuzzResult => $call->run())->toThrow(FuzzException::class, 'must not use $this');
});

it('runs when the app signs serialized closures', function (): void {
    $slug = fn (string $input): string => Slugger::make($input);

    SerializableClosure::setSecretKey('app-key');

    try {
        $result = inlineFuzz(function (string $input) use ($slug): void {
            $slug($input);
        })->run();
    } finally {
        SerializableClosure::setSecretKey(null);
    }

    expect($result->ok())->toBeTrue();
});
