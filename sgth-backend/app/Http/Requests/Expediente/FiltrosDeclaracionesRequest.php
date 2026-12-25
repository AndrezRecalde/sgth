<?php

namespace App\Http\Requests\Expediente;

use App\Enums\EstadoDeclaracion;
use App\Enums\TipoDeclaracion;
use App\Enums\TipoNombramiento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Los filtros de las declaraciones juramentadas de todos los servidores. */
class FiltrosDeclaracionesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'desde'    => ['nullable', 'date_format:Y-m-d'],
            'hasta'    => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'tipo'     => ['nullable', Rule::enum(TipoDeclaracion::class)],
            'vinculo'  => ['nullable', Rule::enum(TipoNombramiento::class)],
            'estado'   => ['nullable', Rule::enum(EstadoDeclaracion::class)],
            'buscar'   => ['nullable', 'string', 'max:100'],
            'page'     => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['desde' => 'fecha desde', 'hasta' => 'fecha hasta', 'vinculo' => 'vínculo', 'buscar' => 'búsqueda'];
    }
}
