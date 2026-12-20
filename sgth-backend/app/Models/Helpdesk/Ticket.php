<?php

namespace App\Models\Helpdesk;

use App\Enums\CanalTicket;
use App\Enums\EstadoTicket;
use App\Enums\Permiso;
use App\Enums\PrioridadTicket;
use App\Enums\TipoSoporte;
use App\Enums\VeredictoProveedor;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\Servidor;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un ticket de la mesa de ayuda (docs/diseno-subsistema-tic.md, 4.2 y 4.3):
 * quién lo abrió, qué pasa, quién lo atiende y en qué subunidad de TIC, y su
 * trámite. `codigo_ticket` es el folio `TIC-AAAA-00001`.
 */
class Ticket extends Model
{
    use SoftDeletes;

    protected $table = 'tickets';

    /**
     * Lo que el Jefe de TIC le encarga a un técnico (2026-12-14): va por la
     * mesa de ayuda, pero no es la atención a un usuario. Sin SLA, sin
     * encuesta y fuera de los indicadores; en el informe de Actividades de
     * soporte, con tipo propio.
     */
    public const ACTIVIDAD_RELEVANTE = 'actividad_relevante';

    /**
     * La atención a un usuario: todos los demás. Hasta el 2026-12-19 eran
     * `incidente` o `solicitud`, pero nadie lo elegía ni lo usaba (D13); lo que
     * hizo TIC lo dice el tipo de soporte.
     */
    public const ATENCION = 'atencion';

    protected $fillable = [
        'codigo_ticket', 'solicitante_id', 'tipo_ticket', 'categoria_id', 'problema_frecuente_id', 'sla_id', 'estado', 'prioridad', 'canal',
        'referencia_pedido', 'pedido_en',
        'asunto', 'descripcion', 'bien_informatico_id', 'tipo_soporte', 'motivo_sin_equipo', 'tecnico_id', 'asignado_en', 'unidad_tic_id', 'nivel', 'registrado_por',
        'solucion', 'resuelto_en', 'resuelto_por', 'reabierto_veces',
        'anulado_en', 'anulado_por', 'motivo_anulacion', 'fecha_vencimiento_sla', 'fecha_cierre',
        'sla_respuesta_horas', 'sla_resolucion_horas', 'vence_respuesta_en', 'primera_respuesta_en',
        'pausado_desde', 'minutos_pausados', 'alerta_sla_en', 'sla_vencido_en',
    ];

    protected function casts(): array
    {
        return [
            'estado'                => EstadoTicket::class,
            'prioridad'             => PrioridadTicket::class,
            'canal'                 => CanalTicket::class,
            'pedido_en'             => 'date',
            'tipo_soporte'          => TipoSoporte::class,
            'nivel'                 => 'integer',
            'reabierto_veces'       => 'integer',
            'resuelto_en'           => 'datetime',
            'asignado_en'           => 'datetime',
            'anulado_en'            => 'datetime',
            'fecha_vencimiento_sla' => 'datetime',
            'fecha_cierre'          => 'datetime',
            'sla_respuesta_horas'   => 'float',
            'sla_resolucion_horas'  => 'float',
            'vence_respuesta_en'    => 'datetime',
            'primera_respuesta_en'  => 'datetime',
            'pausado_desde'         => 'datetime',
            'minutos_pausados'      => 'integer',
            'alerta_sla_en'         => 'datetime',
            'sla_vencido_en'        => 'datetime',
        ];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaTicket::class);
    }

    /** Con cuál se abrió; sin él, se abrió con el formulario libre. */
    public function problemaFrecuente(): BelongsTo
    {
        return $this->belongsTo(ProblemaFrecuente::class);
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(Servidor::class);
    }

    public function sla(): BelongsTo
    {
        return $this->belongsTo(Sla::class);
    }

    public function bien(): BelongsTo
    {
        return $this->belongsTo(BienInformatico::class, 'bien_informatico_id');
    }

    /** Lo que dejó en la ficha del equipo al resolverlo. Reabierto y vuelto a resolver, puede ser más de uno. */
    public function mantenimientos(): HasMany
    {
        return $this->hasMany(MantenimientoBien::class);
    }

    public function tecnico(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tecnico_id');
    }

    /** La subunidad de TIC que atiende (D6). */
    public function unidadTic(): BelongsTo
    {
        return $this->belongsTo(UnidadAdministrativa::class, 'unidad_tic_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    public function resueltoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelto_por');
    }

    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulado_por');
    }

    /**
     * Los comentarios del ticket, del más antiguo al más reciente.
     *
     * El detalle del ticket ya los cargaba con `with('comentarios')`, pero la
     * relación no existía: la pantalla de un ticket reventaba en cuanto había
     * un ticket que mostrar.
     */
    public function comentarios(): HasMany
    {
        return $this->hasMany(ComentarioTicket::class)->oldest()->orderBy('id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(HistorialEstadoTicket::class)->orderBy('id');
    }

    /**
     * Cada vez que fue al proveedor de un contrato (§4.9), del último al
     * primero: uno devuelto, o que volvió sin arreglo, deja paso a otro.
     */
    public function escalamientos(): HasMany
    {
        return $this->hasMany(EscalamientoProveedor::class)->latest('escalado_en')->orderByDesc('id');
    }

    /** El que está con el proveedor ahora; a lo más uno (índice parcial). */
    public function escalamientoAbierto(): HasOne
    {
        return $this->hasOne(EscalamientoProveedor::class)->whereNull('veredicto')->whereNull('devuelto_en');
    }

    /** La calificación del solicitante al confirmar la solución. */
    public function encuesta(): HasOne
    {
        return $this->hasOne(EncuestaSatisfaccion::class)->latestOfMany();
    }

    /**
     * Cómo va el SLA (fase 3.2). En curso: `en_plazo`, `por_vencer` (salió la
     * alerta), `vencido` o `pausado` (esperando al usuario). Resuelto o
     * cerrado: `cumplido` o `incumplido`, según cuándo se resolvió. Anulado o
     * sin plazo: null.
     */
    public function estadoSla(): ?string
    {
        if (! $this->fecha_vencimiento_sla || $this->estado === EstadoTicket::ANULADO) {
            return null;
        }

        if (in_array($this->estado, [EstadoTicket::RESUELTO, EstadoTicket::CERRADO], true)) {
            $resuelto = $this->resuelto_en ?? $this->fecha_cierre;

            return $resuelto && $resuelto->lte($this->fecha_vencimiento_sla) ? 'cumplido' : 'incumplido';
        }

        return match (true) {
            $this->pausado_desde !== null => 'pausado',
            $this->sla_vencido_en !== null || $this->fecha_vencimiento_sla->isPast() => 'vencido',
            $this->alerta_sla_en !== null => 'por_vencer',
            default => 'en_plazo',
        };
    }

    public function esActividadRelevante(): bool
    {
        return $this->tipo_ticket === self::ACTIVIDAD_RELEVANTE;
    }

    /**
     * La atención a los usuarios, sin las actividades relevantes: lo que miden
     * el SLA, la encuesta, los indicadores de la mesa y los tableros.
     */
    public function scopeDeAtencion(Builder $query): Builder
    {
        return $query->where('tickets.tipo_ticket', '!=', self::ACTIVIDAD_RELEVANTE);
    }

    /**
     * Sin los que resolvió el veredicto del proveedor (§4.10): su solución no
     * es de TIC, aunque `resuelto_por` sea el administrador del contrato.
     */
    public function scopeConSolucionDeTic(Builder $query): Builder
    {
        return $query->whereDoesntHave('escalamientos', fn (Builder $e) => $e
            ->whereIn('veredicto', [VeredictoProveedor::ATENDIDO->value, VeredictoProveedor::REEMPLAZADO->value])
            ->whereRaw('abs(extract(epoch from (escalamientos_proveedor.veredicto_en - tickets.resuelto_en))) <= ?', [EscalamientoProveedor::SEGUNDOS_DEL_MISMO_PASO]));
    }

    public function scopeActividadesRelevantes(Builder $query): Builder
    {
        return $query->where('tickets.tipo_ticket', self::ACTIVIDAD_RELEVANTE);
    }

    /** En curso, sin pausa y con el plazo de resolución pasado. */
    public function scopeVencidos(Builder $query): Builder
    {
        return $query->whereIn('estado', EstadoTicket::enCurso())
            ->whereNull('pausado_desde')
            ->where('fecha_vencimiento_sla', '<', now());
    }

    /**
     * Los tickets que el usuario puede ver, con la regla de `TicketPolicy::view`:
     * todos con `ver-tickets-todos`; los que tiene asignados con
     * `gestionar-tickets`, y los sin asignar solo si además reparte
     * (`asignar-ticket`: la mesa de ayuda centralizada, 2026-11-06); siempre
     * los que abrió él, y los escalados al proveedor de un contrato que
     * administra (§4.4), con el administrador que el contrato tiene hoy.
     */
    public function scopeVisiblesPara(Builder $query, User $user): Builder
    {
        if ($user->can(Permiso::VER_TICKETS_TODOS->value)) {
            return $query;
        }

        $atiende = $user->can(Permiso::GESTIONAR_TICKETS->value);
        $propios = $user->servidor_id !== null && $user->can(Permiso::VER_TICKET_PROPIO->value);
        $administra = $user->servidor_id !== null;

        if (! $atiende && ! $propios && ! $administra) {
            return $query->whereRaw('1 = 0');
        }

        $reparte = $user->can(Permiso::ASIGNAR_TICKET->value);

        return $query->where(function (Builder $q) use ($user, $atiende, $propios, $reparte, $administra) {
            if ($atiende) {
                $q->orWhere('tecnico_id', $user->id);
                if ($reparte) {
                    $q->orWhereNull('tecnico_id');
                }
            }
            if ($propios) {
                $q->orWhere('solicitante_id', $user->servidor_id);
            }
            if ($administra) {
                $q->orWhereHas('escalamientos.contrato', fn (Builder $c) => $c->where('administrador_id', $user->servidor_id));
            }
        });
    }
}
