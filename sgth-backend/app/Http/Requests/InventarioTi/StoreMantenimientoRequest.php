<?php

namespace App\Http\Requests\InventarioTi;

use App\Enums\EstadoBien;
use App\Enums\EstadoTicket;
use App\Enums\Permiso;
use App\Enums\TipoMantenimiento;
use App\Models\Helpdesk\Ticket;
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
            // «Es del ticket…» (2026-12-15): el que se resolvió sin mantenimiento.
            'ticket_id'            => ['nullable', 'integer', $this->ticketQueLoLleva(...)],
        ];
    }

    /**
     * Se liga solo al ticket del mismo equipo, resuelto en los últimos
     * `DIAS_TICKET_RECIENTE` días y sin mantenimiento: el que ya dejó uno no
     * lleva otro, que es justo el duplicado que el aviso quiere evitar.
     */
    private function ticketQueLoLleva(string $atributo, mixed $valor, \Closure $fail): void
    {
        $ticket = Ticket::withCount(['mantenimientos as vigentes' => fn ($q) => $q->vigentes()])->find($valor);
        $dias = MantenimientoBien::DIAS_TICKET_RECIENTE;

        if (! $ticket || (int) $ticket->bien_informatico_id !== (int) $this->input('bien_informatico_id')) {
            $fail('Ese ticket no es de este equipo.');
        } elseif (! in_array($ticket->estado, [EstadoTicket::RESUELTO, EstadoTicket::CERRADO], true)
            || ! $ticket->resuelto_en || $ticket->resuelto_en->lt(now()->subDays($dias))) {
            $fail("Se liga solo a un ticket de este equipo resuelto en los últimos {$dias} días.");
        } elseif ($ticket->vigentes > 0) {
            $fail("El ticket {$ticket->codigo_ticket} ya dejó su mantenimiento: si es el mismo trabajo, no hace falta registrarlo otra vez.");
        }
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
            'ticket_id'            => 'ticket',
        ];
    }
}
