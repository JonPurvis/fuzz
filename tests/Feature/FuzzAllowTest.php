<?php

declare(strict_types=1);

use Fuzz\Exceptions\FuzzCrashException;
use Fuzz\Exceptions\FuzzException;
use Tests\Fixtures\DomainExceptionThrower;
use Tests\Fixtures\InvalidPayloadException;
use Tests\Fixtures\MisbehavingTarget;

use function Fuzz\fuzz;

it('allows configured domain exceptions without treating them as crashes', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-allow');

    $result = fuzz(DomainExceptionThrower::handle(...))
        ->runs(40)
        ->maxLen(16)
        ->seed(['bad', 'ok'])
        ->allow([InvalidPayloadException::class])
        ->libraryDir($library)
        ->crashDir($crashes)
        ->run();

    expect($result->ok())->toBeTrue();
});

it('treats disallowed domain exceptions as crashes', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-disallow');

    expect(function () use ($library, $crashes): void {
        fuzz(DomainExceptionThrower::handle(...))
            ->runs(40)
            ->maxLen(16)
            ->seed(['bad'])
            ->allow([])
            ->libraryDir($library)
            ->crashDir($crashes)
            ->saveCrashes()
            ->run();
    })->toThrow(FuzzCrashException::class);
});

it('fails when every input throws the same exception, as nothing was tested', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-untested');

    expect(function () use ($library, $crashes): void {
        fuzz(MisbehavingTarget::alwaysThrowsException(...))
            ->runs(10)
            ->maxLen(8)
            ->seed(['abc'])
            ->libraryDir($library)
            ->crashDir($crashes)
            ->run();
    })->toThrow(FuzzException::class, 'Every input threw RuntimeException (Not set up.)');
});

it('passes when every input throws an exception that was explicitly allowed', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-rejects');

    $result = fuzz(MisbehavingTarget::alwaysThrowsException(...))
        ->runs(10)
        ->maxLen(8)
        ->seed(['abc'])
        ->allow([RuntimeException::class])
        ->libraryDir($library)
        ->crashDir($crashes)
        ->run();

    expect($result->ok())->toBeTrue();
});

it('passes when inputs throw different exceptions', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-varied');

    $result = fuzz(MisbehavingTarget::alwaysThrowsDifferentExceptions(...))
        ->runs(10)
        ->maxLen(8)
        ->seed(['a', 'abc'])
        ->libraryDir($library)
        ->crashDir($crashes)
        ->run();

    expect($result->ok())->toBeTrue();
});
