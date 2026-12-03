<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

/**
 * Пара колонок name / normalized_name. normalized_name выводится из name и руками не выставляется:
 * мутатор срабатывает при любой записи name (create, fill, присваивание), поэтому колонки не разойдутся.
 */
trait HasNormalizedName
{
    /**
     * Единая формула: лишние пробелы схлопываются, буквы — в нижний регистр.
     * Ею же FormRequest'ы проверяют уникальность до записи в базу.
     */
    public static function normalizeName(string $name): string
    {
        return Str::lower(Str::squish($name));
    }

    /**
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): array => [
                'name' => Str::squish($value),
                'normalized_name' => self::normalizeName($value),
            ],
        );
    }
}
