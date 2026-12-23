<?php

declare(strict_types=1);

namespace Fuzz\Exceptions;

use NunoMaduro\Collision\Contracts\RenderableOnCollisionEditor;
use RuntimeException;

final class FuzzException extends RuntimeException implements RenderableOnCollisionEditor
{
    use HighlightsFuzzCall;
}
