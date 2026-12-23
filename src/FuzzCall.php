<?php

declare(strict_types=1);

namespace Fuzz;

use Closure;
use Fuzz\Runners\ProcessRunner;
use Fuzz\ValueObjects\FuzzConfiguration;
use Fuzz\ValueObjects\FuzzResult;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\TestCase;

final class FuzzCall
{
    private FuzzConfiguration $configuration;

    public function __construct(
        private readonly Closure $target,
        ?FuzzConfiguration $configuration = null,
    ) {
        $this->configuration = $configuration ?? new FuzzConfiguration;
    }

    public function runs(int $runs): self
    {
        $this->configuration = $this->configuration->withRuns($runs);

        return $this;
    }

    public function maxLen(int $bytes): self
    {
        $this->configuration = $this->configuration->withMaxLen($bytes);

        return $this;
    }

    public function timeout(int $seconds): self
    {
        $this->configuration = $this->configuration->withTimeout($seconds);

        return $this;
    }

    /**
     * @param  list<string>  $dictionary
     */
    public function withDictionary(array $dictionary): self
    {
        $this->configuration = $this->configuration->withDictionary($dictionary);

        return $this;
    }

    /**
     * @param  list<string>  $seeds
     */
    public function seed(array $seeds): self
    {
        $this->configuration = $this->configuration->withSeeds($seeds);

        return $this;
    }

    public function libraryDir(string $path): self
    {
        $this->configuration = $this->configuration->withLibraryDir($path);

        return $this;
    }

    public function crashDir(string $path): self
    {
        $this->configuration = $this->configuration->withCrashDir($path);

        return $this;
    }

    public function saveCrashes(bool $enabled = true): self
    {
        $this->configuration = $this->configuration->withSaveCrashes($enabled);

        return $this;
    }

    /**
     * @param  list<class-string<\Throwable>>  $exceptionClasses
     */
    public function allow(array $exceptionClasses): self
    {
        $this->configuration = $this->configuration->withAllowedExceptions($exceptionClasses);

        return $this;
    }

    /**
     * A PHP file to load in the worker before the first input, such as one that
     * boots a framework. Relative paths start from the project root.
     */
    public function bootstrap(string $path): self
    {
        $this->configuration = $this->configuration->withBootstrap($path);

        return $this;
    }

    public function configuration(): FuzzConfiguration
    {
        return $this->configuration;
    }

    /**
     * The description names the default library and crash directories. Without
     * one, they are named after the test file and name.
     */
    public function run(?string $description = null): FuzzResult
    {
        $description ??= $this->configuration->description ?? $this->currentTest();

        if ($description !== null) {
            $this->configuration = $this->configuration->withDescription($description);
        }

        $result = (new ProcessRunner)->run($this->target, $this->configuration);

        // Crashes have already thrown; these make a clean run count as an assertion.
        Assert::assertTrue($result->ok(), $result->message);
        Assert::assertGreaterThan(
            0,
            $result->runs,
            'Fuzz did not execute any runs.',
        );

        return $result;
    }

    /**
     * Pest derives a test's class name from its file path, so the class and test
     * name identify it uniquely, and identically on every machine.
     */
    private function currentTest(): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $object = $frame['object'] ?? null;

            if ($object instanceof TestCase) {
                return $object::class.'::'.$object->nameWithDataSet();
            }
        }

        return null;
    }
}
