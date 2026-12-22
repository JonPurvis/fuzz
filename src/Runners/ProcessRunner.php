<?php

declare(strict_types=1);

namespace Fuzz\Runners;

use Closure;
use Fuzz\Exceptions\FuzzCrashException;
use Fuzz\Exceptions\FuzzException;
use Fuzz\Library\LibraryManager;
use Fuzz\Support\HexDumper;
use Fuzz\Support\TargetSerializer;
use Fuzz\ValueObjects\FuzzConfiguration;
use Fuzz\ValueObjects\FuzzResult;
use PHPUnit\TextUI\Configuration\Registry;
use Symfony\Component\Process\Process;

final readonly class ProcessRunner
{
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
            $result = $this->runWorker($jobDir, $basePath);
        } finally {
            $this->library->deleteDirectory($jobDir);
        }

        if ($result->crashed()) {
            throw new FuzzCrashException($this->formatCrashMessage($result));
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

        $this->library->ensureDirectory($jobDir);
        $this->library->ensureDirectory($crashDir);
        $this->library->materializeSeeds($libraryDir, $configuration->seeds);

        $job = [
            ...$configuration->toArray(),
            'libraryDir' => $libraryDir,
            'crashDir' => $crashDir,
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

    private function runWorker(string $jobDir, string $basePath): FuzzResult
    {
        $worker = implode(DIRECTORY_SEPARATOR, [dirname(__DIR__, 2), 'bin', 'fuzz-worker.php']);

        $process = new Process([PHP_BINARY, $worker, $jobDir], $basePath, timeout: null);
        $process->run();

        // The worker always writes a result unless it failed, whatever its exit code:
        // a fatal error in the target still produces a crash result.
        $resultPath = $jobDir.DIRECTORY_SEPARATOR.'result.json';
        $contents = is_file($resultPath) ? file_get_contents($resultPath) : false;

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
