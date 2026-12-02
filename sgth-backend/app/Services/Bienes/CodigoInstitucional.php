<?php

namespace App\Services\Bienes;

/**
 * El código institucional de un bien, que asigna Activos Fijos y Bodega.
 * Olympo lo escribe con ceros a la izquierda («001774») y el Excel de TIC pudo
 * guardarlo sin ellos («1774»): para cruzarlos se comparan sin los ceros.
 */
final class CodigoInstitucional
{
    /** «001774», «1774» y « 1774 » dan «1774»; «000000» da «0». */
    public static function normalizar(string $codigo): string
    {
        $sinCeros = ltrim(trim($codigo), '0');

        return $sinCeros === '' ? '0' : $sinCeros;
    }

    public static function iguales(?string $uno, ?string $otro): bool
    {
        return filled($uno) && filled($otro) && self::normalizar($uno) === self::normalizar($otro);
    }
}
