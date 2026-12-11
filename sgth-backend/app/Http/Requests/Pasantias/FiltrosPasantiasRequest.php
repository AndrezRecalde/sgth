<?php

namespace App\Http\Requests\Pasantias;

use App\Enums\ModalidadPasantia;
use App\Enums\SituacionPasantia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Los filtros del listado de pasantías (docs/diseno-pasantias.md, 6.10). Los
 * usan el listado y su Excel, para que el Excel traiga lo mismo que se ve; el
 * Excel no pagina y no mira `per_page`.
 */
class FiltrosPasantiasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'buscar'                   => ['nullable', 'string', 'max:100'],
            'situacion'                => ['nullable', Rule::enum(SituacionPasantia::class)],
            'modalidad'                => ['nullable', Rule::enum(ModalidadPasantia::class)],
            'institucion_educativa_id' => ['nullable', 'integer'],
            'convenio_id'              => ['nullable', 'integer'],
            'unidad_administrativa_id' => ['nullable', 'integer'],
            'desde'                    => ['nullable', 'date'],
            'hasta'                    => ['nullable', 'date'],
            'per_page'                 => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function attributes(): array
    {
        return [
            'buscar'                   => 'búsqueda',
            'situacion'                => 'situación',
            'institucion_educativa_id' => 'institución educativa',
            'convenio_id'              => 'convenio',
            'unidad_administrativa_id' => 'unidad administrativa',
            'per_page'                 => 'cantidad por página',
        ];
    }
}
