<?php

declare(strict_types=1);

namespace Fuzz\ValueObjects;

final readonly class FuzzResult
{
    /**
     * @param  string|null  $onlyOutcome  the ignored exception that every input threw, if they all threw the same one
     */
    public function __construct(
        public bool $crashed,
        public int $runs,
        public int $features,
        public int $librarySize,
        public ?string $payload = null,
        public ?string $exception = null,
        public ?string $crashPath = null,
        public string $message = '',
        public ?string $onlyOutcome = null,
    ) {}

    public function crashed(): bool
    {
        return $this->crashed;
    }

    public function ok(): bool
    {
        return ! $this->crashed;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'crashed' => $this->crashed,
            'runs' => $this->runs,
            'features' => $this->features,
            'librarySize' => $this->librarySize,
            'payload' => $this->payload !== null ? base64_encode($this->payload) : null,
            'exception' => $this->exception,
            'crashPath' => $this->crashPath,
            'message' => $this->message,
            'onlyOutcome' => $this->onlyOutcome,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $payload = null;
        if (isset($data['payload']) && is_string($data['payload'])) {
            $decoded = base64_decode($data['payload'], true);
            $payload = $decoded === false ? null : $decoded;
        }

        return new self(
            crashed: is_bool($data['crashed'] ?? null) && $data['crashed'],
            runs: is_int($data['runs'] ?? null) ? $data['runs'] : 0,
            features: is_int($data['features'] ?? null) ? $data['features'] : 0,
            librarySize: is_int($data['librarySize'] ?? null) ? $data['librarySize'] : 0,
            payload: $payload,
            exception: isset($data['exception']) && is_string($data['exception']) ? $data['exception'] : null,
            crashPath: isset($data['crashPath']) && is_string($data['crashPath']) ? $data['crashPath'] : null,
            message: isset($data['message']) && is_string($data['message']) ? $data['message'] : '',
            onlyOutcome: is_string($data['onlyOutcome'] ?? null) ? $data['onlyOutcome'] : null,
        );
    }

    public static function success(int $runs, int $features, int $librarySize, ?string $onlyOutcome = null): self
    {
        return new self(
            crashed: false,
            runs: $runs,
            features: $features,
            librarySize: $librarySize,
            message: "Fuzz completed {$runs} runs without crashes (features: {$features}, library: {$librarySize}).",
            onlyOutcome: $onlyOutcome,
        );
    }
}
