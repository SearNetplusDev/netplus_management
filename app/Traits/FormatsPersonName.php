<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Casts\Attribute;

trait FormatsPersonName
{
    /**
     * Normaliza un nombre o apellido.
     *
     * Ejemplo: "JUAN ALBERTO GARCIA" => "Juan Alberto Garcia".
     *
     * @param string|null $value
     * @return string|null
     */
    public static function formatName(?string $value): ?string
    {
        if ($value === null) return null;

        $value = preg_replace('/\s+/u', ' ', trim($value));

        return mb_convert_case(mb_strtolower($value, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * Define los atributos que serán formateados.
     *
     * @return Attribute
     */
    protected function formattedName(): Attribute
    {
        return Attribute::make(
            set: fn(?string $value) => self::formatName($value),
        );
    }
}
