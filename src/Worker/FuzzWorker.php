<?php

declare(strict_types=1);

namespace Fuzz\Worker;

use Error;
use Fuzz\Exceptions\FuzzException;
use Fuzz\Library\LibraryManager;
use Fuzz\Support\ActiveInput;
use Fuzz\Support\TargetSerializer;
use Fuzz\ValueObjects\FuzzConfiguration;
use Fuzz\ValueObjects\FuzzResult;
use PhpFuzzer\Config;
use PhpFuzzer\Corpus;
use PhpFuzzer\Fuzzer;
use PHPUnit\TextUI\Configuration\Registry;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Throwable;

/**
 * Runs inside the isolated process. Reads the job that ProcessRunner
 * prepared in the job directory and writes result.json back to it.
 *
 * @internal
 */
final readonly class FuzzWorker
{
    private const string RESULT_FILE = 'result.json';

    private const int FATAL_ERRORS = E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR;

    public function __construct(
        private TargetSerializer $serializer = new TargetSerializer,
        private LibraryManager $library = new LibraryManager,
    ) {}

    public function run(string $jobDir): void
    {
        $configuration = $this->loadJob($jobDir);
        $recorder = new TargetRecorder($configuration->allowedExceptions, ActiveInput::open($jobDir));
        $fuzzer = $this->createFuzzer($configuration, $jobDir);

        $this->reportEarlyShutdown($fuzzer, $recorder, $configuration, $jobDir);

        // Instrument before loading any of the user's code, so the classes it autoloads
        // are intercepted. Otherwise no coverage is collected.
        $fuzzer->startInstrumentation();

        // Frameworks install their own error and signal handlers, so ours go in afterwards.
        if ($configuration->bootstrap !== null) {
            (new BootstrapFile($configuration->bootstrap))->load();
        }

        $this->invoke($fuzzer, 'setupTimeoutHandler');
        $this->convertErrors();

        $target = $this->serializer->read($jobDir.DIRECTORY_SEPARATOR.'target.ser');
        $this->fuzzerConfig($fuzzer)->setTarget($recorder->wrap($target));

        $fuzzer->fuzz();

        $this->writeResult($fuzzer, $recorder, $configuration, $jobDir);
    }

    private function loadJob(string $jobDir): FuzzConfiguration
    {
        $path = $jobDir.DIRECTORY_SEPARATOR.'config.json';
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new FuzzException("Unable to read config [{$path}].");
        }

        /** @var array<string, mixed> $data */
        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);

        if (is_string($data['autoload'] ?? null) && is_file($data['autoload'])) {
            require_once $data['autoload'];
        }

        Registry::loadFrom($jobDir.DIRECTORY_SEPARATOR.'phpunit.ser');

        return FuzzConfiguration::fromArray($data);
    }

    /**
     * php-fuzzer only exposes these options through its CLI, hence the reflection.
     */
    private function createFuzzer(FuzzConfiguration $configuration, string $jobDir): Fuzzer
    {
        $fuzzer = new Fuzzer;
        $fuzzer->setCorpusDir($configuration->libraryDir ?? throw new FuzzException('libraryDir missing.'));

        $config = $this->fuzzerConfig($fuzzer);
        $config->setMaxLen($configuration->maxLen);
        $config->setAllowedExceptions($configuration->allowedExceptions);

        foreach ($configuration->dictionary as $path) {
            $config->addDictionary($path);
        }

        $this->setProperty($fuzzer, 'maxRuns', $configuration->runs);
        $this->setProperty($fuzzer, 'timeout', $configuration->timeout);
        $this->setProperty($fuzzer, 'maxCrashes', 1);
        // php-fuzzer always writes its own crash file. Keep that in the disposable
        // job directory; writeResult() saves crashes when the user wants them.
        $this->setProperty($fuzzer, 'outputDir', $jobDir);

        return $fuzzer;
    }

    /**
     * Turns PHP notices and warnings into errors that point at the code responsible.
     * php-fuzzer's own handler points at itself, and treats deprecations as crashes
     * even though they often come from a dependency. Warnings raised by php-fuzzer's
     * own code, such as when a mutation overflows an integer, say nothing about the target.
     */
    private function convertErrors(): void
    {
        $fuzzerDir = dirname((string) (new ReflectionClass(Fuzzer::class))->getFileName()).DIRECTORY_SEPARATOR;

        set_error_handler(static function (int $type, string $message, string $file, int $line) use ($fuzzerDir): bool {
            if (($type & error_reporting() & ~(E_DEPRECATED | E_USER_DEPRECATED)) === 0
                || str_starts_with($file, $fuzzerDir)) {
                return true;
            }

            $error = new Error($message);
            (new ReflectionProperty(Error::class, 'file'))->setValue($error, $file);
            (new ReflectionProperty(Error::class, 'line'))->setValue($error, $line);
            // The first frame is this handler.
            (new ReflectionProperty(Error::class, 'trace'))->setValue($error, array_slice($error->getTrace(), 1));

            throw $error;
        });
    }

    private function reportEarlyShutdown(
        Fuzzer $fuzzer,
        TargetRecorder $recorder,
        FuzzConfiguration $configuration,
        string $jobDir,
    ): void {
        register_shutdown_function(function () use ($fuzzer, $recorder, $configuration, $jobDir): void {
            if (is_file($jobDir.DIRECTORY_SEPARATOR.self::RESULT_FILE)) {
                return;
            }

            $error = error_get_last();

            $recorder->recordShutdown(
                $error !== null && ($error['type'] & self::FATAL_ERRORS) !== 0
                    ? "Fatal error: {$error['message']} in {$error['file']} on line {$error['line']}"
                    : 'The target ended the process, for example by calling exit().'
            );

            // Also covers ParseErrors: they are already recorded, but php-fuzzer
            // exits as soon as it sees one.
            if ($recorder->crashInput() !== null) {
                // The target may have used up the limit, leaving no room to report it.
                ini_set('memory_limit', '-1');
                $this->writeResult($fuzzer, $recorder, $configuration, $jobDir);
            }
        });
    }

    private function writeResult(
        Fuzzer $fuzzer,
        TargetRecorder $recorder,
        FuzzConfiguration $configuration,
        string $jobDir,
    ): void {
        /** @var Corpus $corpus */
        $corpus = $this->property($fuzzer, 'corpus');
        /** @var int $runs */
        $runs = $this->property($fuzzer, 'runs');
        $crashInput = $recorder->crashInput();

        $result = $crashInput === null
            ? FuzzResult::success(
                $runs,
                $corpus->getNumFeatures(),
                $corpus->getNumCorpusEntries(),
                $this->describe($recorder->onlyOutcome()),
            )
            : new FuzzResult(
                crashed: true,
                runs: $runs,
                features: $corpus->getNumFeatures(),
                librarySize: $corpus->getNumCorpusEntries(),
                payload: $crashInput,
                exception: $recorder->crashMessage(),
                crashPath: $this->saveCrash($configuration, $crashInput),
                message: 'CRASH',
            );

        $path = $jobDir.DIRECTORY_SEPARATOR.self::RESULT_FILE;
        $json = json_encode($result->toArray(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        if (file_put_contents($path, $json) === false) {
            throw new FuzzException("Unable to write result [{$path}].");
        }
    }

    private function describe(?Throwable $throwable): ?string
    {
        return $throwable instanceof Throwable
            ? $throwable::class.' ('.$throwable->getMessage().')'
            : null;
    }

    private function saveCrash(FuzzConfiguration $configuration, string $input): ?string
    {
        if (! $configuration->saveCrashes) {
            return null;
        }

        return $this->library->writeCrash(
            $configuration->crashDir ?? throw new FuzzException('crashDir missing.'),
            $input,
        );
    }

    private function fuzzerConfig(Fuzzer $fuzzer): Config
    {
        /** @var Config */
        return $this->property($fuzzer, 'config');
    }

    private function invoke(Fuzzer $fuzzer, string $method): void
    {
        (new ReflectionMethod($fuzzer, $method))->invoke($fuzzer);
    }

    private function property(Fuzzer $fuzzer, string $name): mixed
    {
        return (new ReflectionProperty($fuzzer, $name))->getValue($fuzzer);
    }

    private function setProperty(Fuzzer $fuzzer, string $name, mixed $value): void
    {
        (new ReflectionProperty($fuzzer, $name))->setValue($fuzzer, $value);
    }
}
