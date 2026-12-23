<?php

declare(strict_types=1);

use Fuzz\Exceptions\FuzzCrashException;
use Fuzz\Exceptions\FuzzException;
use Fuzz\ValueObjects\FuzzResult;
use Tests\Fixtures\MisbehavingTarget;
use Tests\Fixtures\Slugger;

use function Fuzz\fuzz;

final class OnlyInBootstrapTest
{
    public static function handle(string $input): void
    {
        Slugger::make($input);
    }
}

function bootstrapFuzz(Closure $target, string $bootstrap): FuzzResult
{
    [$library, $crashes] = fuzzScratchDirs('fuzz-bootstrap');

    return fuzz($target)
        ->bootstrap($bootstrap)
        ->allow([])
        ->runs(10)
        ->maxLen(8)
        ->seed(['abc'])
        ->libraryDir($library)
        ->crashDir($crashes)
        ->run();
}

function bootstrapFile(string $code): string
{
    $path = fuzzScratchPath('bootstrap').'.php';
    file_put_contents($path, "<?php\n\n{$code}\n");

    return $path;
}

it('loads the file once, before the first input', function (): void {
    $bootstrap = bootstrapFile('$GLOBALS["boots"] = ($GLOBALS["boots"] ?? 0) + 1;');

    $result = bootstrapFuzz(function (string $input): void {
        expect($GLOBALS['boots'] ?? 0)->toBe(1);
    }, $bootstrap);

    expect($result->ok())->toBeTrue();
});

it('finds relative paths from the project root', function (): void {
    $result = bootstrapFuzz(function (string $input): void {
        expect(defined('FUZZ_FIXTURE_BOOTSTRAPPED'))->toBeTrue();
    }, 'tests/Fixtures/bootstrap.php');

    expect($result->ok())->toBeTrue();
});

it('tracks coverage in classes that the file loads', function (): void {
    $bootstrap = bootstrapFile(Slugger::class.'::make("Loaded early");');

    expect(bootstrapFuzz(Slugger::make(...), $bootstrap)->features)->toBeGreaterThan(0);
});

it('still reports warnings when the file sets its own error handler', function (): void {
    $bootstrap = bootstrapFile('set_error_handler(fn (): bool => true);');

    expect(fn (): FuzzResult => bootstrapFuzz(MisbehavingTarget::triggersWarning(...), $bootstrap))
        ->toThrow(FuzzCrashException::class, 'Something is wrong.');
});

it('fails when the file does not exist', function (): void {
    expect(fn (): FuzzResult => bootstrapFuzz(Slugger::make(...), 'tests/missing.php'))
        ->toThrow(FuzzException::class, 'tests/missing.php] does not exist.');
});

it('explains when the file throws', function (): void {
    $bootstrap = bootstrapFile('throw new LogicException("No database.");');

    expect(fn (): FuzzResult => bootstrapFuzz(Slugger::make(...), $bootstrap))
        ->toThrow(FuzzException::class, "Bootstrap file [{$bootstrap}] threw LogicException: No database.");
});

it('explains when the file ends the process', function (): void {
    $bootstrap = bootstrapFile('exit(0);');

    expect(fn (): FuzzResult => bootstrapFuzz(Slugger::make(...), $bootstrap))
        ->toThrow(FuzzException::class, "Bootstrap file [{$bootstrap}] ended the process.");
});

it('does not blame the file for a later failure', function (): void {
    $bootstrap = bootstrapFile('// Nothing to do.');

    expect(fn (): FuzzResult => bootstrapFuzz(OnlyInBootstrapTest::handle(...), $bootstrap))
        ->toThrow(function (FuzzException $exception): void {
            expect($exception->getMessage())
                ->toContain('Unable to load the fuzz target')
                ->not->toContain('ended the process');
        });
});
