<?php

namespace App\Models;

use LogicException;

/** Written once. A mistake is put right with another row. */
trait AppendOnly
{
    protected static function bootAppendOnly(): void
    {
        static::updating(fn () => throw new LogicException('This is only added to, never changed.'));
        static::deleting(fn () => throw new LogicException('This is only added to, never deleted.'));
    }
}
