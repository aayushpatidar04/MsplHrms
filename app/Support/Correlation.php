<?php

namespace App\Support;

use Illuminate\Support\Str;

final class Correlation
{
    private static ?string $id = null;

    public static function id(): string
    {
        return self::$id ??= (string) Str::uuid();
    }

    public static function set(?string $id): string
    {
        return self::$id = $id && preg_match('/^[A-Za-z0-9-]{8,40}$/', $id) ? $id : (string) Str::uuid();
    }
}
