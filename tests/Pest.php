<?php

declare(strict_types=1);

use Fuzz\Library\LibraryManager;

/**
 * Unique library + crash directories for an isolated fuzz run, removed when
 * the test process ends.
 *
 * @return array{0: string, 1: string}
 */
function fuzzScratchDirs(string $prefix = 'fuzz'): array
{
    static $root = null;

    if ($root === null) {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fuzz-tests-'.bin2hex(random_bytes(8));
        register_shutdown_function(static fn () => (new LibraryManager)->deleteDirectory($root));
    }

    $id = bin2hex(random_bytes(4));

    return [
        $root.DIRECTORY_SEPARATOR."{$prefix}-lib-{$id}",
        $root.DIRECTORY_SEPARATOR."{$prefix}-crash-{$id}",
    ];
}
