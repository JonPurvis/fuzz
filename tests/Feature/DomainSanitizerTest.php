<?php

declare(strict_types=1);

use Fuzz\Exceptions\FuzzCrashException;
use Tests\Fixtures\LeakySanitizer;

use function Fuzz\fuzz;

it('fuzz finds script leaks around sanitizer seeds', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-sanitizer');
    $dict = __DIR__.'/../Fixtures/dictionaries/xss.dict';

    expect(function () use ($library, $crashes, $dict): void {
        fuzz(LeakySanitizer::assertClean(...))
            ->runs(80)
            ->maxLen(64)
            ->seed(['hello', '<b>hi</b>', '<script>alert(1)</script>'])
            ->withDictionary([$dict])
            ->libraryDir($library)
            ->crashDir($crashes)
            ->saveCrashes()
            ->run();
    })->toThrow(FuzzCrashException::class);
});
