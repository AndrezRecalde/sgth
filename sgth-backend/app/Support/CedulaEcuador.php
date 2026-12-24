<?php

namespace App\Support;

/**
 * El dígito verificador de la cédula ecuatoriana: el décimo sale de los nueve
 * anteriores (módulo 10), así que un número mal tecleado casi siempre deja de
 * coincidir.
 *
 * Solo sirve para avisar, nunca para rechazar. Es la misma regla que
 * `lib/cedula.ts` del frontend.
 */
final class CedulaEcuador
{
    /** ¿Está completa, pero su último dígito no corresponde a los demás? */
    public static function pareceMalEscrita(?string $cedula): bool
    {
        return $cedula !== null
            && preg_match('/^\d{10}$/', $cedula) === 1
            && ! self::verificadorCorrecto(array_map('intval', str_split($cedula)));
    }

    /**
     * Coeficientes 2,1,2,1…; los productos mayores a 9 restan 9.
     *
     * @param  list<int>  $digitos  los diez de la cédula, o los de un RUC de persona natural
     */
    public static function verificadorCorrecto(array $digitos): bool
    {
        $suma = 0;
        for ($i = 0; $i < 9; $i++) {
            $producto = $digitos[$i] * ($i % 2 === 0 ? 2 : 1);
            $suma += $producto > 9 ? $producto - 9 : $producto;
        }

        return (10 - $suma % 10) % 10 === $digitos[9];
    }
}
