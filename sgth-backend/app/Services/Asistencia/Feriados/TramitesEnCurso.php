<?php

namespace App\Services\Asistencia\Feriados;

use App\Enums\EstadoPermiso;
use App\Enums\EstadoSumario;
use App\Enums\EstadoTicket;
use App\Enums\EstadoVacacion;
use App\Models\Asistencia\PermisoServidor;
use App\Models\Asistencia\Vacacion;
use App\Models\Disciplinario\Sumario;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Helpdesk\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Los trámites en curso con un día dentro de su plazo (docs/diseno-feriados.md,
 * sección 5). Su fecha ya está guardada y no se recalcula (D5): la pantalla
 * «Feriados» dice cuántos son antes de cambiar ese día.
 *
 * Solo los que guardan su fecha. Los que la calculan al consultarla —viáticos,
 * la notificación y la resolución de un sumario, pasantías— se mueven solos.
 */
final class TramitesEnCurso
{
    /**
     * Cuántos hay de cada uno con alguno de esos días en su plazo. Mover un
     * descanso cambia dos: el que deja de serlo y el nuevo.
     *
     * @param  non-empty-list<CarbonInterface>  $dias
     * @return array{permisos: int, vacaciones: int, ingresos: int, sumarios: int, tickets: int}
     */
    public function conAlguno(array $dias): array
    {
        $contar = fn (Builder $tramites, callable $enPlazo): int => $tramites
            ->where(function (Builder $q) use ($dias, $enPlazo) {
                foreach ($dias as $dia) {
                    $q->orWhere(fn (Builder $w) => $enPlazo($w, $dia->toDateString()));
                }
            })
            ->count();

        return [
            // Los días hábiles se cuentan desde el siguiente al del permiso.
            'permisos' => $contar(
                PermisoServidor::where('estado', EstadoPermiso::PENDIENTE->value),
                fn (Builder $q, string $dia) => $q->whereDate('fecha', '<', $dia)->whereDate('vence_en', '>=', $dia),
            ),
            // El regreso es el primer día hábil después del fin. Un feriado
            // dentro de las vacaciones no las mueve: son días calendario.
            'vacaciones' => $contar(
                Vacacion::where('estado', EstadoVacacion::AUTORIZADA->value),
                fn (Builder $q, string $dia) => $q->whereDate('fecha_fin', '<', $dia)->whereDate('fecha_retorno', '>=', $dia),
            ),
            // El plazo corre desde que rige o desde el registro, lo que sea después.
            'ingresos' => $contar(
                MovimientoPersonal::query()->sinPosesion(),
                fn (Builder $q, string $dia) => $q->whereDate('fecha_efectiva', '<', $dia)
                    ->whereDate('fecha_registro', '<', $dia)
                    ->whereDate('presentacion_vence_el', '>=', $dia),
            ),
            'sumarios' => $contar(
                Sumario::where('estado', EstadoSumario::EN_PRUEBA->value),
                fn (Builder $q, string $dia) => $q->whereRaw('COALESCE(fecha_notificacion, fecha_apertura) < ?', [$dia])
                    ->whereDate('fecha_termino_prueba', '>=', $dia),
            ),
            // En horas, así que el día en que se abre ya cuenta.
            'tickets' => $contar(
                Ticket::whereIn('estado', EstadoTicket::enCurso()),
                fn (Builder $q, string $dia) => $q->whereDate('created_at', '<=', $dia)->whereDate('fecha_vencimiento_sla', '>=', $dia),
            ),
        ];
    }
}
