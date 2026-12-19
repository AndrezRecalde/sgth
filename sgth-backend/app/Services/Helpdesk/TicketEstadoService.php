<?php

namespace App\Services\Helpdesk;

use App\Contracts\Helpdesk\TicketEstadoServiceInterface;
use App\Contracts\InventarioTi\BajaServiceInterface;
use App\Contracts\InventarioTi\MantenimientoServiceInterface;
use App\Enums\EstadoTicket;
use App\Enums\Permiso;
use App\Enums\TipoSoporte;
use App\Exceptions\ReglaNegocioException;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\ComentarioTicket;
use App\Models\Helpdesk\EncuestaSatisfaccion;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\BienInformatico;
use App\Models\User;
use App\Services\Helpdesk\Sla\SlaTicket;
use App\Services\Helpdesk\Tickets\AvisoTicketService;
use App\Services\Helpdesk\Tickets\TicketCarga;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El trámite de un ticket (docs/diseno-subsistema-tic.md, 4.3; fase 3.1):
 *
 *   abierto ─asignar─► asignado ─tomar─► en_proceso ─resolver─► resuelto ─confirmar─► cerrado
 *                          ▲                │  ▲                     │
 *                          └──escalar───────┘  └── reanudar ◄─ pendiente_usuario
 *                          └──────────── reabrir ◄────────────────────┘
 *   y anulado, por duplicado o mal registrado, mientras no esté resuelto.
 *
 * Antes `cambiarEstado` aceptaba cualquier texto y el SLA escribía estados que
 * no existían. Cada cambio deja su historial: quién, cuándo y por qué. Desde
 * la fase 3.5 avisa por correo al técnico (asignado, reabierto) y al
 * solicitante (le preguntan, se resolvió).
 */
final class TicketEstadoService implements TicketEstadoServiceInterface
{
    /** De qué estado se puede pasar a cuáles. */
    public const TRANSICIONES = [
        'abierto'           => ['asignado', 'en_proceso', 'anulado'],
        'asignado'          => ['asignado', 'en_proceso', 'abierto', 'anulado'],
        'en_proceso'        => ['pendiente_usuario', 'resuelto', 'asignado', 'abierto', 'anulado'],
        'pendiente_usuario' => ['en_proceso', 'resuelto', 'anulado'],
        'resuelto'          => ['cerrado', 'asignado', 'abierto'],
        'cerrado'           => [],
        'anulado'           => [],
    ];

    /**
     * Una actividad relevante (2026-12-14) se cierra al resolverla: no espera
     * la confirmación del jefe ni lleva encuesta, y no se le avisa por correo.
     */
    public const CIERRE_DE_ACTIVIDAD = 'Se cerró sola: una actividad relevante no espera confirmación.';

    public function __construct(
        private readonly TicketCarga $carga,
        private readonly MantenimientoServiceInterface $mantenimientos,
        private readonly SlaTicket $sla,
        private readonly AvisoTicketService $avisos,
        private readonly BajaServiceInterface $bajas,
    ) {}

    public function asignar(Ticket $ticket, array $datos): Ticket
    {
        return $this->pasar($ticket, EstadoTicket::ASIGNADO, function (Ticket $t) use ($datos) {
            $tecnico = isset($datos['tecnico_id']) ? $this->tecnico((int) $datos['tecnico_id']) : null;
            $t->update(array_filter([
                'tecnico_id'    => $tecnico?->id,
                'unidad_tic_id' => $datos['unidad_tic_id'] ?? null,
                'prioridad'     => $datos['prioridad'] ?? null,
            ], fn ($v) => $v !== null));

            if (! $t->tecnico_id) {
                throw ValidationException::withMessages(['tecnico_id' => 'Elija el técnico que lo atiende.']);
            }
            // Otra prioridad, otro plazo: se recalcula desde el alta. Una
            // actividad relevante no tiene plazo.
            if ($t->wasChanged('prioridad') && ! $t->esActividadRelevante()) {
                $this->sla->aplicar($t);
            }

            return 'Asignado a ' . ($tecnico ?? $t->tecnico)->nombre_completo . '.';
        }, 'asignado');
    }

    public function tomar(Ticket $ticket, User $tecnico): Ticket
    {
        return $this->pasar($ticket, EstadoTicket::EN_PROCESO, function (Ticket $t) use ($tecnico) {
            // Lo que nadie tiene lo reparte el coordinador (2026-11-06): el
            // técnico toma solo lo que le asignaron.
            if (! $tecnico->can(Permiso::ASIGNAR_TICKET->value) && (int) $t->tecnico_id !== (int) $tecnico->id) {
                throw new ReglaNegocioException($t->tecnico_id
                    ? 'Este ticket lo tiene otro técnico.'
                    : 'Este ticket todavía no está asignado: lo reparte el coordinador de la mesa de ayuda.');
            }
            $t->forceFill(['tecnico_id' => $tecnico->id]);
            $this->sla->marcarRespuesta($t);

            return null;
        });
    }

    public function pedirInformacion(Ticket $ticket, User $tecnico, string $pregunta): Ticket
    {
        $this->noEnActividad($ticket, 'no espera la respuesta de un usuario: escriba en la conversación lo que necesite');

        return $this->pasar($ticket, EstadoTicket::PENDIENTE_USUARIO, function (Ticket $t) use ($tecnico, $pregunta) {
            ComentarioTicket::create(['ticket_id' => $t->id, 'user_id' => $tecnico->id, 'comentario' => $pregunta, 'es_interno' => false]);
            $this->sla->marcarRespuesta($t);

            return 'Se pidió información al usuario; el SLA queda en pausa.';
        }, 'pendiente');
    }

    public function reanudar(Ticket $ticket, User $user): Ticket
    {
        return $this->pasar($ticket, EstadoTicket::EN_PROCESO, fn () => 'El usuario respondió.');
    }

    public function resolver(Ticket $ticket, User $tecnico, array $datos): Ticket
    {
        $actividad = $ticket->esActividadRelevante();
        $resuelto = $this->pasar($ticket, EstadoTicket::RESUELTO, function (Ticket $t) use ($tecnico, $datos) {
            // Qué hizo TIC (2026-12-19): lo dice el técnico, que es quien vio el
            // equipo. Los de mantenimiento lo dejan en la ficha, con el mismo
            // tipo, en cualquier categoría salvo la de consumibles (5.4c). Ya no
            // hay interruptor «Registrar el mantenimiento» que olvidar apagar.
            $tipo = TipoSoporte::from($datos['tipo_soporte']);
            $mantenimiento = $tipo->mantenimiento();
            $t->forceFill(['solucion' => $datos['solucion'], 'resuelto_en' => now(), 'resuelto_por' => $tecnico->id, 'tipo_soporte' => $tipo]);
            $this->sla->marcarRespuesta($t);
            $t->loadMissing('categoria');
            $deConsumibles = (bool) ($t->categoria?->es_consumibles ?? false);
            if ($mantenimiento && $deConsumibles) {
                throw ValidationException::withMessages(['tipo_soporte' => 'Un pedido de consumibles no deja mantenimiento: elija otro tipo de soporte.']);
            }
            // La pone el sistema al cerrar con la entrega; a mano, solo si TIC
            // entregó de lo que guarda, en un pedido de consumibles.
            if ($tipo === TipoSoporte::ENTREGA_CONSUMIBLES && ! $deConsumibles) {
                throw ValidationException::withMessages(['tipo_soporte' => 'La entrega de consumibles es solo para los pedidos de consumibles.']);
            }
            $deHardware = ($t->categoria?->es_hardware ?? false) && ! ($t->categoria?->es_consumibles ?? false);
            $sinEquipo = $this->equipoAtendido($t, $datos, $deHardware, $mantenimiento !== null);

            $detalle = $sinEquipo ? "Resuelto sin equipo del inventario: {$sinEquipo}" : null;
            if ($mantenimiento) {
                $this->mantenimientos->registrar([
                    'bien_informatico_id' => $t->bien_informatico_id,
                    'ticket_id'           => $t->id,
                    'tipo_mantenimiento'  => $mantenimiento->value,
                    'realizado_por'       => 'tic',
                    'fecha_mantenimiento' => now()->toDateString(),
                    'tecnico_id'          => $tecnico->id,
                    'descripcion'         => "{$t->codigo_ticket}: {$datos['solucion']}",
                    'estado_equipo'       => $datos['estado_equipo'] ?? null,
                ]);
                $detalle = 'Resuelto; el mantenimiento quedó en la ficha del equipo.';
            }

            // El equipo que no tiene arreglo (2026-12-16): la baja se propone
            // aquí mismo, ligada al ticket, y espera al jefe de TIC como la que
            // sale de la ficha. Si no se puede (ya tiene una propuesta, está de
            // baja), no se resuelve: todo va en la misma transacción.
            if (! empty($datos['proponer_baja'])) {
                if (! $t->bien_informatico_id) {
                    throw ValidationException::withMessages(['proponer_baja' => 'Para proponer la baja, indique el equipo del inventario que se atendió.']);
                }
                $baja = $this->bajas->proponer([
                    'bien_informatico_id' => $t->bien_informatico_id,
                    'ticket_id'           => $t->id,
                    'motivo'              => $datos['baja_motivo'],
                    'diagnostico'         => $datos['baja_diagnostico'],
                    'recomendacion'       => $datos['baja_recomendacion'] ?? null,
                    'fecha_informe'       => now()->toDateString(),
                ]);
                $detalle = trim(($detalle ?? 'Resuelto.') . " Se propuso la baja del equipo ({$baja->numero()}).");
            }

            return $detalle;
        }, $actividad ? null : 'resuelto');

        if (! $actividad) {
            return $resuelto;
        }

        return $this->pasar($resuelto, EstadoTicket::CERRADO, function (Ticket $t) {
            $t->update(['fecha_cierre' => now()]);

            return self::CIERRE_DE_ACTIVIDAD;
        });
    }

    /**
     * El equipo atendido al resolver (2026-11-05). Para el servidor es
     * opcional; un ticket de hardware —con la categoría con que se cierra, no
     * la de apertura— no se resuelve sin decir qué equipo se atendió o por qué
     * no es uno del inventario. Así nadie elige cualquier equipo para cerrar.
     * Devuelve el motivo cuando se resuelve sin equipo.
     *
     * Un mantenimiento (2026-12-19) pide el equipo en cualquier categoría, y
     * sin la salida de «no es del inventario»: queda en su ficha.
     *
     * @param  array<string, mixed>  $datos
     */
    private function equipoAtendido(Ticket $t, array $datos, bool $deHardware, bool $esMantenimiento): ?string
    {
        if (! empty($datos['bien_informatico_id'])) {
            if (! BienInformatico::whereKey($datos['bien_informatico_id'])->exists()) {
                throw ValidationException::withMessages(['bien_informatico_id' => 'Ese equipo no está en el inventario.']);
            }
            $t->forceFill(['bien_informatico_id' => (int) $datos['bien_informatico_id'], 'motivo_sin_equipo' => null]);
        }
        if ($t->bien_informatico_id) {
            return null;
        }
        if ($esMantenimiento) {
            throw ValidationException::withMessages(['bien_informatico_id' => 'Indique el equipo del inventario que se atendió: el mantenimiento queda en su ficha.']);
        }
        if (! $deHardware) {
            return null;
        }

        $motivo = trim((string) ($datos['motivo_sin_equipo'] ?? ''));
        if ($motivo === '') {
            throw ValidationException::withMessages([
                'bien_informatico_id' => 'Indique el equipo atendido, o marque que no es un equipo del inventario y diga por qué.',
            ]);
        }
        $t->forceFill(['motivo_sin_equipo' => $motivo]);

        return $motivo;
    }

    /**
     * Corregir la categoría de un ticket mal clasificado (2026-11-05,
     * pregunta 10): quien lo atiende, con un motivo que queda en la línea de
     * tiempo. La subunidad y el plazo pasan a ser los de la nueva categoría,
     * contados desde que se abrió. El problema frecuente con que se abrió no
     * cambia: el reporte de uso muestra lo que el servidor eligió.
     */
    public function cambiarCategoria(Ticket $ticket, int $categoriaId, string $motivo): Ticket
    {
        $this->noEnActividad($ticket, 'no lleva categoría');

        DB::transaction(function () use ($ticket, $categoriaId, $motivo) {
            $t = Ticket::with('categoria')->lockForUpdate()->findOrFail($ticket->id);
            if (! in_array($t->estado->value, EstadoTicket::enCurso(), true)) {
                throw new ReglaNegocioException("El ticket {$t->codigo_ticket} está " . mb_strtolower($t->estado->etiqueta()) . ': ya no se cambia su categoría.');
            }

            $nueva = CategoriaTicket::where('activa', true)->find($categoriaId);
            if (! $nueva) {
                throw ValidationException::withMessages(['categoria_id' => 'Elija una categoría activa.']);
            }
            if ($nueva->id === $t->categoria_id) {
                throw ValidationException::withMessages(['categoria_id' => 'El ticket ya tiene esa categoría.']);
            }

            $anterior = $t->categoria?->nombre ?? 'sin categoría';
            $t->categoria_id = $nueva->id;
            $t->setRelation('categoria', $nueva);
            if ($nueva->unidad_tic_id) {
                $t->unidad_tic_id = $nueva->unidad_tic_id;
            }
            $this->sla->aplicar($t);
            $t->save();

            $this->carga->anotar($t, $t->estado, "Categoría: {$anterior} → {$nueva->nombre}. {$motivo}");
        });

        return $this->carga->cargar($ticket->id);
    }

    /**
     * La entrega de lo que despachó Bodega cierra el ticket «Consumibles» (5.4c):
     * se resuelve con lo entregado y se cierra sin esperar la confirmación,
     * porque el servidor firmó la recepción en la solicitud. Si nadie lo había
     * tomado, pasa antes por «en proceso» a nombre de quien entrega.
     */
    public function cerrarConEntrega(Ticket $ticket, User $user, string $solucion): Ticket
    {
        $ticket = $this->carga->cargar($ticket->id);
        if ($ticket->estado->final()) {
            return $ticket;
        }

        if (in_array($ticket->estado, [EstadoTicket::ABIERTO, EstadoTicket::ASIGNADO], true)) {
            $ticket = $this->pasar($ticket, EstadoTicket::EN_PROCESO, function (Ticket $t) use ($user) {
                $t->forceFill(['tecnico_id' => $t->tecnico_id ?? $user->id]);
                $this->sla->marcarRespuesta($t);

                return null;
            });
        }
        if ($ticket->estado !== EstadoTicket::RESUELTO) {
            $ticket = $this->pasar($ticket, EstadoTicket::RESUELTO, function (Ticket $t) use ($user, $solucion) {
                // El único tipo de soporte que pone el sistema (2026-12-19).
                $t->forceFill(['solucion' => $solucion, 'resuelto_en' => now(), 'resuelto_por' => $user->id, 'tipo_soporte' => TipoSoporte::ENTREGA_CONSUMIBLES]);
                $this->sla->marcarRespuesta($t);

                return 'Resuelto con la entrega de lo que despachó Bodega.';
            });
        }

        return $this->pasar($ticket, EstadoTicket::CERRADO, function (Ticket $t) {
            $t->update(['fecha_cierre' => now()]);

            return 'Se cerró con la entrega: el servidor firmó la recepción en la solicitud a bodega.';
        }, 'resuelto');
    }

    public function confirmar(Ticket $ticket, ?int $calificacion, ?string $comentario): Ticket
    {
        return $this->pasar($ticket, EstadoTicket::CERRADO, function (Ticket $t) use ($calificacion, $comentario) {
            $t->update(['fecha_cierre' => now()]);
            if ($calificacion) {
                EncuestaSatisfaccion::create([
                    'ticket_id' => $t->id, 'calificacion' => $calificacion, 'comentarios' => $comentario, 'fecha_respuesta' => now(),
                ]);
            }

            return $calificacion ? "El usuario confirmó la solución y la calificó con {$calificacion} de 5." : 'El usuario confirmó la solución.';
        });
    }

    public function reabrir(Ticket $ticket, User $user, string $motivo): Ticket
    {
        // Vuelve a quien lo resolvió; si ya no está, a la cola.
        $destino = $ticket->tecnico_id ? EstadoTicket::ASIGNADO : EstadoTicket::ABIERTO;

        return $this->pasar($ticket, $destino, function (Ticket $t) use ($user, $motivo) {
            $t->forceFill([
                'reabierto_veces' => $t->reabierto_veces + 1, 'resuelto_en' => null, 'resuelto_por' => null,
                'minutos_pausados' => 0, 'alerta_sla_en' => null, 'sla_vencido_en' => null,
            ]);
            // Corre un plazo nuevo desde que se reabre.
            $this->sla->aplicar($t, now());
            ComentarioTicket::create(['ticket_id' => $t->id, 'user_id' => $user->id, 'comentario' => "No quedó resuelto: {$motivo}", 'es_interno' => false]);

            return $motivo;
        }, $ticket->tecnico_id ? 'reabierto' : null);
    }

    public function escalar(Ticket $ticket, int $nivel, string $motivo, ?int $tecnicoId): Ticket
    {
        $this->noEnActividad($ticket, 'no se escala: si hace falta, la reasigna quien reparte');
        $destino = $tecnicoId ? EstadoTicket::ASIGNADO : EstadoTicket::ABIERTO;

        return $this->pasar($ticket, $destino, function (Ticket $t) use ($nivel, $motivo, $tecnicoId) {
            if ($nivel <= $t->nivel) {
                throw ValidationException::withMessages(['nivel' => "El ticket ya está en el nivel {$t->nivel}: se escala a uno mayor."]);
            }
            $tecnico = $tecnicoId ? $this->tecnico($tecnicoId) : null;
            $t->update(['nivel' => $nivel, 'tecnico_id' => $tecnico?->id]);

            return "Escalado al nivel {$nivel}" . ($tecnico ? " con {$tecnico->nombre_completo}" : ', de vuelta a la cola') . ": {$motivo}";
        }, $tecnicoId ? 'asignado' : null);
    }

    public function anular(Ticket $ticket, User $user, string $motivo): Ticket
    {
        // El solicitante solo anula el suyo mientras nadie lo ha tomado. Una
        // actividad relevante mal registrada la anula también quien la tiene.
        $suActividad = $ticket->esActividadRelevante() && (int) $ticket->tecnico_id === (int) $user->id;
        if (! $user->can(Permiso::ASIGNAR_TICKET->value) && ! $suActividad && $ticket->estado !== EstadoTicket::ABIERTO) {
            throw new ReglaNegocioException('El ticket ya lo está atendiendo TIC: pida que lo anulen allá, o responda en la conversación.');
        }

        return $this->pasar($ticket, EstadoTicket::ANULADO, function (Ticket $t) use ($user, $motivo) {
            $t->update(['anulado_en' => now(), 'anulado_por' => $user->id, 'motivo_anulacion' => $motivo]);

            return $motivo;
        });
    }

    public function vincularBien(Ticket $ticket, ?int $bienId): Ticket
    {
        if ($ticket->estado->final()) {
            throw new ReglaNegocioException('El ticket ya está cerrado.');
        }
        if ($bienId && ! BienInformatico::whereKey($bienId)->exists()) {
            throw ValidationException::withMessages(['bien_informatico_id' => 'Ese equipo no está en el inventario.']);
        }

        $ticket->update(['bien_informatico_id' => $bienId]);

        return $this->carga->cargar($ticket->id);
    }

    /**
     * Bloquea el ticket, comprueba que la transición exista, aplica el cambio
     * y lo anota. `$cambio` devuelve el detalle del historial.
     */
    private function pasar(Ticket $ticket, EstadoTicket $destino, callable $cambio, ?string $aviso = null): Ticket
    {
        DB::transaction(function () use ($ticket, $destino, $cambio) {
            $t = Ticket::lockForUpdate()->findOrFail($ticket->id);
            $anterior = $t->estado;

            if (! in_array($destino->value, self::TRANSICIONES[$anterior->value], true)) {
                throw new ReglaNegocioException(
                    "El ticket {$t->codigo_ticket} está " . mb_strtolower($anterior->etiqueta()) . ': no puede pasar a ' . mb_strtolower($destino->etiqueta()) . '.'
                );
            }

            $detalle = $cambio($t);
            // La primera vez que tiene dueño: asignado, o tomado por quien
            // reparte. Reasignar no la cambia (2026-11-06).
            if ($t->tecnico_id && ! $t->asignado_en) {
                $t->forceFill(['asignado_en' => now()]);
            }
            // Esperando al usuario, el reloj del SLA se detiene (4.3).
            if ($anterior === EstadoTicket::PENDIENTE_USUARIO && $destino !== EstadoTicket::PENDIENTE_USUARIO) {
                $this->sla->reanudar($t);
            } elseif ($destino === EstadoTicket::PENDIENTE_USUARIO) {
                $this->sla->pausar($t);
            }
            $t->update(['estado' => $destino]);
            $this->carga->anotar($t, $anterior, $detalle);
        });

        $resultado = $this->carga->cargar($ticket->id);
        // Después de confirmar: un correo no sale de un cambio que se deshizo.
        if ($aviso) {
            $this->avisos->enviar($resultado, $aviso);
        }

        return $resultado;
    }

    /** Los pasos de la atención a un usuario que una actividad relevante no tiene. */
    private function noEnActividad(Ticket $ticket, string $porque): void
    {
        if ($ticket->esActividadRelevante()) {
            throw new ReglaNegocioException("{$ticket->codigo_ticket} es una actividad relevante: {$porque}.");
        }
    }

    /** Solo atiende quien gestiona tickets. */
    private function tecnico(int $id): User
    {
        $tecnico = User::where('activo', true)->find($id);
        if (! $tecnico || ! $tecnico->can(Permiso::GESTIONAR_TICKETS->value)) {
            throw ValidationException::withMessages(['tecnico_id' => 'Ese usuario no atiende tickets de TIC.']);
        }

        return $tecnico;
    }
}
