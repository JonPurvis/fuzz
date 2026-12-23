<?php

declare(strict_types=1);

namespace Fuzz\Exceptions;

use NunoMaduro\Collision\Contracts\RenderableOnCollisionEditor;
use PHPUnit\Framework\AssertionFailedError;

final class FuzzCrashException extends AssertionFailedError implements RenderableOnCollisionEditor
{
    use HighlightsFuzzCall;
}
