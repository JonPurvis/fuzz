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

    private ?Throwable $ignoredException = null;

    private bool $outcomesVary = false;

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
                $this->outcomesVary = true;
            } catch (Throwable $throwable) {
                $thrown = $this->isFailedAssertion($throwable)
                    // Assertion failures are Exceptions, which php-fuzzer allows by default.
                    ? new \Error($throwable->getMessage(), 0, $throwable)
                    : $throwable;

                if (! $this->isAllowed($thrown)) {
                    $this->recordCrash((string) $throwable);
                } else {
                    $this->recordIgnored($throwable);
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

    /**
     * The exception that every single input threw, if there is one. The target may
     * never have got as far as the code it was meant to test.
     */
    public function onlyOutcome(): ?Throwable
    {
        return $this->outcomesVary ? null : $this->ignoredException;
    }

    private function recordIgnored(Throwable $throwable): void
    {
        $this->ignoredException ??= $throwable;

        // Skipping an input is a deliberate choice by the target.
        if ($throwable::class !== $this->ignoredException::class
            || $throwable instanceof SkippedTest
            || $throwable instanceof IncompleteTest) {
            $this->outcomesVary = true;
        }
    }

    private function recordCrash(string $message): void
    {
        $this->crashInput = $this->activeInput;
        $this->crashMessage = $this->withoutOwnFrames($message);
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

    /**
     * Everything below this class in a stack trace is the fuzzer, not the target.
     */
    private function withoutOwnFrames(string $message): string
    {
        return preg_replace(
            [
                '/\R#\d+ '.preg_quote(__FILE__, '/').'\(.*?\R#\d+ \{main\}/s',
                // Nothing is left when the error happened in the target itself.
                '/\RStack trace:(?=\z|\R\RNext )/',
            ],
            '',
            $message,
        ) ?? $message;
    }
}
