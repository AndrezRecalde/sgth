<?php

namespace App\Support;

/**
 * Un cargo del catálogo escrito para la persona que lo ocupa: «Prefecto/a
 * Provincial» firmado por una prefecta es «Prefecta Provincial».
 *
 * El catálogo de cargos nombra el puesto, no a quien lo ocupa, y por eso lleva
 * la «/a». En un documento firmado por una persona concreta la doble forma se
 * leía como un formulario sin llenar (revisión de los PDF de Acciones de
 * Personal, M3; el usuario decidió resolverlo con el género, 2026-12-08).
 *
 * Se resuelve al imprimir y no al sellar: así vale también para lo ya emitido,
 * y el dato sellado no cambia. Sin género registrado, el texto vuelve tal cual:
 * no se adivina.
 */
final class CargoSegunGenero
{
    public static function escribir(?string $texto, ?string $genero): ?string
    {
        if ($texto === null || ! in_array($genero, ['femenino', 'masculino'], true)) {
            return $texto;
        }

        $femenino = $genero === 'femenino';

        // Una palabra seguida de «/a» o «/A»; la letra después de la barra dice
        // si se escribe en mayúscula.
        return preg_replace_callback(
            '/(\p{L}+)\/([aA])(?!\p{L})/u',
            function (array $m) use ($femenino): string {
                [, $palabra, $a] = $m;

                if (! $femenino) {
                    return $palabra;
                }

                // «Prefecto/a» → Prefecta y «Jefe/a» → Jefa: la vocal final se
                // cambia. «Director/a» → Directora y «Concejal/a» → Concejala:
                // a la consonante se le añade.
                $ultima = mb_strtolower(mb_substr($palabra, -1));

                return in_array($ultima, ['o', 'e'], true)
                    ? mb_substr($palabra, 0, -1).$a
                    : $palabra.$a;
            },
            $texto,
        );
    }
}
