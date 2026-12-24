<?php

namespace App\Casts;

use App\Support\Vault;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** Encrypted text; with "json" an encrypted list. */
class Sealed implements CastsAttributes
{
    public function __construct(private readonly string $as = 'text') {}

    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        $plain = Vault::open($value);

        return $this->as === 'json' && $plain !== null ? json_decode($plain, true, flags: JSON_THROW_ON_ERROR) : $plain;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return Vault::seal($this->as === 'json' && $value !== null ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : $value);
    }
}
