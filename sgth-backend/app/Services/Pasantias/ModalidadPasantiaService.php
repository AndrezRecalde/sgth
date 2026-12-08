<?php

namespace App\Services\Pasantias;

use App\Exceptions\ReglaNegocioException;
use App\Models\Pasantias\Modalidad;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Qué modalidades recibe hoy la institución (docs/diseno-pasantias.md, 6.2;
 * D1). La que se apaga deja de ofrecerse al registrar; las pasantías que ya la
 * tienen siguen igual.
 */
class ModalidadPasantiaService
{
    /** @return Collection<int, Modalidad> */
    public function listar(): Collection
    {
        return Modalidad::enOrden()->get();
    }

    /**
     * Enciende o apaga una. Al menos una queda encendida: sin ninguna no se
     * podría registrar a nadie.
     */
    public function cambiar(Modalidad $modalidad, bool $activa, int $userId): Modalidad
    {
        return DB::transaction(function () use ($modalidad, $activa, $userId) {
            // Las cuatro filas, bloqueadas: dos apagados a la vez se ponen en
            // fila, y el segundo ve que ya no queda otra encendida (revisión
            // del #758). Antes los dos pasaban y no quedaba ninguna.
            $filas = Modalidad::query()->orderBy('id')->lockForUpdate()->get();
            $actual = $filas->firstWhere('id', $modalidad->id) ?? $modalidad;

            if (! $activa && $actual->activa
                && $filas->where('activa', true)->where('id', '!=', $actual->id)->isEmpty()) {
                throw new ReglaNegocioException(
                    'Tiene que quedar al menos una modalidad encendida: sin ninguna no se podría registrar a ningún estudiante.'
                );
            }

            $actual->update(['activa' => $activa, 'updated_by' => $userId]);

            return $actual->fresh();
        });
    }
}
