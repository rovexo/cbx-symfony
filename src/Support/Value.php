<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Support;

use Stringable;

/**
 * Reads a value nobody vouches for (a column of a row, a value of the session, a setting, an option of a command)
 * as a text or as a number. A text, a number, true and false are read the way PHP's own casts read them; what is
 * neither (null, an array, an object without a text) is '' or 0, without a warning.
 */
class Value
{
    public static function text(mixed $value): string
    {
        return (\is_scalar($value) || $value instanceof Stringable) ? (string) $value : '';
    }

    public static function int(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }

    public static function float(mixed $value): float
    {
        return \is_scalar($value) ? (float) $value : 0.0;
    }
}
