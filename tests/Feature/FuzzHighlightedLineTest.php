<?php

declare(strict_types=1);

use Fuzz\Exceptions\FuzzCrashException;
use Fuzz\Exceptions\FuzzException;
use Fuzz\FuzzCall;
use Fuzz\Runners\ProcessRunner;
use Fuzz\ValueObjects\FuzzConfiguration;
use NunoMaduro\Collision\Contracts\RenderableOnCollisionEditor;
use Tests\Fixtures\MisbehavingTarget;

use function Fuzz\fuzz;

function highlightFuzz(Closure $target): FuzzCall
{
    [$library, $crashes] = fuzzScratchDirs('fuzz-highlight');

    return fuzz($target)->runs(10)->maxLen(8)->seed(['abc'])->libraryDir($library)->crashDir($crashes);
}

it('highlights the line that started the run', function (string $method, string $exception): void {
    $call = highlightFuzz(Closure::fromCallable([MisbehavingTarget::class, $method]));

    try {
        $line = __LINE__ + 1;
        $call->run();
    } catch (RenderableOnCollisionEditor $renderableOnCollisionEditor) {
        expect($renderableOnCollisionEditor)->toBeInstanceOf($exception)
            ->and($renderableOnCollisionEditor->toCollisionEditor()->getFile())->toBe(__FILE__)
            ->and($renderableOnCollisionEditor->toCollisionEditor()->getLine())->toBe($line);

        return;
    }

    $this->fail('Expected the run to fail.');
})->with([
    'crash' => ['alwaysCrashes', FuzzCrashException::class],
    'nothing tested' => ['alwaysThrowsException', FuzzException::class],
]);

it('falls back to where the exception was thrown', function (): void {
    [$library, $crashes] = fuzzScratchDirs('fuzz-highlight');
    $configuration = (new FuzzConfiguration)->withRuns(5)->withSeeds(['abc'])->withLibraryDir($library)->withCrashDir($crashes);

    try {
        (new ProcessRunner)->run(MisbehavingTarget::alwaysCrashes(...), $configuration);
    } catch (FuzzCrashException $fuzzCrashException) {
        expect($fuzzCrashException->toCollisionEditor()->getFile())->toBe($fuzzCrashException->getFile());

        return;
    }

    $this->fail('Expected the run to fail.');
});
