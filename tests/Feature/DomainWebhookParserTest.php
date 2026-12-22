<?php

declare(strict_types=1);

use Fuzz\Exceptions\FuzzCrashException;
use Tests\Fixtures\WebhookPayloadParser;

use function Fuzz\fuzz;

it('fuzz finds hostile webhook JSON around seeds', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-webhook');
    $dict = __DIR__.'/../Fixtures/dictionaries/json.dict';

    expect(function () use ($library, $crashes, $dict): void {
        fuzz(WebhookPayloadParser::parse(...))
            ->runs(150)
            ->maxLen(64)
            ->seed(['{"event":"ping"}', '{"event":"pong","id":1}'])
            ->withDictionary([$dict])
            ->libraryDir($library)
            ->crashDir($crashes)
            ->saveCrashes()
            ->run();
    })->toThrow(FuzzCrashException::class);
});
