<?php

declare(strict_types=1);

namespace Fuzz\Worker;

use Closure;
use Fuzz\Support\ActiveInput;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\IncompleteTest;
use PHPUnit\Framework\SkippedTest;
use Throwable;

/**
 * Records which input crashed the target, and why, so the worker does not have
 * to work it out from php-fuzzer's printed output or files on disk.
 *
 * @internal
 */
final class TargetRecorder
{
    private ?string $activeInput = null;

    private ?string $crashInput = null;

    private ?string $crashMessage = null;

    /**
     * @param  list<class-string<Throwable>>  $allowedExceptions
     */
    public function __construct(
        private readonly array $allowedExceptions,
        private readonly ActiveInput $progress,
    ) {}

    public function wrap(Closure $target): Closure
    {
        return function (string $input) use ($target): void {
            $this->activeInput = $input;

            try {
                $this->progress->write($input);
                $target($input);
            } catch (Throwable $throwable) {
                $thrown = $this->isFailedAssertion($throwable)
                    // Assertion failures are Exceptions, which php-fuzzer allows by default.
                    ? new \Error($throwable->getMessage(), 0, $throwable)
                    : $throwable;

                if (! $this->isAllowed($thrown)) {
                    $this->recordCrash((string) $throwable);
                }

                throw $thrown;
            } finally {
                $this->activeInput = null;
            }
        };
    }

    /**
     * Fatal errors and exit() end the process without unwinding the target, so an
     * input that is still active during shutdown is the one that caused it.
     */
    public function recordShutdown(string $message): void
    {
        if ($this->activeInput !== null) {
            $this->recordCrash($message);
        }
    }

    public function crashInput(): ?string
    {
        return $this->crashInput;
    }

    public function crashMessage(): ?string
    {
        return $this->crashMessage;
    }

    private function recordCrash(string $message): void
    {
        $this->crashInput = $this->activeInput;
        $this->crashMessage = $message;
    }

    private function isFailedAssertion(Throwable $throwable): bool
    {
        return $throwable instanceof AssertionFailedError
            && ! $throwable instanceof SkippedTest
            && ! $throwable instanceof IncompleteTest;
    }

    private function isAllowed(Throwable $throwable): bool
    {
        foreach ($this->allowedExceptions as $allowedException) {
            if ($throwable instanceof $allowedException) {
                return true;
            }
        }

        return false;
    }
}
