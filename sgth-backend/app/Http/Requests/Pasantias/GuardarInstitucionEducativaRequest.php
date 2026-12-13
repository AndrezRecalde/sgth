<?php

namespace App\Http\Requests\Pasantias;

use App\Enums\TipoInstitucionEducativa;
use App\Models\Pasantias\InstitucionEducativa;
use App\Services\Pasantias\InstitucionEducativaService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Una institución educativa del catálogo (docs/diseno-pasantias.md, 6.8). El
 * nombre no se repite, sin importar mayúsculas ni espacios de más: la base lo
 * vigila también, con un índice sobre `LOWER(TRIM(nombre))`.
 *
 * El país es Ecuador si no se dice otro; una extranjera, como la UNIR, no
 * lleva cantón.
 */
class GuardarInstitucionEducativaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * «ecuador», « Ecuador » o nada son Ecuador. Al corregir sin mandar el país
     * se queda el que tenía.
     */
    protected function prepareForValidation(): void
    {
        $pais = $this->has('pais') ? $this->input('pais') : $this->route('institucion')?->pais;

        if ($pais === null || is_string($pais)) {
            $pais = InstitucionEducativaService::limpiar((string) $pais);
            $this->merge([
                'pais' => $pais === '' || mb_strtolower($pais) === mb_strtolower(InstitucionEducativa::ECUADOR)
                    ? InstitucionEducativa::ECUADOR
                    : mb_strtoupper(mb_substr($pais, 0, 1)).mb_substr($pais, 1),
            ]);
        }
    }

    public function attributes(): array
    {
        return [
            'nombre'    => 'nombre de la institución',
            'siglas'    => 'siglas',
            'tipo'      => 'tipo de institución',
            'pais'      => 'país',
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
            'pais'      => ['required', 'string', 'min:3', 'max:100'],
            'canton_id' => [
                Rule::prohibitedIf(fn () => $this->input('pais') !== InstitucionEducativa::ECUADOR),
                'nullable', 'integer', 'exists:cantones,id',
            ],
            'activa'    => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'tipo.enum'            => 'Elija si es universidad, escuela politécnica, instituto superior o colegio.',
            'canton_id.prohibited' => 'Una institución extranjera no lleva cantón.',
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
                $falla(InstitucionEducativaService::NOMBRE_REPETIDO);
            }
        };
    }
}
