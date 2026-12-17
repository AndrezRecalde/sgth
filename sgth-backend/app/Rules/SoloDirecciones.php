<?php

namespace App\Rules;

use App\Models\Estructura\UnidadAdministrativa;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * La unidad —o cada una de las unidades— tiene que ser una dirección activa.
 *
 * En el GADPE la constatación física y el preventivo se hacen a la dirección
 * entera, que trae sus subunidades. Antes se podía elegir una subunidad suelta,
 * o la institución entera, que es lo mismo que no acotar (2026-12-17). Acepta
 * un id o una lista de ids, y el error queda en el campo, no en cada elemento.
 */
final class SoloDirecciones implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = collect(is_array($value) ? $value : [$value])
            ->filter(fn ($id) => is_int($id) || (is_string($id) && ctype_digit($id)))
            ->map(fn ($id) => (int) $id)
            ->unique();

        $direcciones = UnidadAdministrativa::whereIn('id', $ids)
            ->where('nivel', UnidadAdministrativa::NIVEL_DIRECCION)
            ->where('estado', true)
            ->count();

        if ($direcciones !== $ids->count()) {
            $fail(is_array($value)
                ? 'Elija solo direcciones: cada una incluye sus subunidades.'
                : 'Elija una dirección: incluye sus subunidades.');
        }
    }
}
