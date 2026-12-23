<?php

declare(strict_types=1);

namespace Fuzz\Runners;

use Closure;
use Fuzz\Exceptions\FuzzCrashException;
use Fuzz\Exceptions\FuzzException;
use Fuzz\Library\LibraryManager;
use Fuzz\Support\ActiveInput;
use Fuzz\Support\HexDumper;
use Fuzz\Support\TargetSerializer;
use Fuzz\ValueObjects\FuzzConfiguration;
use Fuzz\ValueObjects\FuzzResult;
use PHPUnit\TextUI\Configuration\Registry;
use Symfony\Component\Process\Process;

final readonly class ProcessRunner
{
    private const int POLL_MICROSECONDS = 5_000;

    /**
     * Gives php-fuzzer's own timeout, which knows more about the crash, time to act first.
     */
    private const int GRACE_SECONDS = 2;

    public function __construct(
        private TargetSerializer $serializer = new TargetSerializer,
        private LibraryManager $library = new LibraryManager,
        private HexDumper $hexDumper = new HexDumper,
    ) {}

    public function run(Closure $target, FuzzConfiguration $configuration): FuzzResult
    {
        $basePath = getcwd() ?: throw new FuzzException('Unable to determine working directory.');
        $jobDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fuzz-job-'.bin2hex(random_bytes(8));

        try {
            $this->prepareJob($jobDir, $basePath, $target, $configuration);
            $result = $this->runWorker($jobDir, $basePath, $configuration);
        } finally {
            $this->library->deleteDirectory($jobDir);
        }

        if ($result->crashed()) {
            throw new FuzzCrashException($this->formatCrashMessage($result));
        }

        if ($result->onlyOutcome !== null
            && $configuration->allowedExceptions === FuzzConfiguration::DEFAULT_ALLOWED_EXCEPTIONS) {
            throw new FuzzException(
                "Every input threw {$result->onlyOutcome}, so the target may not have been tested. "
                .'Exceptions are ignored by default. The target runs in a separate process, without anything '
                .'your test suite or framework has set up. To set something up first, use bootstrap(). '
                .'If it should reject every input, pass the exception to allow().'
            );
        }

        return $result;
    }

    private function prepareJob(
        string $jobDir,
        string $basePath,
        Closure $target,
        FuzzConfiguration $configuration,
    ): void {
        $libraryDir = $configuration->resolvedLibraryDir($basePath);
        $crashDir = $configuration->resolvedCrashDir($basePath);
        $bootstrap = $configuration->resolvedBootstrap($basePath);

        if ($bootstrap !== null && ! is_file($bootstrap)) {
            throw new FuzzException("Bootstrap file [{$bootstrap}] does not exist.");
        }

        $this->library->ensureDirectory($jobDir);
        $this->library->ensureDirectory($crashDir);
        $this->library->materializeSeeds($libraryDir, $configuration->seeds);

        $job = [
            ...$configuration->toArray(),
            'libraryDir' => $libraryDir,
            'crashDir' => $crashDir,
            'bootstrap' => $bootstrap,
            'dictionary' => $this->library->materializeDictionaries($jobDir, $configuration->dictionary),
            'autoload' => implode(DIRECTORY_SEPARATOR, [$basePath, 'vendor', 'autoload.php']),
        ];

        // The worker needs neither of these, and they may not be valid UTF-8.
        unset($job['seeds'], $job['description']);

        $configPath = $jobDir.DIRECTORY_SEPARATOR.'config.json';

        if (file_put_contents($configPath, json_encode($job, JSON_THROW_ON_ERROR)) === false) {
            throw new FuzzException("Unable to write config [{$configPath}].");
        }

        $this->serializer->write($jobDir.DIRECTORY_SEPARATOR.'target.ser', $target);

        // Assertions inside the target need PHPUnit's configuration. This is how
        // PHPUnit hands it to tests that run in a separate process.
        Registry::saveTo($jobDir.DIRECTORY_SEPARATOR.'phpunit.ser');
    }

    private function runWorker(string $jobDir, string $basePath, FuzzConfiguration $configuration): FuzzResult
    {
        $worker = implode(DIRECTORY_SEPARATOR, [dirname(__DIR__, 2), 'bin', 'fuzz-worker.php']);

        $process = new Process([PHP_BINARY, $worker, $jobDir], $basePath, timeout: null);
        $process->start();
        $hungInput = $this->waitForWorker($process, $jobDir, $configuration->timeout);

        // The worker always writes a result unless it failed, whatever its exit code:
        // a fatal error in the target still produces a crash result.
        $resultPath = $jobDir.DIRECTORY_SEPARATOR.'result.json';
        $contents = is_file($resultPath) ? file_get_contents($resultPath) : false;

        if ($contents === false && $hungInput !== null) {
            return $this->timeoutResult($hungInput, $basePath, $configuration);
        }

        if ($contents === false) {
            throw new FuzzException(
                "Fuzz worker failed (exit code {$process->getExitCode()}).\n"
                ."STDOUT:\n{$process->getOutput()}\nSTDERR:\n{$process->getErrorOutput()}"
            );
        }

        /** @var array<string, mixed> $data */
        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);

        return FuzzResult::fromArray($data);
    }

    /**
     * php-fuzzer enforces the timeout itself when it can, but that needs pcntl and
     * a target that lets the timeout error through. This catches everything else.
     *
     * @return array{runs: int, input: string}|null the input that hung, if any
     */
    private function waitForWorker(Process $process, string $jobDir, int $timeout): ?array
    {
        $active = null;
        $activeSince = microtime(true);

        while ($process->isRunning()) {
            usleep(self::POLL_MICROSECONDS);

            $current = ActiveInput::read($jobDir);

            if ($current !== $active) {
                $active = $current;
                $activeSince = microtime(true);

                continue;
            }

            // As in php-fuzzer, a timeout of 0 means no limit.
            if ($active !== null && $timeout > 0 && microtime(true) - $activeSince > $timeout + self::GRACE_SECONDS) {
                $process->stop(0);

                return $active;
            }
        }

        return null;
    }

    /**
     * @param  array{runs: int, input: string}  $hung
     */
    private function timeoutResult(array $hung, string $basePath, FuzzConfiguration $configuration): FuzzResult
    {
        return new FuzzResult(
            crashed: true,
            runs: $hung['runs'],
            features: 0,
            librarySize: 0,
            payload: $hung['input'],
            exception: "Timeout of {$configuration->timeout} seconds exceeded. The worker did not respond, so it was stopped.",
            crashPath: $configuration->saveCrashes
                ? $this->library->writeCrash($configuration->resolvedCrashDir($basePath), $hung['input'])
                : null,
            message: 'CRASH',
        );
    }

    private function formatCrashMessage(FuzzResult $result): string
    {
        $parts = ["Fuzz crash after {$result->runs} runs (features: {$result->features})"];

        if ($result->exception !== null && $result->exception !== '') {
            $parts[] = 'Exception: '.$result->exception;
        }

        if ($result->crashPath !== null) {
            $parts[] = 'Crash saved: '.$result->crashPath;
        }

        if ($result->payload !== null) {
            $parts[] = '';
            $parts[] = $this->hexDumper->dump($result->payload);
        }

        return implode(PHP_EOL, $parts);
    }
}
