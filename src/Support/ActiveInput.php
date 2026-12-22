<?php

declare(strict_types=1);

namespace Fuzz\Support;

use SplFileObject;

/**
 * Tells the parent process which input the worker is running, through a file, so
 * the parent can stop a worker that hangs and still report the input.
 *
 * @internal
 */
final class ActiveInput
{
    private const string FILE = 'active-input';

    private int $runs = 0;

    private function __construct(private readonly SplFileObject $file) {}

    /**
     * The file stays open because this is written before every input.
     */
    public static function open(string $jobDir): self
    {
        return new self(new SplFileObject(self::path($jobDir), 'wb'));
    }

    public function write(string $input): void
    {
        $this->file->ftruncate(0);
        $this->file->fseek(0);
        // The count tells apart consecutive runs of the same input.
        $this->file->fwrite(++$this->runs."\n".$input);
    }

    /**
     * @return array{runs: int, input: string}|null
     */
    public static function read(string $jobDir): ?array
    {
        $path = self::path($jobDir);
        $contents = is_file($path) ? (string) file_get_contents($path) : '';

        if (! str_contains($contents, "\n")) {
            return null;
        }

        [$runs, $input] = explode("\n", $contents, 2);

        return ['runs' => (int) $runs, 'input' => $input];
    }

    private static function path(string $jobDir): string
    {
        return $jobDir.DIRECTORY_SEPARATOR.self::FILE;
    }
}
