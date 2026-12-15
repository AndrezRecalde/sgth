<?php

namespace App\Http\Requests\InventarioTi;

use App\Enums\EstadoBien;
use App\Enums\Permiso;
use App\Enums\TipoMantenimiento;
use App\Models\InventarioTi\MantenimientoBien;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Registrar un mantenimiento (fase 1.5). La fecha es obligatoria: solo los que
 * vinieron del Excel de TIC no la tienen. El número de soporte del sistema
 * antiguo ya no se acepta (2026-12-12: el sistema anterior quedó obsoleto);
 * los de antes siguen en el historial.
 */
final class StoreMantenimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // El acceso lo resuelve el permiso de la ruta.
    }

    protected function prepareForValidation(): void
    {
        foreach (['descripcion', 'soporte_anterior'] as $campo) {
            if (is_string($this->input($campo))) {
                $valor = trim($this->input($campo));
                $this->merge([$campo => $valor === '' ? null : $valor]);
            }
        }
    }

    /**
     * El jefe y el coordinador registran el de cualquier técnico y de cualquier
     * fecha. El técnico (2026-12-14), solo el suyo, o el del proveedor, y de
     * este mes: lo anterior ya va en informes de actividades entregados.
     */
    private function controla(): bool
    {
        return (bool) $this->user()?->can(Permiso::GESTIONAR_INVENTARIO_TI->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $controla = $this->controla();
        $deEsteMes = $controla ? [] : ['after_or_equal:' . now()->startOfMonth()->toDateString()];
        $suNombre = $controla ? [] : [function (string $atributo, mixed $valor, \Closure $fail) {
            if ($valor !== null && (int) $valor !== (int) $this->user()->id) {
                $fail('Usted registra solo sus mantenimientos: el de otro técnico lo registra el jefe de TIC o el coordinador.');
            }
        }];

        return [
            'bien_informatico_id'  => ['required', 'integer', Rule::exists('bienes_informaticos', 'id')->whereNull('deleted_at')],
            'tipo_mantenimiento'   => ['required', Rule::enum(TipoMantenimiento::class)],
            'realizado_por'        => ['required', Rule::in([MantenimientoBien::POR_TIC, MantenimientoBien::POR_PROVEEDOR])],
            'contrato_vigencia_id' => ['nullable', 'integer', Rule::exists('contratos_vigencia', 'id')->whereNull('deleted_at')],
            'fecha_mantenimiento'  => ['required', 'date', 'before_or_equal:today', ...$deEsteMes],
            'tecnico_id'           => ['nullable', 'integer', 'exists:users,id', ...$suNombre],
            'descripcion'          => ['required', 'string', 'min:5', 'max:2000'],
            'costo'                => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'soporte_anterior'     => ['nullable', 'prohibited'],
            // En qué estado queda el equipo. «disponible» o «en_uso» es «vuelve al
            // servicio»: la ficha pone el que toca por la custodia.
            'estado_equipo'        => ['nullable', Rule::enum(EstadoBien::class)->only([
                EstadoBien::DISPONIBLE, EstadoBien::EN_USO, EstadoBien::EN_MANTENIMIENTO, EstadoBien::EN_GARANTIA,
            ])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'soporte_anterior.prohibited'        => SinSoporteAnterior::MENSAJE,
            'fecha_mantenimiento.after_or_equal' => 'La fecha debe ser de este mes: uno anterior lo registra el jefe de TIC o el coordinador.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'tipo_mantenimiento'   => 'tipo de mantenimiento',
            'realizado_por'        => 'quién lo hizo',
            'contrato_vigencia_id' => 'contrato de vigencia',
            'fecha_mantenimiento'  => 'fecha',
            'tecnico_id'           => 'técnico',
            'descripcion'          => 'qué se hizo',
            'soporte_anterior'     => 'número de soporte anterior',
            'estado_equipo'        => 'estado en que queda el equipo',
        ];
    }
}
