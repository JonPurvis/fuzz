<?php

declare(strict_types=1);

namespace Fuzz\Support;

use Closure;
use Fuzz\Exceptions\FuzzException;
use Laravel\SerializableClosure\SerializableClosure;
use Laravel\SerializableClosure\Serializers\Native;
use Laravel\SerializableClosure\UnsignedSerializableClosure;
use Pest\Contracts\HasPrintableTestCaseName;
use ReflectionFunction;

final class TargetSerializer
{
    public function serialize(Closure $target): string
    {
        return $this->serializeDetached($this->withoutBoundThis($this->detachFromTest($target)));
    }

    public function unserialize(string $payload): Closure
    {
        $result = unserialize($payload);

        if ($result instanceof UnsignedSerializableClosure) {
            return $result->getClosure();
        }

        throw new FuzzException('Unable to unserialize fuzz target closure.');
    }

    public function write(string $path, Closure $target): void
    {
        if (file_put_contents($path, $this->serialize($target)) === false) {
            throw new FuzzException("Unable to write target payload [{$path}].");
        }
    }

    public function read(string $path): Closure
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new FuzzException("Unable to read target payload [{$path}].");
        }

        return $this->unserialize($contents);
    }

    /**
     * Serializes with every closure that the target captures detached from the test
     * too. The library only offers a global hook for this, so put it back afterwards.
     */
    private function serializeDetached(Closure $target): string
    {
        $previous = Native::$transformUseVariables;

        Native::$transformUseVariables = fn (array $variables): array => array_map(
            fn (mixed $value): mixed => $value instanceof Closure ? $this->detachFromTest($value) : $value,
            $previous instanceof Closure ? (array) $previous($variables) : $variables,
        );

        try {
            // The app under test may have set a signing key, which the worker doesn't have.
            // Only this package reads the payload back, so it doesn't need a signature.
            return serialize(SerializableClosure::unsigned($target));
        } finally {
            Native::$transformUseVariables = $previous;
        }
    }

    /**
     * Closures written inside a Pest test are scoped to a test case class that Pest
     * generates at runtime, which does not exist in the isolated worker.
     */
    private function detachFromTest(Closure $closure): Closure
    {
        $scope = (new ReflectionFunction($closure))->getClosureScopeClass();

        if ($scope?->implementsInterface(HasPrintableTestCaseName::class) !== true) {
            return $closure;
        }

        return $this->rebind(static fn (): ?Closure => $closure->bindTo(null, null));
    }

    private function withoutBoundThis(Closure $closure): Closure
    {
        if ((new ReflectionFunction($closure))->getClosureThis() === null) {
            return $closure;
        }

        return $this->rebind(static fn (): ?Closure => $closure->bindTo(null));
    }

    /**
     * PHP refuses to unbind a closure that uses $this: it warns and returns null.
     *
     * @param  Closure(): ?Closure  $bind
     */
    private function rebind(Closure $bind): Closure
    {
        set_error_handler(static fn (): bool => true, E_WARNING);

        try {
            $closure = $bind();
        } finally {
            restore_error_handler();
        }

        return $closure ?? throw new FuzzException(
            'Fuzz targets must not use $this. Use a function (string $input): void { ... } '
            ."that does not need the test case, or Closure::fromCallable([SomeClass::class, 'method'])."
        );
    }
}
