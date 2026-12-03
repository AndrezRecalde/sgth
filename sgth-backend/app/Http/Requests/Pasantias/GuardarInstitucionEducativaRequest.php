<?php

namespace App\Http\Requests\Pasantias;

use App\Enums\TipoInstitucionEducativa;
use App\Services\Pasantias\InstitucionEducativaService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Una institución educativa del catálogo (docs/diseno-pasantias.md, 6.8). El
 * nombre no se repite, sin importar mayúsculas ni espacios de más: la base lo
 * vigila también, con un índice sobre `LOWER(TRIM(nombre))`.
 */
class GuardarInstitucionEducativaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function attributes(): array
    {
        return [
            'nombre'    => 'nombre de la institución',
            'siglas'    => 'siglas',
            'tipo'      => 'tipo de institución',
            'canton_id' => 'cantón',
            'activa'    => 'activa',
        ];
    }

    public function rules(): array
    {
        $id = $this->route('institucion')?->id;

        return [
            'nombre'    => ['required', 'string', 'min:3', 'max:200', $this->nombreUnico($id)],
            'siglas'    => ['nullable', 'string', 'max:30'],
            'tipo'      => ['required', Rule::enum(TipoInstitucionEducativa::class)],
            'canton_id' => ['nullable', 'integer', 'exists:cantones,id'],
            'activa'    => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'tipo.enum' => 'Elija si es universidad, escuela politécnica, instituto superior o colegio.',
        ];
    }

    private function nombreUnico(?int $id): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falla) use ($id) {
            if (! is_string($valor)) {
                return;
            }

            $existe = DB::table('instituciones_educativas')
                ->whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower(InstitucionEducativaService::limpiar($valor))])
                ->when($id, fn ($q) => $q->where('id', '!=', $id))
                ->exists();

            if ($existe) {
                $falla('Ya hay una institución educativa con ese nombre.');
            }
        };
    }
}
