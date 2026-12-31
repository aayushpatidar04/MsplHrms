<?php

namespace App\Models;

use App\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Attributes are never filled straight from a request: controllers pass only
 * the columns that the resource definition declares editable.
 */
abstract class BaseModel extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return $date->format('Y-m-d\TH:i:s\Z');
    }

    public function label(): string
    {
        foreach (['name', 'title', 'code', 'subject'] as $column) {
            if (! empty($this->getAttributes()[$column] ?? null)) {
                return (string) $this->getAttribute($column);
            }
        }

        return class_basename($this).' #'.$this->getKey();
    }
}
