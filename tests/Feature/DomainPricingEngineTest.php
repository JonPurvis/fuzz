<?php

declare(strict_types=1);

use Fuzz\Exceptions\FuzzCrashException;
use Tests\Fixtures\PricingEngine;

use function Fuzz\fuzz;

it('fuzz finds hostile pricing inputs around seeds', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-pricing');

    expect(function () use ($library, $crashes): void {
        fuzz(PricingEngine::quote(...))
            ->runs(10)
            ->maxLen(32)
            ->seed(['100,0', '100,2', '10,1', '3.5,0.5'])
            ->withDictionary([',', '0', '1', '00', '.'])
            ->libraryDir($library)
            ->crashDir($crashes)
            ->saveCrashes()
            ->run();
    })->toThrow(FuzzCrashException::class);
});
