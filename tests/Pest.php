<?php

declare(strict_types=1);

use Fuzz\Library\LibraryManager;

/**
 * A unique path for a test to write to, removed when the test process ends.
 */
function fuzzScratchPath(string $prefix): string
{
    static $root = null;

    if ($root === null) {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fuzz-tests-'.bin2hex(random_bytes(8));
        (new LibraryManager)->ensureDirectory($root);
        register_shutdown_function(static fn () => (new LibraryManager)->deleteDirectory($root));
    }

    return $root.DIRECTORY_SEPARATOR.$prefix.'-'.bin2hex(random_bytes(4));
}

/**
 * Unique library + crash directories for an isolated fuzz run.
 *
 * @return array{0: string, 1: string}
 */
function fuzzScratchDirs(string $prefix = 'fuzz'): array
{
    return [fuzzScratchPath("{$prefix}-lib"), fuzzScratchPath("{$prefix}-crash")];
}
