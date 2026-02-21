<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores monetary values as integer cents in the database.
 * Application code works with float reais (e.g. 148.49),
 * while the DB stores integer centavos (e.g. 14849).
 */
class MoneyCast implements CastsAttributes
{
    /**
     * DB (int cents) → PHP (float reais).
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?float
    {
        if ($value === null) {
            return null;
        }

        return (int)$value / 100;
    }

    /**
     * PHP (float reais) → DB (int cents).
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        if ($value === null) {
            return null;
        }

        return (int)round((float)$value * 100);
    }
}