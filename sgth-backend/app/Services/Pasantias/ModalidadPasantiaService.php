<?php

namespace App\Services\Pasantias;

use App\Exceptions\ReglaNegocioException;
use App\Models\Pasantias\Modalidad;
use Illuminate\Database\Eloquent\Collection;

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
        if (! $activa && $modalidad->activa
            && Modalidad::where('activa', true)->whereKeyNot($modalidad->id)->doesntExist()) {
            throw new ReglaNegocioException(
                'Tiene que quedar al menos una modalidad encendida: sin ninguna no se podría registrar a ningún estudiante.'
            );
        }

        $modalidad->update(['activa' => $activa, 'updated_by' => $userId]);

        return $modalidad->fresh();
    }
}
