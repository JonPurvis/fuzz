<?php

declare(strict_types=1);

use Fuzz\ValueObjects\FuzzConfiguration;
use Tests\Fixtures\SafeEcho;

use function Fuzz\fuzz;

function defaultDescription(?string $description = null): ?string
{
    [$library, $crashes] = fuzzScratchDirs('fuzz-default');

    // Explicit directories keep the run out of the project's own .pest folder.
    $call = fuzz(SafeEcho::handle(...))->runs(1)->maxLen(8)->libraryDir($library)->crashDir($crashes);
    $call->run($description);

    return $call->configuration()->description;
}

it('names the default directories after the test file and name', function (): void {
    expect(defaultDescription())
        ->toStartWith('P\Tests\Feature\FuzzDefaultDirectoriesTest::')
        ->toContain('names_the_default_directories_after_the_test_file_and_name');
});

it('gives each dataset row its own default directories', function (string $row): void {
    expect(defaultDescription())->toContain($row);
})->with(['first row' => 'first row', 'second row' => 'second row']);

it('prefers an explicit description', function (): void {
    expect(defaultDescription('named'))->toBe('named');
});

it('resolves different directories for different descriptions', function (): void {
    $a = (new FuzzConfiguration)->withDescription('a');
    $b = (new FuzzConfiguration)->withDescription('b');

    expect($a->resolvedLibraryDir('/p'))->not->toBe($b->resolvedLibraryDir('/p'))
        ->and($a->resolvedCrashDir('/p'))->not->toBe($b->resolvedCrashDir('/p'));
});
