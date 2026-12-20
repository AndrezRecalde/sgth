<?php

namespace App\Services\Helpdesk\Proveedor;

use App\Contracts\Helpdesk\EscalamientoProveedorServiceInterface;
use App\Contracts\InventarioTi\MantenimientoServiceInterface;
use App\Enums\EstadoBien;
use App\Enums\EstadoTicket;
use App\Enums\TipoMantenimiento;
use App\Enums\TipoSoporte;
use App\Enums\VeredictoProveedor;
use App\Exceptions\ReglaNegocioException;
use App\Models\Helpdesk\EscalamientoProveedor;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\User;
use App\Services\Helpdesk\Tickets\AvisoTicketService;
use App\Services\Helpdesk\Tickets\TransicionTicket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Escalar un ticket al proveedor de un contrato vigente
 * (docs/diseno-mantenimientos-y-proveedor-tic.md, §4):
 *
 *   asignado / en_proceso ─escalar─► por_proveedor ─recibir─► con_proveedor ─veredicto─► resuelto
 *                                        │                         │
 *                                        └─devolver─► asignado ◄───┘ (no cubierto, sin arreglo)
 *
 * Lo escala quien atiende el ticket, con el diagnóstico de TIC; lo reciben, lo
 * devuelven y lo cierran el administrador del contrato o el Jefe de TIC como
 * suplente (`TicketPolicy::gestionarProveedor`). El técnico se queda en el
 * ticket: acompaña al del proveedor y, si vuelve a TIC, le vuelve a él. El
 * plazo de TIC se detiene mientras está con el proveedor (`TransicionTicket`).
 */
final class EscalamientoProveedorService implements EscalamientoProveedorServiceInterface
{
    public function __construct(
        private readonly TransicionTicket $transicion,
        private readonly AdministradorDelContrato $administradores,
        private readonly AvisoTicketService $avisos,
        private readonly MantenimientoServiceInterface $mantenimientos,
    ) {}

    public function contratosPara(Ticket $ticket, ?int $bienId = null): array
    {
        // El equipo que se eligió al escalar, o el que ya tiene el ticket.
        $delEquipo = $bienId
            ? BienInformatico::whereKey($bienId)->value('contrato_vigencia_id')
            : $ticket->bien?->contrato_vigencia_id;

        $contratos = $this->vigentes()->with('administrador:id,nombre,apellido')->orderBy('proceso')->get();
        // El del equipo aunque haya vencido (observación del 2026-12-20): dice
        // desde cuándo no se puede escalar con él. Escalar lo sigue rechazando.
        if ($delEquipo && ! $contratos->contains('id', $delEquipo)) {
            $vencido = ContratoVigencia::with('administrador:id,nombre,apellido')->find($delEquipo);
            if ($vencido) {
                $contratos->push($vencido);
            }
        }

        return $contratos
            ->map(fn (ContratoVigencia $c) => [
                'id'                     => $c->id,
                'proceso'                => $c->proceso,
                'tipo_contrato'          => $c->tipo_contrato?->value,
                'tipo_contrato_etiqueta' => $c->tipo_contrato?->etiqueta(),
                'proveedor'              => $c->proveedor,
                'fecha_inicio'           => $c->fecha_inicio?->toDateString(),
                'fecha_fin'              => $c->fecha_fin?->toDateString(),
                'vigente'                => $this->esVigente($c),
                'administrador'          => $c->administrador ? trim("{$c->administrador->apellido} {$c->administrador->nombre}") : null,
                'cubre_el_equipo'        => $delEquipo !== null && (int) $delEquipo === $c->id,
                // Con él no se puede escalar: el administrador no recibiría el aviso.
                'aviso_administrador'    => $this->administradores->problema($c),
            ])
            ->sortByDesc('cubre_el_equipo')->values()->all();
    }

    public function escalar(Ticket $ticket, User $user, array $datos): Ticket
    {
        if ($ticket->esActividadRelevante()) {
            throw new ReglaNegocioException("{$ticket->codigo_ticket} es una actividad relevante: no se escala al proveedor.");
        }

        $contrato = $this->vigentes()->find($datos['contrato_vigencia_id']);
        if (! $contrato) {
            throw ValidationException::withMessages(['contrato_vigencia_id' => 'Elija uno de los contratos vigentes.']);
        }
        if ($problema = $this->administradores->problema($contrato)) {
            throw ValidationException::withMessages(['contrato_vigencia_id' => $problema]);
        }
        $administrador = $this->administradores->cuenta($contrato);

        $resultado = $this->transicion->pasar($ticket, EstadoTicket::POR_PROVEEDOR, function (Ticket $t) use ($user, $datos, $contrato) {
            $t->loadMissing('categoria');
            if ($t->categoria?->es_consumibles) {
                throw new ReglaNegocioException('Un pedido de consumibles no se escala al proveedor: lo entrega Bodega o TIC.');
            }
            $bien = $this->equipo($t, $datos);

            $escalamiento = EscalamientoProveedor::create([
                'ticket_id'            => $t->id,
                'contrato_vigencia_id' => $contrato->id,
                'numero'               => $this->siguienteNumero(),
                'diagnostico'          => trim($datos['diagnostico']),
                'escalado_por'         => $user->id,
                'escalado_en'          => now(),
            ]);
            // El nivel 3 es el proveedor (D6 del diseño de TIC).
            $t->forceFill(['nivel' => 3]);

            // Un contrato de servicio puede cubrir equipos que no están ligados a él (§4.2).
            $fuera = (int) $bien->contrato_vigencia_id !== $contrato->id ? ' El equipo no figura en ese contrato.' : '';

            // El diagnóstico queda en el escalamiento: el historial lleva el resumen.
            return "Escalado al proveedor ({$escalamiento->numero}): contrato {$contrato->proceso} ({$contrato->proveedor}).{$fuera}";
        }, delProveedor: true);

        // Después de confirmar, como los demás avisos.
        $this->avisos->alAdministrador($resultado, $administrador);

        return $resultado;
    }

    public function recibir(Ticket $ticket, User $user): Ticket
    {
        return $this->transicion->pasar($ticket, EstadoTicket::CON_PROVEEDOR, function (Ticket $t) use ($user) {
            $e = $this->abierto($t);
            $e->update(['recibido_por' => $user->id, 'recibido_en' => now()]);

            return "Lo recibió {$user->nombre_completo} para gestionarlo con {$e->contrato->proveedor} ({$e->numero}).";
        }, delProveedor: true);
    }

    public function devolver(Ticket $ticket, User $user, string $motivo): Ticket
    {
        return $this->transicion->pasar($ticket, EstadoTicket::ASIGNADO, function (Ticket $t) use ($user, $motivo) {
            // Recibido, el administrador ya lo gestiona: sale con el veredicto (§4.1).
            if ($t->estado !== EstadoTicket::POR_PROVEEDOR) {
                throw new ReglaNegocioException("El ticket {$t->codigo_ticket} ya se recibió: ahora se cierra con el veredicto del proveedor (no cubierto, si no corresponde al contrato).");
            }
            $e = $this->abierto($t);
            $e->update(['devuelto_por' => $user->id, 'devuelto_en' => now(), 'motivo_devolucion' => $motivo]);

            return Str::limit("Devuelto a TIC sin pasar al proveedor ({$e->numero}): {$motivo}", 990);
        }, 'volvio_proveedor', true);
    }

    public function registrarVeredicto(Ticket $ticket, User $user, array $datos, ?UploadedFile $informe = null): Ticket
    {
        $veredicto = VeredictoProveedor::from($datos['veredicto']);
        $destino = $veredicto->resuelve() ? EstadoTicket::RESUELTO : EstadoTicket::ASIGNADO;
        $ruta = null;

        try {
            return $this->transicion->pasar($ticket, $destino, function (Ticket $t) use ($user, $datos, $veredicto, $informe, &$ruta) {
                // El veredicto es de un requerimiento que el administrador recibió.
                if ($t->estado !== EstadoTicket::CON_PROVEEDOR) {
                    throw new ReglaNegocioException("El ticket {$t->codigo_ticket} todavía no se recibe: el administrador del contrato lo recibe antes de registrar el veredicto.");
                }
                $e = $this->abierto($t);
                $atendido = Carbon::parse($datos['atendido_en'])->startOfDay();
                if ($atendido->lt($e->escalado_en->copy()->startOfDay())) {
                    throw ValidationException::withMessages([
                        'atendido_en' => "El proveedor no pudo atenderlo antes de que se escalara, el {$e->escalado_en->format('d/m/Y')}.",
                    ]);
                }
                $resolucion = trim($datos['resolucion_proveedor']);
                if ($informe) {
                    $ruta = $informe->store("helpdesk/proveedor/{$e->id}", 'local')
                        ?: throw new ReglaNegocioException('No se pudo guardar el informe del proveedor. Inténtelo de nuevo.');
                }

                $campos = [
                    'veredicto'            => $veredicto,
                    'resolucion_proveedor' => $resolucion,
                    'atendido_en'          => $atendido->toDateString(),
                    'tecnico_proveedor'    => trim((string) ($datos['tecnico_proveedor'] ?? '')) ?: null,
                    'informe_ruta'         => $ruta,
                    'informe_nombre'       => $informe?->getClientOriginalName(),
                    'veredicto_por'        => $user->id,
                    'veredicto_en'         => now(),
                ];

                if ($veredicto->resuelve()) {
                    // Un correctivo del proveedor, contra el contrato, el día que
                    // atendió (§4.6). El ticket no lleva una solución de TIC
                    // inventada: solo la referencia, para las listas y reportes.
                    $mantenimiento = $this->mantenimientos->registrar([
                        'bien_informatico_id'  => $t->bien_informatico_id,
                        'ticket_id'            => $t->id,
                        'tipo_mantenimiento'   => TipoMantenimiento::CORRECTIVO->value,
                        'realizado_por'        => MantenimientoBien::POR_PROVEEDOR,
                        'contrato_vigencia_id' => $e->contrato_vigencia_id,
                        'fecha_mantenimiento'  => $atendido->toDateString(),
                        'descripcion'          => "{$t->codigo_ticket} ({$e->numero}): {$resolucion}",
                        'estado_equipo'        => $datos['estado_equipo'] ?? null,
                    ]);
                    $campos['mantenimiento_id'] = $mantenimiento->id;
                    $t->forceFill([
                        'solucion' => "Atendido por el proveedor ({$e->numero}).", 'resuelto_en' => now(), 'resuelto_por' => $user->id,
                        'tipo_soporte' => TipoSoporte::CORRECTIVO,
                    ]);
                }
                $e->update($campos);

                $sigue = $veredicto->resuelve() ? 'El mantenimiento del proveedor quedó en la ficha del equipo.' : 'Vuelve al técnico de TIC.';

                // La resolución completa queda en el escalamiento.
                return Str::limit("Veredicto del proveedor ({$e->numero}): {$veredicto->etiqueta()}. {$sigue} {$resolucion}", 990);
            }, $veredicto->resuelve() ? 'resuelto' : 'volvio_proveedor', true);
        } catch (\Throwable $error) {
            // Lo que no quedó registrado no deja su archivo.
            if ($ruta) {
                Storage::disk('local')->delete($ruta);
            }
            throw $error;
        }
    }

    public function rutaInforme(EscalamientoProveedor $escalamiento): ?string
    {
        return $escalamiento->informe_ruta && Storage::disk('local')->exists($escalamiento->informe_ruta)
            ? $escalamiento->informe_ruta
            : null;
    }

    /** Vigente mientras no haya pasado su fin; sin fin, se da por vigente (como `ContratoVigenciaResource`). */
    private function vigentes(): Builder
    {
        return ContratoVigencia::query()->where(fn (Builder $q) => $q->whereNull('fecha_fin')->orWhere('fecha_fin', '>=', today()));
    }

    /** La misma regla que `vigentes()`, para uno ya leído. */
    private function esVigente(ContratoVigencia $c): bool
    {
        return $c->fecha_fin === null || $c->fecha_fin->greaterThanOrEqualTo(today());
    }

    /**
     * El equipo que atenderá el proveedor: el requerimiento lo nombra y su
     * mantenimiento queda en la ficha. Si el ticket no lo tiene, se indica al escalar.
     *
     * @param  array<string, mixed>  $datos
     */
    private function equipo(Ticket $t, array $datos): BienInformatico
    {
        if (! empty($datos['bien_informatico_id'])) {
            $t->forceFill(['bien_informatico_id' => (int) $datos['bien_informatico_id'], 'motivo_sin_equipo' => null]);
        }
        $bien = $t->bien_informatico_id ? BienInformatico::find($t->bien_informatico_id) : null;
        if (! $bien) {
            throw ValidationException::withMessages([
                'bien_informatico_id' => 'Indique el equipo del inventario que atenderá el proveedor: el requerimiento lo nombra y su mantenimiento queda en la ficha.',
            ]);
        }
        if ($bien->estado_operativo === EstadoBien::DADO_DE_BAJA) {
            throw ValidationException::withMessages(['bien_informatico_id' => 'El equipo está dado de baja: no se escala al proveedor.']);
        }

        return $bien;
    }

    /** El escalamiento abierto del ticket, bloqueado con él. */
    private function abierto(Ticket $t): EscalamientoProveedor
    {
        return EscalamientoProveedor::with('contrato')->where('ticket_id', $t->id)->abiertos()->lockForUpdate()->first()
            ?? throw new ReglaNegocioException("El ticket {$t->codigo_ticket} no tiene un requerimiento abierto con el proveedor.");
    }

    /** RP-AAAA-NNNN, con el candado de aviso de los demás folios. */
    private function siguienteNumero(): string
    {
        $anio = (int) now()->format('Y');
        DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ["requerimiento_proveedor_{$anio}"]);

        $ultimo = EscalamientoProveedor::where('numero', 'like', "RP-{$anio}-%")->max('numero');
        $secuencial = $ultimo ? ((int) substr($ultimo, -4)) + 1 : 1;

        return sprintf('RP-%d-%04d', $anio, $secuencial);
    }
}
