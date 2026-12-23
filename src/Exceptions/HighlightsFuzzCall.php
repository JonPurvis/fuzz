<?php

declare(strict_types=1);

namespace Fuzz\Exceptions;

use Fuzz\FuzzCall;
use Whoops\Exception\Frame;

/**
 * Has Pest show the test that started the run, instead of this package's code.
 *
 * @internal
 */
trait HighlightsFuzzCall
{
    public function toCollisionEditor(): Frame
    {
        foreach ($this->getTrace() as $frame) {
            if (($frame['class'] ?? null) === FuzzCall::class && isset($frame['file'], $frame['line'])) {
                return new Frame(['file' => $frame['file'], 'line' => $frame['line']]);
            }
        }

        return new Frame(['file' => $this->getFile(), 'line' => $this->getLine()]);
    }
}
