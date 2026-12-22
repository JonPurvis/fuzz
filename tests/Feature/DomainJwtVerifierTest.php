<?php

declare(strict_types=1);

use Fuzz\Exceptions\FuzzCrashException;
use Tests\Fixtures\InvalidTokenException;
use Tests\Fixtures\JwtVerifier;

use function Fuzz\fuzz;

it('fuzz finds hostile JWT inputs while allowing empty-token domain exceptions', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-jwt');
    $header = base64_encode('{"alg":"none","typ":"JWT"}');

    expect(function () use ($library, $crashes, $header): void {
        fuzz(JwtVerifier::verify(...))
            ->runs(150)
            ->maxLen(64)
            ->seed([$header.'.payload.sig', 'a.b.c'])
            ->withDictionary(['.', '{', '}', 'alg', 'typ', 'null'])
            ->allow([InvalidTokenException::class])
            ->libraryDir($library)
            ->crashDir($crashes)
            ->saveCrashes()
            ->run();
    })->toThrow(FuzzCrashException::class);
});
