<?php

namespace App\Http\Requests\Expediente;

use App\Enums\MotivoSubrogacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * La subrogación por ley del Viceprefecto que Talento Humano registra a mano
 * (fase 4.1b). La licencia y las vacaciones que concede el Consejo la preparan
 * solas (desde el 2026-12-02 también las vacaciones); esta es para las demás
 * ausencias del Prefecto, o para cuando no se pudo preparar. Que pase de tres
 * días lo valida AutoridadElectaService.
 *
 * Los motivos son los de una autoridad electa. La comisión de servicios no
 * está: es una figura de los servidores (LOSEP, Art. 30), y al Prefecto no se
 * le concede. Se ofrecía hasta el 2026-12-07. Un viaje o una gestión
 * institucional que lo aleja más de tres días va como «otro», con su oficio.
 */
class RegistrarSubrogacionPorLeyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fecha_inicio'      => ['required', 'date'],
            'fecha_fin'         => ['required', 'date', 'after:fecha_inicio'],
            'motivo'            => ['required', Rule::in(array_map(fn (MotivoSubrogacion $m) => $m->value, [
                MotivoSubrogacion::VACACIONES, MotivoSubrogacion::LICENCIA, MotivoSubrogacion::ENFERMEDAD,
                MotivoSubrogacion::OTRO,
            ]))],
            // El oficio que comunica la ausencia o la resolución del Consejo [TH 6].
            'resolucion_numero' => ['required', 'string', 'max:100'],
            'observacion'       => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'resolucion_numero' => 'oficio o resolución',
            'motivo'            => 'motivo de la ausencia',
        ];
    }

    public function messages(): array
    {
        return [
            'motivo.in' => 'El motivo de la ausencia del Prefecto es vacaciones, licencia, enfermedad u otro: '
                .'la comisión de servicios es de los servidores (LOSEP, Art. 30), no de una autoridad electa.',
        ];
    }
}
