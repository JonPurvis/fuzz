<?php

declare(strict_types=1);

namespace Fuzz\Worker;

use Fuzz\Exceptions\FuzzException;
use Throwable;

/**
 * Loads the user's bootstrap file, and says so if that is what went wrong.
 *
 * @internal
 */
final class BootstrapFile
{
    private bool $finished = false;

    public function __construct(private readonly string $path) {}

    public function load(): void
    {
        register_shutdown_function(function (): void {
            if (! $this->finished) {
                fwrite(STDERR, "Bootstrap file [{$this->path}] ended the process.".PHP_EOL);
            }
        });

        try {
            // Static, so the file can't use this object as $this.
            (static function (string $path): void {
                require $path;
            })($this->path);
        } catch (Throwable $throwable) {
            throw new FuzzException(
                "Bootstrap file [{$this->path}] threw ".$throwable::class.": {$throwable->getMessage()} "
                ."in {$throwable->getFile()}:{$throwable->getLine()}",
                previous: $throwable,
            );
        } finally {
            $this->finished = true;
        }
    }
}
