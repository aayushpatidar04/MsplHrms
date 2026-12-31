<?php

namespace App\Models\Concerns;

use LogicException;

/** Rows may be inserted but only the listed workflow columns may change afterwards. */
trait ImmutableRecord
{
    protected static function bootImmutableRecord(): void
    {
        static::updating(function ($model) {
            $illegal = array_diff(array_keys($model->getDirty()), $model->mutableColumns(), ['updated_at']);
            if ($illegal !== []) {
                throw new LogicException(class_basename($model).' is immutable: '.implode(', ', $illegal));
            }
        });
        static::deleting(fn ($model) => throw new LogicException(class_basename($model).' records cannot be deleted.'));
    }

    protected function mutableColumns(): array
    {
        return [];
    }
}
