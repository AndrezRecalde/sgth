<?php

namespace App\Services\Helpdesk;

use App\Contracts\Helpdesk\TicketEstadoServiceInterface;
use App\Contracts\Helpdesk\TicketServiceInterface;
use App\Enums\CanalTicket;
use App\Enums\EstadoBien;
use App\Enums\EstadoTicket;
use App\Enums\Permiso;
use App\Enums\PrioridadTicket;
use App\Enums\TipoMantenimiento;
use App\Exceptions\ReglaNegocioException;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\ComentarioTicket;
use App\Models\Helpdesk\ProblemaFrecuente;
use App\Models\Helpdesk\TecnicoDtic;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\AsignacionBien;
use App\Models\InventarioTi\BienInformatico;
use App\Models\User;
use App\Services\Helpdesk\Sla\SlaTicket;
use App\Services\Helpdesk\Tickets\JefeDeTic;
use App\Services\Helpdesk\Tickets\TicketCarga;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Abrir tickets y su conversación (docs/diseno-subsistema-tic.md, 4.2 y 5.3;
 * fase 3.1). El trámite está en `TicketEstadoService`.
 *
 * Lo que se arregló al rehacerlo: crear un ticket daba 500 (no llenaba el
 * solicitante ni el tipo), el folio era `TIC-` y un `uniqid()`, y un ticket de
 * hardware dejaba un mantenimiento «correctivo» registrado al abrirse, antes de
 * que nadie lo revisara. Ahora el mantenimiento se registra al resolverlo.
 */
final class TicketService implements TicketServiceInterface
{
    public function __construct(
        private readonly TicketEstadoServiceInterface $estados,
        private readonly TicketCarga $carga,
        private readonly SlaTicket $sla,
        private readonly SubunidadesTic $subunidades,
        private readonly JefeDeTic $jefeDeTic,
    ) {}

    public function listar(User $user, array $filtros): LengthAwarePaginator
    {
        $vista = $filtros['vista'] ?? null;

        return Ticket::visiblesPara($user)
            ->with(TicketCarga::LISTADO)
            // «Mis tickets» del Portal: los que abrió, aunque además atienda.
            // Las actividades relevantes que pidió el Jefe de TIC no: las ve
            // en la bandeja (2026-12-14).
            ->when(! empty($filtros['propios']), fn (Builder $q) => $q->where('solicitante_id', $user->servidor_id ?? 0)->deAtencion())
            ->when(($filtros['tipo'] ?? null) === 'atencion', fn (Builder $q) => $q->deAtencion())
            ->when(($filtros['tipo'] ?? null) === Ticket::ACTIVIDAD_RELEVANTE, fn (Builder $q) => $q->actividadesRelevantes())
            ->when($vista === 'sin_asignar', fn (Builder $q) => $q->whereNull('tecnico_id')->whereIn('estado', EstadoTicket::enCurso()))
            ->when($vista === 'mios', fn (Builder $q) => $q->where('tecnico_id', $user->id)->whereIn('estado', EstadoTicket::enCurso()))
            // En la bandeja, «En curso» es lo que ya tiene técnico: lo que nadie
            // tiene está en «Sin asignar» y las pestañas no se repiten
            // (2026-11-06). En «Mis tickets» del Portal, todo lo suyo sin resolver.
            ->when($vista === 'en_curso', fn (Builder $q) => $q->whereIn('estado', EstadoTicket::enCurso())
                ->when(empty($filtros['propios']), fn (Builder $c) => $c->whereNotNull('tecnico_id')))
            ->when($vista === 'vencidos', fn (Builder $q) => $q->vencidos())
            ->when($vista === 'resueltos', fn (Builder $q) => $q->where('estado', EstadoTicket::RESUELTO))
            ->when($vista === 'cerrados', fn (Builder $q) => $q->whereIn('estado', [EstadoTicket::CERRADO, EstadoTicket::ANULADO]))
            ->when($filtros['estado'] ?? null, fn (Builder $q, $e) => $q->where('estado', $e))
            ->when($filtros['categoria_id'] ?? null, fn (Builder $q, $c) => $q->where('categoria_id', $c))
            ->when($filtros['prioridad'] ?? null, fn (Builder $q, $p) => $q->where('prioridad', $p))
            ->when($filtros['unidad_tic_id'] ?? null, fn (Builder $q, $u) => $q->where('unidad_tic_id', $u))
            ->when($filtros['tecnico_id'] ?? null, fn (Builder $q, $t) => $q->where('tecnico_id', $t))
            ->when($filtros['bien_informatico_id'] ?? null, fn (Builder $q, $b) => $q->where('bien_informatico_id', $b))
            // Por fecha de apertura, los dos días incluidos (2026-12-12).
            ->when($filtros['desde'] ?? null, fn (Builder $q, $d) => $q->where('created_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, $h) => $q->where('created_at', '<=', Carbon::parse($h)->endOfDay()))
            ->when(trim((string) ($filtros['search'] ?? '')), function (Builder $q, string $s) {
                $t = "%{$s}%";
                $q->where(fn (Builder $w) => $w->where('codigo_ticket', 'ilike', $t)->orWhere('asunto', 'ilike', $t)
                    ->orWhereHas('solicitante', fn (Builder $sv) => $sv->where('cedula', 'ilike', $t)
                        ->orWhereRaw("concat(apellido, ' ', nombre) ilike ?", [$t])
                        ->orWhereRaw("concat(nombre, ' ', apellido) ilike ?", [$t])));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min(max((int) ($filtros['per_page'] ?? 20), 1), 100));
    }

    public function obtener(int $id): Ticket
    {
        return $this->carga->cargar($id);
    }

    public function resumen(User $user): array
    {
        $base = fn () => Ticket::visiblesPara($user);

        return [
            'sin_asignar' => $base()->whereNull('tecnico_id')->whereIn('estado', EstadoTicket::enCurso())->count(),
            'mios'        => $base()->where('tecnico_id', $user->id)->whereIn('estado', EstadoTicket::enCurso())->count(),
            'en_curso'    => $base()->whereNotNull('tecnico_id')->whereIn('estado', EstadoTicket::enCurso())->count(),
            'vencidos'    => $base()->vencidos()->count(),
            'resueltos'   => $base()->where('estado', EstadoTicket::RESUELTO)->count(),
        ];
    }

    public function crear(User $user, array $datos, ?UploadedFile $archivo = null): Ticket
    {
        $porTic = ! empty($datos['servidor_id']);
        $solicitanteId = $porTic ? (int) $datos['servidor_id'] : $user->servidor_id;
        if (! $solicitanteId) {
            throw new ReglaNegocioException('Su usuario no está vinculado a un expediente: pida a TIC que registre el ticket a su nombre.');
        }

        // «Es un mantenimiento» (2026-12-18): el solicitante lo pone el equipo.
        $mantenimiento = $porTic && ! empty($datos['tipo_mantenimiento']) ? TipoMantenimiento::from($datos['tipo_mantenimiento']) : null;
        $sinCustodio = $mantenimiento && $this->exigirSolicitanteDelMantenimiento((int) $datos['bien_informatico_id'], $solicitanteId);

        $solicitante = Servidor::findOrFail($solicitanteId);
        $problema = $this->problemaElegido($datos);
        if ($problema) {
            $datos = $this->desdeProblema($problema, $datos);
        }
        $categoria = CategoriaTicket::where('activa', true)->findOrFail($datos['categoria_id']);
        if (! empty($datos['bien_informatico_id']) && ! $porTic) {
            $this->exigirEquipoPropio($solicitante->id, (int) $datos['bien_informatico_id']);
        }

        $ticket = DB::transaction(function () use ($user, $datos, $porTic, $solicitante, $categoria, $problema, $archivo, $mantenimiento, $sinCustodio) {
            $ticket = Ticket::create([
                'codigo_ticket'       => $this->siguienteFolio(),
                'solicitante_id'      => $solicitante->id,
                'tipo_ticket'         => $datos['tipo_ticket'] ?? 'incidente',
                'categoria_id'        => $categoria->id,
                'problema_frecuente_id' => $problema?->id,
                'estado'              => EstadoTicket::ABIERTO,
                // La prioridad la pone TIC: al registrar, o de antemano en el
                // problema frecuente. Quien abre desde el Portal no la elige.
                'prioridad'           => ($porTic ? ($datos['prioridad'] ?? null) : null)
                    ?? $problema?->prioridad
                    ?? PrioridadTicket::MEDIA,
                'canal'               => $porTic ? CanalTicket::TIC : CanalTicket::PORTAL,
                'asunto'              => $datos['asunto'],
                'descripcion'         => $datos['descripcion'],
                'bien_informatico_id' => $datos['bien_informatico_id'] ?? null,
                'tipo_mantenimiento'  => $mantenimiento,
                'cierra_al_resolver'  => $sinCustodio,
                'unidad_tic_id'       => $categoria->unidad_tic_id,
                'nivel'               => 1,
                'registrado_por'      => $user->id,
            ]);
            $this->sla->aplicar($ticket);
            $ticket->save();
            $this->carga->anotar($ticket, null, match (true) {
                $mantenimiento !== null => "Registrado por TIC: mantenimiento {$mantenimiento->etiqueta()} del equipo.",
                $porTic                 => 'Registrado por TIC.',
                default                 => null,
            });

            if ($archivo) {
                $this->guardarComentario($ticket, $user, 'Archivo adjunto al abrir el ticket.', false, $archivo);
            }

            return $ticket;
        });

        // Registrado ya asignado por quien reparte (2026-12-14): el paso de
        // siempre, con su historial y el aviso al técnico. Que el técnico
        // sirva lo comprobó la validación.
        if ($porTic && ! empty($datos['tecnico_id'])) {
            return $this->estados->asignar($ticket, ['tecnico_id' => (int) $datos['tecnico_id']]);
        }

        return $this->obtener($ticket->id);
    }

    /**
     * El solicitante de un mantenimiento (2026-12-18, D4): el custodio del
     * equipo, que lo ve en el Portal y confirma; o, si el equipo no tiene
     * custodio (bodega de TIC), el Jefe de TIC, y entonces el ticket se cierra
     * al resolverlo. El formulario lo llena solo; aquí se comprueba, para que
     * nadie lo pida a nombre de otro. Devuelve si el equipo no tiene custodio.
     */
    private function exigirSolicitanteDelMantenimiento(int $bienId, int $solicitanteId): bool
    {
        $bien = BienInformatico::with('asignacionVigente.servidor')->findOrFail($bienId);
        if ($bien->estado_operativo === EstadoBien::DADO_DE_BAJA) {
            throw ValidationException::withMessages(['bien_informatico_id' => 'El equipo está dado de baja: ya no se le piden mantenimientos.']);
        }

        $custodio = $bien->asignacionVigente?->servidor;
        $esperado = $custodio ?? $this->jefeDeTic->en(now()->toDateString())
            ?? throw new ReglaNegocioException('El equipo no tiene custodio y la Unidad de TIC no tiene jefe en la estructura orgánica: Talento Humano debe registrarlo antes de pedir el mantenimiento.');

        if ((int) $esperado->id !== $solicitanteId) {
            throw ValidationException::withMessages(['servidor_id' => $custodio
                ? "El mantenimiento lo pide el custodio del equipo, {$custodio->nombre_completo}."
                : "El equipo no tiene custodio: el mantenimiento lo pide el Jefe de TIC, {$esperado->nombre_completo}."]);
        }

        return $custodio === null;
    }

    /**
     * Una actividad relevante (2026-12-14): lo que el Jefe de la Unidad de TIC
     * le pidió al técnico, de palabra o por escrito. Queda a
     * nombre de quien la registra, con el jefe como solicitante, sin SLA y en
     * proceso. Si ya la hizo, se registra hecha y cerrada, con el día en que
     * la hizo, que es el que lleva el informe de Actividades de soporte.
     *
     * @param  array<string, mixed>  $datos
     */
    public function registrarActividad(User $user, array $datos, ?UploadedFile $archivo = null): Ticket
    {
        $pedidoEn = Carbon::parse($datos['pedido_en']);
        $jefe = $this->jefeDeTic->en($pedidoEn->toDateString())
            ?? throw new ReglaNegocioException('La Unidad de TIC no tiene jefe en la estructura orgánica: Talento Humano debe registrarlo antes de anotar actividades relevantes.');
        if ((int) $jefe->id === (int) $user->servidor_id) {
            throw new ReglaNegocioException('Usted es quien pide las actividades relevantes: la registra el técnico que la realiza.');
        }

        $realizadaEn = ! empty($datos['realizada']) ? Carbon::parse($datos['realizada_en']) : null;

        $ticket = DB::transaction(function () use ($user, $datos, $archivo, $jefe, $pedidoEn, $realizadaEn) {
            $ticket = Ticket::create([
                'codigo_ticket'       => $this->siguienteFolio(),
                'solicitante_id'      => $jefe->id,
                'tipo_ticket'         => Ticket::ACTIVIDAD_RELEVANTE,
                'estado'              => EstadoTicket::EN_PROCESO,
                'prioridad'           => PrioridadTicket::MEDIA,
                'canal'               => CanalTicket::TIC,
                'referencia_pedido'   => $datos['referencia_pedido'] ?? null,
                'pedido_en'           => $pedidoEn->toDateString(),
                'asunto'              => $datos['asunto'],
                'descripcion'         => $datos['descripcion'],
                'bien_informatico_id' => $datos['bien_informatico_id'] ?? null,
                // Su área de TIC, la de su ficha de técnico si la tiene.
                'unidad_tic_id'       => TecnicoDtic::where('user_id', $user->id)->value('unidad_tic_id'),
                'nivel'               => 1,
                'tecnico_id'          => $user->id,
                'asignado_en'         => now(),
                'registrado_por'      => $user->id,
            ]);
            $this->carga->anotar($ticket, null, "Actividad relevante que pidió {$jefe->nombre_completo} el {$pedidoEn->format('d/m/Y')}.");

            if ($archivo) {
                $this->guardarComentario($ticket, $user, 'Archivo adjunto al registrar la actividad.', false, $archivo);
            }

            if ($realizadaEn) {
                // La hora solo ordena el informe: la de ahora si fue hoy, el
                // mediodía si fue otro día.
                $cuando = $realizadaEn->isToday() ? now() : $realizadaEn->copy()->setTime(12, 0);
                $ticket->update(['estado' => EstadoTicket::RESUELTO, 'solucion' => $datos['solucion'], 'resuelto_en' => $cuando, 'resuelto_por' => $user->id]);
                $this->carga->anotar($ticket, EstadoTicket::EN_PROCESO, "La realizó el {$realizadaEn->format('d/m/Y')}; se registró ya hecha.");
                $ticket->update(['estado' => EstadoTicket::CERRADO, 'fecha_cierre' => now()]);
                $this->carga->anotar($ticket, EstadoTicket::RESUELTO, TicketEstadoService::CIERRE_DE_ACTIVIDAD);
            }

            return $ticket;
        });

        return $this->obtener($ticket->id);
    }

    public function comentar(Ticket $ticket, User $user, string $texto, bool $interno, ?UploadedFile $archivo = null): ComentarioTicket
    {
        if ($ticket->estado->final()) {
            throw new ReglaNegocioException("El ticket {$ticket->codigo_ticket} está " . mb_strtolower($ticket->estado->etiqueta()) . ': ya no recibe mensajes.');
        }

        $esSolicitante = $user->servidor_id && (int) $user->servidor_id === (int) $ticket->solicitante_id;
        $comentario = DB::transaction(function () use ($ticket, $user, $texto, $interno, $archivo, $esSolicitante) {
            // Escribirle al usuario cuenta como la primera respuesta de TIC.
            if (! $interno && ! $esSolicitante) {
                $this->sla->marcarRespuesta($ticket);
                $ticket->save();
            }

            return $this->guardarComentario($ticket, $user, $texto, $interno, $archivo);
        });

        // La respuesta del solicitante devuelve el ticket a quien lo atiende.
        if (! $interno && $esSolicitante && $ticket->estado === EstadoTicket::PENDIENTE_USUARIO) {
            $this->estados->reanudar($ticket, $user);
        }

        return $comentario->load('user:id,usuario_ti,email,servidor_id', 'user.servidor:id,nombre,apellido');
    }

    public function rutaArchivo(ComentarioTicket $comentario): ?string
    {
        return $comentario->archivo_ruta && Storage::disk('local')->exists($comentario->archivo_ruta)
            ? $comentario->archivo_ruta
            : null;
    }

    public function catalogos(?User $usuario = null): array
    {
        // La subunidad de cada técnico (D6), para repartir. Quien
        // está pausado en la configuración no se propone.
        $fichas = TecnicoDtic::get(['user_id', 'unidad_tic_id', 'estado'])->keyBy('user_id');
        // Lo que cada técnico tiene en curso, solo para quien reparte: el
        // Portal también lee este catálogo y no tiene por qué ver la carga de
        // TIC (plan de correcciones de Tecnologías, PR 3).
        $carga = $usuario?->can(Permiso::ASIGNAR_TICKET->value)
            ? Ticket::whereIn('estado', EstadoTicket::enCurso())->whereNotNull('tecnico_id')
                ->selectRaw('tecnico_id, count(*) as total')->groupBy('tecnico_id')->pluck('total', 'tecnico_id')
            : null;

        return [
            'categorias'  => CategoriaTicket::where('activa', true)->orderBy('nombre')
                ->get(['id', 'nombre', 'es_hardware', 'es_consumibles', 'descripcion', 'unidad_tic_id']),
            // Los botones de «Pedir ayuda a TIC», en el orden de TIC. Con la
            // categoría inactiva, el problema no se ofrece.
            'problemas'   => ProblemaFrecuente::with('categoria:id,nombre,unidad_tic_id', 'categoria.unidadTic:id,nombre')
                ->where('activo', true)
                ->whereHas('categoria', fn (Builder $q) => $q->where('activa', true)->whereNull('deleted_at'))
                ->orderBy('orden')->orderBy('id')
                ->get()
                ->map(fn (ProblemaFrecuente $p) => [
                    'id' => $p->id, 'nombre' => $p->nombre, 'descripcion' => $p->descripcion,
                    'categoria_id' => $p->categoria_id, 'categoria' => $p->categoria?->nombre,
                    'unidad_tic' => $p->categoria?->unidadTic?->nombre,
                    'prioridad' => $p->prioridad->value, 'tipo_ticket' => $p->tipo_ticket,
                ])
                ->all(),
            'prioridades' => collect(PrioridadTicket::cases())->map(fn ($p) => ['valor' => $p->value, 'etiqueta' => $p->etiqueta()])->all(),
            'subunidades' => $this->subunidades->todas(),
            'tecnicos'    => User::permission(Permiso::GESTIONAR_TICKETS->value)->where('activo', true)
                ->with('servidor:id,nombre,apellido')->get()
                ->reject(fn (User $u) => isset($fichas[$u->id]) && ! $fichas[$u->id]->estado)
                ->map(fn (User $u) => [
                    'id' => $u->id, 'nombre' => $u->nombre_completo,
                    'unidad_tic_id' => $fichas[$u->id]->unidad_tic_id ?? null,
                    ...($carga !== null ? ['en_curso' => (int) ($carga[$u->id] ?? 0)] : []),
                ])
                ->sortBy('nombre')->values()->all(),
            // Quién pide hoy las actividades relevantes, para quien las
            // registra; `es_usted` avisa al propio jefe que no le tocan.
            ...($usuario?->can(Permiso::GESTIONAR_TICKETS->value) ? ['jefe_tic' => $this->jefeParaElFormulario($usuario)] : []),
        ];
    }

    /** @return array{nombre: string, es_usted: bool}|null */
    private function jefeParaElFormulario(User $usuario): ?array
    {
        $jefe = $this->jefeDeTic->en(now()->toDateString());

        // `servidor_id`: el solicitante del mantenimiento de un equipo sin custodio (2026-12-18).
        return $jefe ? ['servidor_id' => $jefe->id, 'nombre' => $jefe->nombre_completo, 'es_usted' => (int) $jefe->id === (int) $usuario->servidor_id] : null;
    }

    /**
     * El problema frecuente elegido, si se eligió. Uno cuya categoría se
     * desactivó ya no se ofrece, aunque siga activo.
     */
    private function problemaElegido(array $datos): ?ProblemaFrecuente
    {
        if (empty($datos['problema_frecuente_id'])) {
            return null;
        }

        $problema = ProblemaFrecuente::with('categoria')->where('activo', true)->find($datos['problema_frecuente_id']);
        if (! $problema || ! $problema->categoria?->activa || $problema->categoria->trashed()) {
            throw ValidationException::withMessages([
                'problema_frecuente_id' => 'Ese problema ya no se ofrece: elija otro o «Otro problema».',
            ]);
        }

        return $problema;
    }

    /**
     * Lo que lleva el ticket sale del problema: su nombre es el asunto, y la
     * descripción es la de TIC más lo que el servidor quiso agregar.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function desdeProblema(ProblemaFrecuente $problema, array $datos): array
    {
        $comentario = trim((string) ($datos['comentario'] ?? ''));

        return [
            ...$datos,
            'categoria_id' => $problema->categoria_id,
            'tipo_ticket'  => $problema->tipo_ticket,
            'asunto'       => $problema->nombre,
            'descripcion'  => $comentario === '' ? $problema->descripcion : "{$problema->descripcion}\n\n{$comentario}",
        ];
    }

    /** Desde el Portal, el equipo tiene que ser uno que tiene a su cargo o usa. */
    private function exigirEquipoPropio(int $servidorId, int $bienId): void
    {
        $suyo = AsignacionBien::where('bien_informatico_id', $bienId)
            ->where('estado', AsignacionBien::ESTADO_ACTIVA)
            ->where(fn (Builder $q) => $q->where('servidor_id', $servidorId)->orWhere('usuario_servidor_id', $servidorId))
            ->exists();

        if (! $suyo) {
            throw ValidationException::withMessages(['bien_informatico_id' => 'Elija uno de los equipos que tiene a su cargo o usa.']);
        }
    }

    private function guardarComentario(Ticket $ticket, User $user, string $texto, bool $interno, ?UploadedFile $archivo): ComentarioTicket
    {
        $comentario = ComentarioTicket::create([
            'ticket_id'  => $ticket->id,
            'user_id'    => $user->id,
            'comentario' => $texto,
            'es_interno' => $interno,
        ]);

        if ($archivo) {
            $ruta = $archivo->store("helpdesk/tickets/{$ticket->id}", 'local')
                ?: throw new ReglaNegocioException('No se pudo guardar el archivo. Inténtelo de nuevo.');
            $comentario->update([
                'archivo_ruta'   => $ruta,
                'archivo_nombre' => $archivo->getClientOriginalName(),
                'archivo_mime'   => $archivo->getMimeType(),
            ]);
        }

        return $comentario;
    }

    /** TIC-AAAA-NNNNN, con el candado de aviso de los demás folios. `withTrashed`: un ticket borrado no libera su número. */
    private function siguienteFolio(): string
    {
        $anio = (int) now()->format('Y');
        DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ["ticket_folio_{$anio}"]);

        $ultimo = Ticket::withTrashed()->where('codigo_ticket', 'like', "TIC-{$anio}-%")->max('codigo_ticket');
        $secuencial = $ultimo ? ((int) substr($ultimo, -5)) + 1 : 1;

        return sprintf('TIC-%d-%05d', $anio, $secuencial);
    }
}
