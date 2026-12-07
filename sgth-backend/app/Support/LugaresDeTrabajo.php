<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Los tres lugares de trabajo de la institución (Talento Humano, 2026-09-29).
 *
 * Espeja `sgth-frontend/src/features/expediente/utils/lugaresDeTrabajo.ts`:
 * allí están las opciones de los formularios, que guardan el NOMBRE tal cual
 * en `lugar_trabajo`. Si se agrega un lugar, se agrega en los dos sitios.
 *
 * El campo vivió como texto libre antes de la lista, así que hay contratos con
 * «edificio central», con espacios de más o sin tildes. Para compararlos se
 * normalizan los dos lados, en PHP con `normalizar()` y en la base con `sql()`,
 * que tienen que dar lo mismo.
 */
final class LugaresDeTrabajo
{
    /** @var list<string> */
    public const NOMBRES = [
        'Edificio Central',
        'Edificio del Dispensario Médico',
        'San Mateo',
    ];

    /** Sin espacios de más, en minúsculas y sin tildes. */
    public static function normalizar(string $lugar): string
    {
        return Str::of($lugar)->squish()->ascii()->lower()->value();
    }

    /**
     * Los tres nombres, ya normalizados.
     *
     * @return list<string>
     */
    public static function normalizados(): array
    {
        return array_map(self::normalizar(...), self::NOMBRES);
    }

    /**
     * La misma normalización que `normalizar()`, como expresión SQL sobre una
     * columna de PostgreSQL. Las tildes se quitan ANTES de pasar a minúsculas:
     * así `lower()` solo ve ASCII y no depende del idioma con que se creó la
     * base.
     *
     * `$columna` es siempre un nombre escrito en el código, nunca algo que
     * venga de la petición.
     */
    public static function sql(string $columna): string
    {
        return "lower(translate(btrim(regexp_replace({$columna}, '\\s+', ' ', 'g')), "
            . "'áéíóúüñÁÉÍÓÚÜÑ', 'aeiouunAEIOUUN'))";
    }
}
