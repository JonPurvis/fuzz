<?php

declare(strict_types=1);

namespace Tests\Fixtures;

/**
 * Has a branch that only long inputs reach, so the fuzzer keeps one to mutate.
 */
final class LongInputBranch
{
    public static function shorten(string $input): string
    {
        if (strlen($input) >= 8) {
            $input = substr($input, 0, 7);
        }

        return $input;
    }
}
