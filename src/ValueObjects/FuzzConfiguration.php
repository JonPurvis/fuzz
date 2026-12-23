<?php

declare(strict_types=1);

namespace Fuzz\ValueObjects;

/**
 * @phpstan-type AllowedExceptionList list<class-string<\Throwable>>
 */
final readonly class FuzzConfiguration
{
    public const int DEFAULT_RUNS = 1000;

    public const int DEFAULT_MAX_LEN = 4096;

    public const int DEFAULT_TIMEOUT = 3;

    /** @var AllowedExceptionList */
    public const array DEFAULT_ALLOWED_EXCEPTIONS = [\Exception::class];

    /**
     * @param  list<string>  $dictionary
     * @param  list<string>  $seeds
     * @param  AllowedExceptionList  $allowedExceptions
     */
    public function __construct(
        public int $runs = self::DEFAULT_RUNS,
        public int $maxLen = self::DEFAULT_MAX_LEN,
        public int $timeout = self::DEFAULT_TIMEOUT,
        public array $dictionary = [],
        public array $seeds = [],
        public ?string $libraryDir = null,
        public ?string $crashDir = null,
        public bool $saveCrashes = true,
        public array $allowedExceptions = self::DEFAULT_ALLOWED_EXCEPTIONS,
        public ?string $description = null,
        public ?string $bootstrap = null,
    ) {}

    public function withRuns(int $runs): self
    {
        return $this->with(['runs' => $runs]);
    }

    public function withMaxLen(int $maxLen): self
    {
        return $this->with(['maxLen' => $maxLen]);
    }

    public function withTimeout(int $timeout): self
    {
        return $this->with(['timeout' => $timeout]);
    }

    /**
     * @param  list<string>  $dictionary
     */
    public function withDictionary(array $dictionary): self
    {
        return $this->with(['dictionary' => $dictionary]);
    }

    /**
     * @param  list<string>  $seeds
     */
    public function withSeeds(array $seeds): self
    {
        return $this->with(['seeds' => $seeds]);
    }

    public function withLibraryDir(string $libraryDir): self
    {
        return $this->with(['libraryDir' => $libraryDir]);
    }

    public function withCrashDir(string $crashDir): self
    {
        return $this->with(['crashDir' => $crashDir]);
    }

    public function withSaveCrashes(bool $saveCrashes): self
    {
        return $this->with(['saveCrashes' => $saveCrashes]);
    }

    /**
     * @param  AllowedExceptionList  $allowedExceptions
     */
    public function withAllowedExceptions(array $allowedExceptions): self
    {
        return $this->with(['allowedExceptions' => $allowedExceptions]);
    }

    public function withDescription(string $description): self
    {
        return $this->with(['description' => $description]);
    }

    public function withBootstrap(string $bootstrap): self
    {
        return $this->with(['bootstrap' => $bootstrap]);
    }

    public function testHash(): string
    {
        return substr(hash('sha256', $this->description ?? 'fuzz'), 0, 12);
    }

    public function resolvedLibraryDir(string $basePath): string
    {
        return $this->resolveDir($basePath, $this->libraryDir, 'fuzz-library');
    }

    public function resolvedCrashDir(string $basePath): string
    {
        return $this->resolveDir($basePath, $this->crashDir, 'fuzz-crashes');
    }

    public function resolvedBootstrap(string $basePath): ?string
    {
        return $this->bootstrap === null ? null : $this->resolvePath($basePath, $this->bootstrap);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'runs' => $this->runs,
            'maxLen' => $this->maxLen,
            'timeout' => $this->timeout,
            'dictionary' => $this->dictionary,
            'seeds' => $this->seeds,
            'libraryDir' => $this->libraryDir,
            'crashDir' => $this->crashDir,
            'saveCrashes' => $this->saveCrashes,
            'allowedExceptions' => $this->allowedExceptions,
            'description' => $this->description,
            'bootstrap' => $this->bootstrap,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        /** @var AllowedExceptionList $allowed */
        $allowed = is_array($data['allowedExceptions'] ?? null)
            ? $data['allowedExceptions']
            : self::DEFAULT_ALLOWED_EXCEPTIONS;

        return new self(
            runs: is_int($data['runs'] ?? null) ? $data['runs'] : self::DEFAULT_RUNS,
            maxLen: is_int($data['maxLen'] ?? null) ? $data['maxLen'] : self::DEFAULT_MAX_LEN,
            timeout: is_int($data['timeout'] ?? null) ? $data['timeout'] : self::DEFAULT_TIMEOUT,
            dictionary: self::strings($data['dictionary'] ?? null),
            seeds: self::strings($data['seeds'] ?? null),
            libraryDir: is_string($data['libraryDir'] ?? null) ? $data['libraryDir'] : null,
            crashDir: is_string($data['crashDir'] ?? null) ? $data['crashDir'] : null,
            saveCrashes: is_bool($data['saveCrashes'] ?? null) ? $data['saveCrashes'] : true,
            allowedExceptions: $allowed,
            description: is_string($data['description'] ?? null) ? $data['description'] : null,
            bootstrap: is_string($data['bootstrap'] ?? null) ? $data['bootstrap'] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function with(array $changes): self
    {
        // The with*() methods above guarantee the types.
        return new self(...[...$this->toArray(), ...$changes]); // @phpstan-ignore argument.type
    }

    private function resolveDir(string $basePath, ?string $dir, string $default): string
    {
        $dir ??= implode(DIRECTORY_SEPARATOR, ['.pest', $default, $this->testHash()]);

        return $this->resolvePath($basePath, $dir);
    }

    private function resolvePath(string $basePath, string $path): string
    {
        return $this->isAbsolutePath($path) ? $path : $basePath.DIRECTORY_SEPARATOR.$path;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/') || (bool) preg_match('#^[A-Za-z]:[\\\\/]#', $path);
    }
}
