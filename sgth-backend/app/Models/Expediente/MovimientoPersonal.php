<?php

namespace App\Models\Expediente;

use App\Enums\CasillaAccionPersonal;
use App\Enums\CategoriaEventoVinculo;
use App\Enums\ClaseAccionPersonal;
use App\Enums\EstadoAccionPersonal;
use App\Enums\EstadoContrato;
use App\Enums\InstrumentoActo;
use App\Enums\MedioNotificacion;
use App\Enums\ResultadoNotificacion;
use App\Enums\SubtipoMovimientoPersonal;
use App\Enums\SupuestoProvisional;
use App\Enums\TipoActoDeOrigen;
use App\Enums\TipoMovimientoPersonal;
use App\Enums\TipoNombramiento;
use App\Exceptions\ReglaNegocioException;
use App\Models\Dispensario\SolicitudCertificacionMedica;
use App\Models\Estructura\Cargo;
use App\Models\Estructura\GrupoOcupacional;
use App\Models\Estructura\PartidaPresupuestaria;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

// Sin SoftDeletes por ser inmutable
class MovimientoPersonal extends Model
{
    use LogsActivity;

    protected $table = 'movimientos_personal';

    /**
     * Auditoría: solo campos con relevancia legal, solo cuando cambian
     * (logOnlyDirty) y sin filas vacías (dontSubmitEmptyLogs) — evita que
     * cada save() genere ruido si no tocó ninguno de estos campos. No
     * audita intentos bloqueados por el guard de booted() (esos nunca
     * llegan a persistirse, así que nunca disparan 'updated'); esto
     * registra los cambios de estado efectivamente ocurridos.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'tipo_movimiento',
                'subtipo_movimiento',
                'clase',
                'instrumento',
                'estado',
                'codigo_registro',
                'fecha_registro',
                // Cuándo surtió efecto: con fecha futura, no al registrarse
                // sino el día en que rige (fase 1.6).
                'efecto_aplicado_en',
                'dictamen_presupuestario_ref',
                'notificado_por',
                'fecha_notificacion',
                // Cómo se notificó y el acuse del servidor (fase 6.3a).
                'notificacion_medio',
                'notificacion_resultado',
                'acuse_en',
                // La posesión y hasta cuándo podía presentarse (fase 6.4).
                'presentacion_vence_el',
                'fecha_posesion',
                // Por qué se anuló: es la justificación de un acto sobre otro
                // acto, así que va al registro de auditoría con el resto.
                'motivo_anulacion',
                'fecha_suscripcion',
                'firmante_autoridad_nombre',
                'firmante_th_nombre',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function getDescriptionForEvent(string $eventName): string
    {
        return match ($eventName) {
            'created' => 'Acción de personal creada',
            'updated' => 'Transición de estado de la acción de personal',
            default   => $eventName,
        };
    }

    /**
     * Guarda de inmutabilidad: una vez REGISTRADA (o NOTIFICADA), no se
     * puede modificar tipo_movimiento, fecha_registro ni codigo_registro, y el
     * estado solo puede avanzar a NOTIFICADA o quedar en ANULADA. Corre para
     * cualquier update(), no solo el de MovimientoPersonalStateService: un acto
     * registrado con un error se anula y se emite uno nuevo, nunca se reescribe
     * este.
     */
    protected static function booted(): void
    {
        /*
        | La clase se deriva del tipo y el subtipo cuando nadie la fija. La fija
        | quien la conoce mejor que el par tipo/subtipo: el formulario, que
        | crea por clase, y `SubrogacionService`, que es el único que sabe si
        | una subrogación es en realidad un encargo.
        |
        | Así no hace falta tocar cada servicio que crea acciones —Disciplinario,
        | visto bueno, reclutamiento, contratos vencidos—: siguen creando por
        | tipo y la clase les llega igual.
        */
        static::saving(function (MovimientoPersonal $movimiento) {
            $fijadaAMano = $movimiento->isDirty('clase') && $movimiento->clase !== null;

            // Un modelo leído con `select` parcial no trae la columna: derivarla
            // ahí la marcaría como cambiada, y en una acción registrada la
            // guarda de inmutabilidad lo rechazaría sin que nadie la tocara.
            $sinLaColumna = $movimiento->exists
                && ! array_key_exists('clase', $movimiento->getAttributes());

            if ($fijadaAMano || $sinLaColumna) {
                return;
            }

            if ($movimiento->clase === null
                || $movimiento->isDirty(['tipo_movimiento', 'subtipo_movimiento'])
            ) {
                // Una subrogación ya clasificada no se reclasifica: si es un
                // encargo, desde el tipo no hay forma de saberlo.
                if ($movimiento->clase !== null
                    && $movimiento->tipo_movimiento === TipoMovimientoPersonal::SUBROGACION
                ) {
                    return;
                }

                $movimiento->clase = ClaseAccionPersonal::desde(
                    $movimiento->tipo_movimiento,
                    $movimiento->subtipoEfectivo()
                );
            }
        });

        static::updating(function (MovimientoPersonal $movimiento) {
            $estadoOriginal = $movimiento->getOriginal('estado');
            $estadoOriginal = $estadoOriginal instanceof EstadoAccionPersonal
                ? $estadoOriginal
                : EstadoAccionPersonal::tryFrom((string) $estadoOriginal);

            // Una acción anulada es el final del camino: no cambia nada más,
            // ni el estado.
            if ($estadoOriginal === EstadoAccionPersonal::ANULADA) {
                throw new ReglaNegocioException(
                    'Una acción de personal anulada no se modifica. Si hace falta dejar '
                        .'constancia de algo, anótelo.'
                );
            }

            if (!in_array($estadoOriginal, [EstadoAccionPersonal::REGISTRADA, EstadoAccionPersonal::NOTIFICADA], true)) {
                return;
            }

            /*
            | Desde que está registrada, de la acción solo cambia el estado, con
            | los datos de ese paso. Todo lo demás —la explicación, las fechas,
            | los puestos, la remuneración, el dictamen— es el acto emitido, y no
            | se reescribe (diseño, 8.1). Lo que pase después se anota aparte,
            | en `anotaciones_accion_personal`.
            |
            | Hasta la fase 1.4 esto era una lista de campos prohibidos —tipo,
            | clase, número y firmantes— y todo lo que no estaba en ella se podía
            | cambiar: el visto bueno impugnado reescribía la explicación de una
            | cesación ya registrada. Una lista de lo permitido no deja huecos
            | cuando se añade una columna.
            */
            $permitidos = [
                'estado', 'updated_at',
                // El efecto de una acción que rige más tarde se aplica el día
                // en que rige, una sola vez: de vacío a fecha, nunca al revés.
                ...($movimiento->getOriginal('efecto_aplicado_en') === null ? ['efecto_aplicado_en'] : []),
                // El acuse del servidor y el correo de la notificación, también
                // una sola vez: llegan después de notificar (fase 6.3a).
                ...array_values(array_filter(
                    ['acuse_en', 'correo_enviado_en', 'correo_destino'],
                    fn (string $campo) => $movimiento->getOriginal($campo) === null,
                )),
                // Y la posesión, una sola vez: llega cuando la persona se
                // presenta, después de registrar (fase 6.4).
                ...($movimiento->getOriginal('fecha_posesion') === null
                    ? ['fecha_posesion', 'lugar_posesion', 'posesion_registrada_por']
                    : []),
                // Los datos del paso, solo en el paso: antes, con la acción ya
                // notificada, se podía reescribir quién y cuándo la notificó.
                ...($movimiento->isDirty('estado') ? match ($movimiento->estado) {
                    EstadoAccionPersonal::NOTIFICADA => [
                        'notificado_por', 'fecha_notificacion', 'notificacion_medio', 'notificacion_resultado',
                        'notificacion_razon', 'notificacion_testigo_nombre', 'notificacion_testigo_cedula',
                    ],
                    EstadoAccionPersonal::ANULADA    => ['motivo_anulacion'],
                    default                          => [],
                } : []),
            ];

            $cambiados = array_values(array_diff(array_keys($movimiento->getDirty()), $permitidos));

            if ($cambiados !== []) {
                throw new ReglaNegocioException(
                    'Una acción de personal registrada no se modifica (campos: '
                        .implode(', ', $cambiados).'). Si hace falta dejar constancia de '
                        .'algo, anótelo; si el acto tiene un error, anúlelo y emita uno nuevo.'
                );
            }

            /*
            | Los dos únicos pasos legítimos desde aquí: seguir adelante hacia
            | NOTIFICADA, o quedar sin efecto.
            |
            | ANULADA se añadió el 2026-09-29. Antes la única salida era
            | notificar, y un acto registrado con un error no tenía ninguna:
            | ni se editaba —lo de arriba— ni se anulaba, así que el único
            | recurso era `corregir()`, que emitía un segundo documento con
            | otro correlativo y dejaba el primero vigente. TH: lo correcto es
            | anular y emitir uno nuevo.
            |
            | Esto solo levanta el candado del modelo. Qué se puede anular y
            | cómo se deshace su efecto sobre el vínculo lo decide
            | MovimientoPersonalStateService, que es quien conoce el grafo.
            */
            if ($movimiento->isDirty('estado')) {
                $destinosPermitidos = [
                    EstadoAccionPersonal::NOTIFICADA,
                    EstadoAccionPersonal::ANULADA,
                ];

                if (!in_array($movimiento->estado, $destinosPermitidos, true)) {
                    throw new ReglaNegocioException(
                        "No se puede cambiar el estado de un evento en '{$estadoOriginal->etiqueta()}'"
                            ." a '{$movimiento->estado->etiqueta()}'."
                    );
                }
            }
        });
    }

    /**
     * En memoria, antes de guardarse, ya es una acción de personal: es lo que
     * la base pone por defecto (fase 2.7).
     */
    protected $attributes = [
        'instrumento' => 'accion_personal',
    ];

    protected $fillable = [
        'servidor_id',
        'tipo_movimiento',
        'subtipo_movimiento',
        'clase',
        // Con qué documento se formaliza (diseño, 8.1; fase 2.7).
        'instrumento',
        'requiere_dictamen_medico',
        'categoria',
        'estado',
        'tipo_nombramiento_propuesto',
        'tipo_nombramiento_origen',
        // El supuesto del provisional que el ingreso propone (fase 3.2).
        'supuesto_provisional_propuesto',
        'remuneracion_propuesta',
        'fecha_fin_propuesta',
        // El plazo que tenía el contrato civil antes de la adenda (fase 4.2).
        'fecha_fin_origen',
        'numero_contrato',
        'partida_presupuestaria_id',
        'puede_marcar',
        'codigo',
        'codigo_registro',
        'fecha_registro',
        'efecto_aplicado_en',
        'fecha_suscripcion',
        'firmante_autoridad_id',
        'firmante_autoridad_nombre',
        'firmante_autoridad_cargo',
        'firmante_autoridad_cedula',
        'firmante_th_id',
        'firmante_th_nombre',
        'firmante_th_cargo',
        'firmante_th_cedula',
        'dictamen_presupuestario_ref',
        'movimiento_previo_id',
        'cubre_movimiento_id',
        // El acto con que esta se enlaza (diseño, 8.1; fase 2.4): la ausencia
        // que cierra un reintegro, el reintegro del que sale la cesación del
        // reemplazo.
        'movimiento_relacionado_id',
        'descripcion',
        // La que imprime la explicación; se congela al suscribir (fase 6.1).
        'base_legal',
        'fecha_efectiva',
        'fecha_inicio',
        'fecha_fin',
        // El término para presentarse del ingreso: 3 días, o hasta 5 por las
        // circunstancias geográficas, con la razón (fase 6.4). La fecha en que
        // vence y la posesión no se llenan: las escribe PosesionService.
        'dias_para_presentarse',
        'razon_dias_adicionales',
        'unidad_origen_id',
        'unidad_destino_id',
        // A qué entidad del Estado va, en comisiones e intercambio (fase 2.3).
        'institucion_destino',
        'para_estudios_o_eventos',
        // La licencia del Consejo: con o sin remuneración, y la prórroga (4.1b).
        'con_remuneracion',
        'prorroga_causa',
        'puesto_origen_id',
        // El grupo y la denominación de origen y de destino, congelados en la
        // acción (fase 7.1b): una revisión de la clasificación posterior no
        // reescribe lo firmado.
        'grupo_ocupacional_origen_id',
        'cargo_origen_id',
        'remuneracion_origen',
        'partida_origen_id',
        'puesto_destino_id',
        'grupo_ocupacional_destino_id',
        'cargo_destino_id',
        'resolucion_numero',
        // El decreto, acuerdo o resolución que la origina (fase 6.1).
        'acto_origen_tipo',
        'acto_origen_numero',
        'acto_origen_fecha',
        // El informe técnico de la UATH que pide el traslado (fase 3.1).
        'informe_uath_numero',
        // El acta final del concurso del provisional de prueba (fase 3.2).
        'acta_concurso_numero',
        'acta_concurso_fecha',
        // El inicio del período de una autoridad electa (fase 4.1).
        'credencial_cne_numero',
        'credencial_cne_fecha',
        'acta_posesion_numero',
        // La sentencia de una restitución [TH N15; fase 2.6].
        'causa_judicial_numero',
        'unidad_judicial',
        'fecha_sentencia',
        'fecha_ejecutoria',
        'remuneraciones_dejadas_de_percibir',
        // La providencia que ordena el reintegro inmediato del obrero, como
        // medida cautelar (CT 195.2; fase 4.5b).
        'fecha_providencia',
        // El lote del que nació: el incremento de los obreros (fase 4.6).
        'lote_id',
        'documento_respaldo',
        'autorizado_por',
        'observacion',
        'lugar_trabajo',
        // El lugar que tenía el obrero antes del cambio, y el consentimiento
        // escrito del cambio de ocupación (CT 192; fase 4.3).
        'lugar_trabajo_origen',
        'fecha_consentimiento',
        // Cuándo presentó el obrero su renuncia: el desahucio pide 15 días de
        // aviso (CT 184; fase 4.5).
        'fecha_presentacion_renuncia',
        'caucionado',
        'caucion_numero',
        'caucion_fecha',
        // No entra en los campos copiables de corregir(): una corrección nace en
        // borrador y no arrastra por qué se anuló la anterior.
        'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return [
            'tipo_movimiento'             => TipoMovimientoPersonal::class,
            'subtipo_movimiento'          => SubtipoMovimientoPersonal::class,
            'clase'                       => ClaseAccionPersonal::class,
            'instrumento'                 => InstrumentoActo::class,
            'requiere_dictamen_medico'    => 'boolean',
            'categoria'                   => CategoriaEventoVinculo::class,
            'estado'                      => EstadoAccionPersonal::class,
            'tipo_nombramiento_propuesto' => TipoNombramiento::class,
            'tipo_nombramiento_origen'    => TipoNombramiento::class,
            'supuesto_provisional_propuesto' => SupuestoProvisional::class,
            'acta_concurso_fecha'         => 'date',
            'acto_origen_tipo'            => TipoActoDeOrigen::class,
            'acto_origen_fecha'           => 'date',
            'credencial_cne_fecha'        => 'date',
            'remuneracion_propuesta'      => 'decimal:2',
            'remuneracion_origen'         => 'decimal:2',
            'fecha_fin_propuesta'         => 'date',
            'fecha_fin_origen'            => 'date',
            'fecha_consentimiento'        => 'date',
            'fecha_presentacion_renuncia' => 'date',
            'puede_marcar'                => 'boolean',
            'para_estudios_o_eventos'     => 'boolean',
            'con_remuneracion'            => 'boolean',
            'prorroga_causa'              => \App\Enums\CausaProrrogaLicencia::class,
            'fecha_registro'     => 'date',
            'efecto_aplicado_en' => 'datetime',
            'fecha_suscripcion'  => 'date',
            'notificacion_medio'     => MedioNotificacion::class,
            'notificacion_resultado' => ResultadoNotificacion::class,
            'acuse_en'               => 'datetime',
            'correo_enviado_en'      => 'datetime',
            'fecha_efectiva'  => 'date',
            'fecha_inicio'    => 'date',
            'fecha_fin'       => 'date',
            'dias_para_presentarse' => 'integer',
            'presentacion_vence_el' => 'date',
            'fecha_posesion'        => 'date',
            'caucionado'      => 'boolean',
            'caucion_fecha'   => 'date',
            'fecha_sentencia'  => 'date',
            'fecha_ejecutoria' => 'date',
            'fecha_providencia' => 'date',
            'remuneraciones_dejadas_de_percibir' => 'decimal:2',
        ];
    }

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class);
    }

    /**
     * La acción que habilitó a esta. Hoy solo se usa para encadenar el
     * Ingreso y Vinculación con la Cesación de Funciones previa, que es como
     * Talento Humano operaba el ascenso antes de que existiera (fase 3.3).
     */
    public function movimientoPrevio(): BelongsTo
    {
        return $this->belongsTo(MovimientoPersonal::class, 'movimiento_previo_id');
    }

    /** La solicitud del portal que esta acción atiende, si la hay (fase 6.3b). */
    public function solicitud(): HasOne
    {
        return $this->hasOne(SolicitudAccionPersonal::class, 'movimiento_personal_id');
    }

    /**
     * La ausencia temporal que este ingreso viene a cubrir. Solo lo llevan los
     * reemplazos: un ingreso ordinario lo deja en null.
     */
    public function cubreMovimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoPersonal::class, 'cubre_movimiento_id');
    }

    /** Los ingresos de reemplazo emitidos contra esta ausencia. */
    public function reemplazos(): HasMany
    {
        return $this->hasMany(MovimientoPersonal::class, 'cubre_movimiento_id');
    }

    /** Los contratos ya materializados que cubren esta ausencia. */
    public function contratosReemplazo(): HasMany
    {
        return $this->hasMany(ContratoServidor::class, 'cubre_movimiento_id');
    }

    /**
     * El acto con que esta se enlaza (diseño, 8.1; fase 2.4): la ausencia que
     * cierra un reintegro, o el reintegro del que nace la cesación del
     * reemplazo.
     */
    public function movimientoRelacionado(): BelongsTo
    {
        return $this->belongsTo(MovimientoPersonal::class, 'movimiento_relacionado_id');
    }

    /** Los reintegros de esta ausencia, anulados incluidos. */
    public function reintegros(): HasMany
    {
        return $this->hasMany(MovimientoPersonal::class, 'movimiento_relacionado_id')
            ->where('tipo_movimiento', TipoMovimientoPersonal::REINTEGRO->value);
    }

    /**
     * El reintegro que cuenta: el que no está anulado. Hay uno a lo sumo
     * —ReintegroService no prepara otro—, en trámite o ya emitido.
     */
    public function reintegro(): HasOne
    {
        return $this->hasOne(MovimientoPersonal::class, 'movimiento_relacionado_id')
            ->where('tipo_movimiento', TipoMovimientoPersonal::REINTEGRO->value)
            ->where('estado', '!=', EstadoAccionPersonal::ANULADA->value);
    }

    /**
     * El nombramiento definitivo que cierra la prueba de este ascenso, el que
     * no está anulado (fase 3.3).
     */
    public function nombramientoDefinitivo(): HasOne
    {
        return $this->hasOne(MovimientoPersonal::class, 'movimiento_relacionado_id')
            ->where('tipo_movimiento', TipoMovimientoPersonal::NOMBRAMIENTO_DEFINITIVO->value)
            ->where('estado', '!=', EstadoAccionPersonal::ANULADA->value);
    }

    /**
     * ¿Es el reintegro del ascendido que no superó la prueba (fase 3.3)? Ese sí
     * toca el vínculo: lo devuelve a su puesto anterior. El de una comisión o
     * una licencia no, porque el titular nunca dejó el suyo.
     */
    public function esReintegroDelAscenso(): bool
    {
        return $this->tipo_movimiento === TipoMovimientoPersonal::REINTEGRO
            && (bool) $this->movimientoRelacionado?->tipo_movimiento?->asciende();
    }

    /**
     * La restitución que deja sin efecto esta cesación por sentencia (fase
     * 2.6): la que no está anulada, en trámite o emitida.
     */
    public function restitucion(): HasOne
    {
        return $this->hasOne(MovimientoPersonal::class, 'movimiento_relacionado_id')
            ->where('tipo_movimiento', TipoMovimientoPersonal::RESTITUCION->value)
            ->where('estado', '!=', EstadoAccionPersonal::ANULADA->value);
    }

    /** Las cesaciones de reemplazos que preparó este reintegro [TH 18]. */
    public function salidasDeReemplazo(): HasMany
    {
        return $this->hasMany(MovimientoPersonal::class, 'movimiento_relacionado_id')
            ->where('tipo_movimiento', TipoMovimientoPersonal::CESACION_FUNCIONES->value);
    }

    public function movimientosHabilitados(): HasMany
    {
        return $this->hasMany(MovimientoPersonal::class, 'movimiento_previo_id');
    }

    public function unidadOrigen(): BelongsTo
    {
        return $this->belongsTo(UnidadAdministrativa::class, 'unidad_origen_id');
    }

    public function unidadDestino(): BelongsTo
    {
        return $this->belongsTo(UnidadAdministrativa::class, 'unidad_destino_id');
    }

    public function puestoOrigen(): BelongsTo
    {
        return $this->belongsTo(Puesto::class, 'puesto_origen_id');
    }

    public function puestoDestino(): BelongsTo
    {
        return $this->belongsTo(Puesto::class, 'puesto_destino_id');
    }

    /** El grupo y la denominación con que se firmó: de origen y de destino (fase 7.1b). */
    public function grupoOcupacionalOrigen(): BelongsTo
    {
        return $this->belongsTo(GrupoOcupacional::class, 'grupo_ocupacional_origen_id');
    }

    public function cargoOrigen(): BelongsTo
    {
        return $this->belongsTo(Cargo::class, 'cargo_origen_id');
    }

    public function grupoOcupacionalDestino(): BelongsTo
    {
        return $this->belongsTo(GrupoOcupacional::class, 'grupo_ocupacional_destino_id');
    }

    public function cargoDestino(): BelongsTo
    {
        return $this->belongsTo(Cargo::class, 'cargo_destino_id');
    }

    /**
     * Partida que respaldará el vínculo propuesto. Puede diferir de la del
     * puesto destino: es la que Talento Humano fija en la acción.
     */
    public function partidaPresupuestaria(): BelongsTo
    {
        return $this->belongsTo(PartidaPresupuestaria::class, 'partida_presupuestaria_id');
    }

    /**
     * La partida que respaldaba el vínculo ANTES de esta acción, congelada al
     * crearla. No se deriva del puesto de origen porque ese puesto puede haber
     * cambiado de partida desde entonces.
     */
    public function partidaOrigen(): BelongsTo
    {
        return $this->belongsTo(PartidaPresupuestaria::class, 'partida_origen_id');
    }

    public function autorizadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autorizado_por');
    }

    /**
     * Quien intentó la notificación en persona. El acta de una negativa lo
     * imprime: es el funcionario que da fe de que ocurrió (hallazgo N10).
     */
    public function notificadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notificado_por');
    }

    /**
     * La subrogación o encargo que esta acción respalda, si es de ese tipo.
     *
     * La clave vive del lado de subrogaciones porque la subrogación existe
     * primero y la acción se crea para respaldarla. Desde aquí hace falta para
     * el documento impreso: ambos comparten tipo_movimiento 'subrogacion' y
     * solo esta fila dice cuál de los dos es.
     */
    public function subrogacion(): HasOne
    {
        return $this->hasOne(Subrogacion::class, 'movimiento_personal_id');
    }

    /**
     * Solicitud de ficha de salud ocupacional asociada, cuando la acción
     * requiere dictamen médico. En el flujo de reclutamiento existe desde
     * antes que el movimiento; en el resto se crea al suscribirse.
     */
    public function solicitudCertificacion(): HasOne
    {
        return $this->hasOne(SolicitudCertificacionMedica::class, 'movimiento_personal_id');
    }

    /** El acta de finiquito de la terminación de un obrero (fase 4.5). */
    public function actaFiniquito(): HasOne
    {
        return $this->hasOne(ActaFiniquito::class, 'movimiento_personal_id');
    }

    /** Su transcripción al portal del Ministerio, el SIITH o el SUT (fase 7.5). */
    public function transcripcionesReporte(): HasMany
    {
        return $this->hasMany(\App\Models\Reporte\TranscripcionReporte::class, 'movimiento_id');
    }

    /** El lote del que nació, si nació con otros (fase 4.6). */
    public function lote(): BelongsTo
    {
        return $this->belongsTo(LoteAccion::class, 'lote_id');
    }

    /** Lo que se le anotó después de emitida, en el orden en que pasó. */
    public function anotaciones(): HasMany
    {
        return $this->hasMany(AnotacionAccionPersonal::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * El subtipo manda sobre el tipo para todo lo que dependa de la regla de
     * negocio fina. Los tipos planos legados (traslado, traspaso, comision_*,
     * destitucion) no tienen la columna poblada, así que se cae a su
     * equivalente para que las reglas apliquen igual.
     */
    public function subtipoEfectivo(): ?SubtipoMovimientoPersonal
    {
        return $this->subtipo_movimiento
            ?? $this->tipo_movimiento?->subtipoEquivalente();
    }

    /**
     * ¿Compromete presupuesto, y por eso pide el dictamen presupuestario y una
     * partida disponible al suscribirse (LOSEP Art. 105)?
     *
     * El incremento de remuneración, siempre. La subrogación y el encargo pagan
     * la diferencia de remuneración: solo cuando la hay, así lo respondió
     * Talento Humano el 2026-11-30 (P3). Hasta aquí la pedían siempre, también
     * cuando quien cubre ya gana lo mismo o más. Si falta una de las dos
     * remuneraciones no se sabe si hay diferencia, y se pide.
     */
    public function exigeDictamenPresupuestario(): bool
    {
        if (! $this->tipo_movimiento?->tieneEfectoEconomico()) {
            return false;
        }

        if ($this->tipo_movimiento !== TipoMovimientoPersonal::SUBROGACION
            || $this->remuneracion_propuesta === null
            || $this->remuneracion_origen === null
        ) {
            return true;
        }

        return (float) $this->remuneracion_propuesta > (float) $this->remuneracion_origen;
    }

    /**
     * ¿Esta acción mueve al servidor a otro puesto dentro del mismo vínculo?
     *
     * La pregunta se responde por dos vías porque el modelo tiene dos niveles:
     * el traspaso lo decide su subtipo, y la prestación de servicios su tipo,
     * porque no tiene subtipo. Antes solo se miraba el subtipo, así que la
     * prestación de servicios se registraba sin reubicar a nadie.
     *
     * Es el único sitio donde se decide: lo consultan tanto la exigencia de
     * puesto de destino como la reubicación en sí. La pantalla ya no lo
     * copia: le llega en `propone_situacion` del recurso y, al crear, en
     * `pide_situacion_propuesta` del catálogo.
     */
    public function reubicaAlServidor(): bool
    {
        return $this->tipo_movimiento?->reubicaAlServidor()
            || (bool) $this->subtipoEfectivo()?->modificaPuesto();
    }

    /**
     * ¿Registrar esta acción cambia algo en el ContratoServidor?
     *
     * Las tres ramas de `MovimientoPersonalStateService::aplicarRegistro()`,
     * en una sola pregunta: crea el vínculo, reubica dentro de él, o lo cierra.
     * El resto de acciones —comisiones, licencias, sanciones, cambios de
     * denominación, incrementos— se registran sin tocarlo.
     *
     * Existe para que anular pregunte exactamente lo mismo que registrar: la
     * reversión tiene las mismas tres ramas, y si un día se añade un tipo que
     * toque el vínculo y solo se actualiza una de las dos listas, su anulación
     * dejaría el contrato afirmando algo que ningún acto respalda.
     */
    public function tocaElVinculo(): bool
    {
        return (bool) $this->tipo_movimiento?->creaVinculo()
            || (bool) $this->tipo_movimiento?->convierteNombramiento()
            || (bool) $this->tipo_movimiento?->asciende()
            || $this->esReintegroDelAscenso()
            || (bool) $this->tipo_movimiento?->asumeLaPrimeraAutoridad()
            // La adenda del contrato civil (fase 4.2).
            || (bool) $this->tipo_movimiento?->esAdenda()
            // Lo que cambia del contrato de trabajo de un obrero (fase 4.3).
            || $this->cambiaElContratoDeTrabajo()
            || $this->reubicaAlServidor()
            // El traspaso de puesto: la unidad del vínculo (fase 7.1a).
            || $this->esTraspasoDePuesto()
            // La revisión de la clasificación: su remuneración (fase 7.1b).
            || $this->esRevisionDeClasificacion()
            || (bool) $this->subtipoEfectivo()?->cierraVinculo();
    }

    /**
     * ¿Es uno de los actos del traspaso de un puesto (LOSEP Art. 37; fase
     * 7.1a)? Se suscribe, se registra y se anula con su lote, todos a la vez:
     * un puesto no puede quedar con unos ocupantes en cada unidad.
     */
    public function esTraspasoDePuesto(): bool
    {
        return $this->tipo_movimiento === TipoMovimientoPersonal::TRASPASO_PUESTO;
    }

    /**
     * ¿Es uno de los actos de la revisión de la clasificación de un puesto
     * (LOSEP Arts. 61 y 62; fase 7.1b)? Como el traspaso, va con su lote.
     */
    public function esRevisionDeClasificacion(): bool
    {
        return $this->tipo_movimiento === TipoMovimientoPersonal::REVISION_CLASIFICACION;
    }

    /**
     * Los actos sobre un puesto, con uno por ocupante: se suscriben, se
     * registran y se anulan desde su lote, todos a la vez. Sueltos, solo se
     * notifican.
     */
    public function seTramitaEnLote(): bool
    {
        return $this->esTraspasoDePuesto() || $this->esRevisionDeClasificacion();
    }

    /**
     * ¿Cambia el contrato de trabajo de un obrero (fase 4.3)? El cambio de
     * ocupación, el de lugar y el incremento, en el instrumento del Código del
     * Trabajo. Los de antes eran acciones de personal que no tocaban el
     * vínculo: anularlos hoy no tiene nada que deshacer.
     */
    public function cambiaElContratoDeTrabajo(): bool
    {
        return (bool) $this->tipo_movimiento?->cambiaElContratoDeTrabajo()
            && $this->instrumento === InstrumentoActo::DOCUMENTO_CT;
    }

    /**
     * La causal de la acción, si su clase la tiene. Hoy solo la cesación, y es
     * su subtipo: renuncia, destitución, jubilación…
     */
    public function causal(): ?SubtipoMovimientoPersonal
    {
        $subtipo = $this->subtipoEfectivo();

        // «Sanción disciplinaria» a secas es la de antes de la fase 2.5: no
        // dice cuál, y se enseña como no indicada.
        if ($subtipo === SubtipoMovimientoPersonal::SANCION_DISCIPLINARIA) {
            return null;
        }

        return $this->clase?->requiereCausal() ? $subtipo : null;
    }

    // ── El documento con el formato del Ministerio (fase 6.1) ───────

    /**
     * La base legal que pone su clase, con la de la causal si la tiene. Es la
     * que se propone al crearla y la que se congela al suscribir.
     *
     * El régimen lo dice el instrumento y no el vínculo vigente (fase 4.1c):
     * una cesación cierra el vínculo que explicaría de qué régimen era, y el
     * instrumento quedó grabado al registrarla.
     */
    public function baseLegalDeLaClase(): ?string
    {
        return $this->clase?->baseLegal(
            $this->subtipoEfectivo(),
            $this->instrumento?->nombramientoPropio(),
        );
    }

    /**
     * La que imprime la explicación: la congelada al suscribir, o la de su
     * clase en las acciones de antes de la fase 6.1.
     */
    public function baseLegalImpresa(): ?string
    {
        return filled($this->base_legal) ? $this->base_legal : $this->baseLegalDeLaClase();
    }

    /** La casilla que marca en la rejilla del formulario. */
    public function casilla(): CasillaAccionPersonal
    {
        return $this->clase?->casilla($this->causal()) ?? CasillaAccionPersonal::OTRO;
    }

    /**
     * Lo que se escribe en «Otro: ___»: el nombre de la acción y, si la
     * tiene, su causal —«Sanción disciplinaria: multa»—. Null si marca otra
     * casilla.
     */
    public function textoDeOtro(): ?string
    {
        if ($this->casilla() !== CasillaAccionPersonal::OTRO) {
            return null;
        }

        $causal = $this->causal() ?? ($this->clase === ClaseAccionPersonal::SANCION ? $this->subtipoEfectivo() : null);

        return $this->etiqueta().($causal ? ': '.mb_strtolower($causal->etiqueta()) : '');
    }

    /**
     * Lo que la casilla marcada lleva después de su nombre: en «Otro», el
     * nombre de la acción (`textoDeOtro`); en las demás, la causal, salvo que
     * la casilla ya la diga —la renuncia marca «Renuncia»—. Null si no lleva
     * nada.
     *
     * Desde que el documento no tiene título (2026-12-09), la casilla es el
     * único sitio donde se ve la causal: una licencia por maternidad marcaba
     * «Licencia» y nada más.
     */
    public function textoDeLaCasilla(): ?string
    {
        if (($otro = $this->textoDeOtro()) !== null) {
            return $otro;
        }

        $causal = $this->causal();

        // La casilla sale de la causal: ya la dice.
        if (! $causal || ! $this->clase || $this->clase->casilla(null) !== $this->clase->casilla($causal)) {
            return null;
        }

        return mb_strtolower($causal->etiqueta());
    }

    /** ¿Lleva el acta de posesión del cargo? (diseño, 6.4). */
    public function llevaPosesion(): bool
    {
        return (bool) $this->clase?->llevaPosesion();
    }

    /**
     * La fecha de emisión: la de suscripción, no la de vigencia (diseño, 6.5).
     * Las suscritas antes de que se guardara usan la de registro.
     */
    public function fechaDeEmision(): ?CarbonInterface
    {
        return $this->fecha_suscripcion ?? $this->fecha_registro;
    }

    /**
     * Cómo se llama la acción en pantalla y en el documento: el nombre de su
     * clase, y el de su tipo en el raro caso de que no tenga una.
     */
    public function etiqueta(): string
    {
        // La restitución del obrero es el reintegro del Código (fase 4.5b).
        if ($this->esReintegroPorDespidoIneficaz()) {
            return 'Reintegro por despido ineficaz';
        }

        return $this->clase?->etiqueta()
            ?? $this->tipo_movimiento?->etiqueta()
            ?? '—';
    }

    /**
     * ¿Es la restitución de un obrero? La del Código del Trabajo es el
     * reintegro por despido ineficaz (Arts. 195.1 a 195.3; fase 4.5b), y
     * deja, como todo acto del obrero, su hoja de registro interno.
     */
    public function esReintegroPorDespidoIneficaz(): bool
    {
        return $this->tipo_movimiento === TipoMovimientoPersonal::RESTITUCION
            && $this->instrumento === InstrumentoActo::DOCUMENTO_CT;
    }

    /**
     * La orden del juez que la sustenta, para los textos: la sentencia
     * ejecutoriada o, en el reintegro del obrero, la providencia que lo
     * ordena como medida cautelar (CT 195.2; fase 4.5b).
     */
    public function ordenJudicial(): ?string
    {
        if ($this->fecha_sentencia) {
            return 'sentencia del '.$this->fecha_sentencia->format('d/m/Y')
                .($this->fecha_ejecutoria ? ', ejecutoriada el '.$this->fecha_ejecutoria->format('d/m/Y') : '');
        }

        return $this->fecha_providencia
            ? 'providencia del '.$this->fecha_providencia->format('d/m/Y').', que ordena el reintegro inmediato'
            : null;
    }

    /**
     * ¿Esta acción deja al servidor en una situación nueva que el documento
     * deba mostrar frente a la actual?
     *
     * El ingreso —que crea el vínculo—, lo que reubica dentro de él, y la
     * subrogación o el encargo: aunque el vínculo original se conserva, el
     * servidor pasa a ejercer otro puesto y a cobrar por él. Una cesación, una
     * comisión, una licencia o una sanción no proponen nada.
     */
    public function proponeSituacion(): bool
    {
        // Lo que crea un vínculo: el ingreso y, desde la fase 2.6, la
        // restitución, que propone el puesto al que vuelve.
        return (bool) $this->tipo_movimiento?->creaVinculo()
            // El nombramiento definitivo: el mismo puesto, ahora permanente.
            || (bool) $this->tipo_movimiento?->convierteNombramiento()
            // El ascenso propone el puesto ganado, y su reintegro el de antes.
            || (bool) $this->tipo_movimiento?->asciende()
            || $this->esReintegroDelAscenso()
            // La asunción definitiva, el puesto del Prefecto (4.1b).
            || (bool) $this->tipo_movimiento?->asumeLaPrimeraAutoridad()
            // La adenda, lo que cambia del contrato civil (fase 4.2).
            || (bool) $this->tipo_movimiento?->esAdenda()
            // Y lo que cambia del contrato de trabajo de un obrero (fase 4.3).
            || $this->cambiaElContratoDeTrabajo()
            || $this->tipo_movimiento === TipoMovimientoPersonal::SUBROGACION
            || $this->reubicaAlServidor()
            // El traspaso: el mismo puesto, en la unidad nueva (fase 7.1a).
            || $this->esTraspasoDePuesto()
            // La revisión: el mismo puesto, con su grado o su denominación
            // nuevos (fase 7.1b).
            || $this->esRevisionDeClasificacion();
    }

    /**
     * ¿Se corrige con el formulario de «Nueva acción de personal»?
     *
     * Solo las acciones con una clase que ese formulario ofrece: la subrogación
     * y el encargo se corrigen cancelándolos en su pantalla, y los actos de una
     * autoridad electa —que desde el 2026-11-26 se registran en la suya—
     * anulándolos y volviéndolos a registrar ahí.
     */
    public function editableEnFormulario(): bool
    {
        return (bool) $this->clase?->seOfreceEnElFormularioGeneral();
    }

    /**
     * Acciones que apartan temporalmente al servidor sin tocar su vínculo: las
     * comisiones de servicios y la licencia sin remuneración. El contrato sigue
     * vigente y la plaza ocupada, pero la persona no está — es lo que alimenta
     * la situación mostrada junto al contrato y el listado de ausencias que
     * usa Talento Humano para cubrir el hueco.
     */
    public function esAusenciaTemporal(): bool
    {
        return in_array($this->tipo_movimiento, [
            TipoMovimientoPersonal::LICENCIA_SIN_REMUNERACION,
            // La licencia del Consejo de una autoridad electa (fase 4.1b).
            TipoMovimientoPersonal::LICENCIA_CONSEJO,
        ], true)
            || (bool) $this->subtipoEfectivo()?->esAusenciaTemporal();
    }

    /**
     * Etiqueta de la ausencia, para mostrarla junto al contrato.
     */
    public function etiquetaAusencia(): ?string
    {
        if (! $this->esAusenciaTemporal()) {
            return null;
        }

        if ($this->tipo_movimiento === TipoMovimientoPersonal::LICENCIA_CONSEJO) {
            return $this->etiqueta();
        }

        // La licencia dice qué es y por qué: «asuntos particulares» solo, junto
        // al contrato, no decía que el servidor estaba de licencia.
        if ($this->tipo_movimiento === TipoMovimientoPersonal::LICENCIA_SIN_REMUNERACION) {
            $causal = $this->subtipoEfectivo()?->etiqueta();

            return $this->tipo_movimiento->etiqueta().($causal ? " ({$causal})" : '');
        }

        return $this->subtipoEfectivo()?->etiqueta()
            ?? $this->tipo_movimiento?->etiqueta();
    }

    /**
     * Versión SQL de esAusenciaTemporal(). El predicado en PHP no sirve para
     * listar: obligaría a traer todos los movimientos y filtrarlos en memoria.
     *
     * Contempla las dos formas en que una ausencia queda escrita: con la
     * taxonomía de dos niveles el subtipo la identifica; los tipos planos
     * legados no tienen subtipo y se reconocen por el tipo.
     */
    public function scopeEsAusenciaTemporal(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereIn('subtipo_movimiento', [
                SubtipoMovimientoPersonal::COMISION_CON_REMUNERACION->value,
                SubtipoMovimientoPersonal::COMISION_SIN_REMUNERACION->value,
            ])
            // La licencia es ausencia con causal o sin ella: desde la fase 2.2
            // lleva subtipo, y las anteriores no.
            ->orWhereIn('tipo_movimiento', [
                TipoMovimientoPersonal::LICENCIA_SIN_REMUNERACION->value,
                TipoMovimientoPersonal::LICENCIA_CONSEJO->value,
            ])
            ->orWhere(function (Builder $legado) {
                $legado->whereNull('subtipo_movimiento')->whereIn('tipo_movimiento', [
                    TipoMovimientoPersonal::LICENCIA_SIN_REMUNERACION->value,
                    TipoMovimientoPersonal::COMISION_SERVICIOS->value,
                    TipoMovimientoPersonal::COMISION_SIN_REMUNERACION->value,
                ]);
            });
        });
    }

    /**
     * Ausencia vigente a una fecha. El período vive en fecha_inicio/fecha_fin;
     * sin fecha de fin se considera abierta. La que cerró un reintegro emitido
     * termina el día anterior al regreso (fase 2.4).
     */
    public function scopeAusenciaVigenteEn(Builder $query, string $fecha): Builder
    {
        return $query->whereIn('estado', [
            EstadoAccionPersonal::REGISTRADA->value,
            EstadoAccionPersonal::NOTIFICADA->value,
        ])
            ->whereDate('fecha_inicio', '<=', $fecha)
            ->where(function ($q) use ($fecha) {
                $q->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', $fecha);
            })
            ->whereDoesntHave('reintegros', fn (Builder $r) => $r
                ->whereIn('estado', [
                    EstadoAccionPersonal::REGISTRADA->value,
                    EstadoAccionPersonal::NOTIFICADA->value,
                ])
                ->whereDate('fecha_efectiva', '<=', $fecha))
            ->sinCeseDelAusenteAntesDe($fecha);
    }

    /**
     * Ausencia en curso a una fecha **o que todavía no empieza**.
     *
     * Es `ausenciaVigenteEn()` sin el límite de abajo. La pantalla de ausencias
     * y reemplazos existe para cubrir el hueco con personal de apoyo, y un
     * reemplazo se contrata **antes** de que el titular se vaya: filtrando por
     * «vigente hoy» solo se veía al que ya se había ido, y la licencia que
     * empieza la semana que viene no aparecía en ninguna parte (hallazgo N6).
     */
    public function scopeAusenciaEnCursoOPorVenirEn(Builder $query, string $fecha): Builder
    {
        return $query->whereIn('estado', [
            EstadoAccionPersonal::REGISTRADA->value,
            EstadoAccionPersonal::NOTIFICADA->value,
        ])
            ->where(function ($q) use ($fecha) {
                $q->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', $fecha);
            })
            ->whereDoesntHave('reintegros', fn (Builder $r) => $r
                ->whereIn('estado', [
                    EstadoAccionPersonal::REGISTRADA->value,
                    EstadoAccionPersonal::NOTIFICADA->value,
                ])
                ->whereDate('fecha_efectiva', '<=', $fecha))
            ->sinCeseDelAusenteAntesDe($fecha);
    }

    /**
     * El reintegro que ya se emitió —registrado o notificado—, si lo hay. Uno
     * en trámite todavía no cierra nada.
     */
    public function reintegroEmitido(): ?MovimientoPersonal
    {
        $reintegro = $this->reintegro;

        return $reintegro && in_array($reintegro->estado, [
            EstadoAccionPersonal::REGISTRADA,
            EstadoAccionPersonal::NOTIFICADA,
        ], true) ? $reintegro : null;
    }

    /**
     * Hasta cuándo dura de verdad la ausencia: el día anterior al regreso si
     * un reintegro emitido la cerró antes, y si no, su fecha de fin (fase
     * 2.4). Se deduce y no se escribe: la ausencia registrada ya no se
     * modifica.
     *
     * Y si el servidor cesó, como mucho hasta el día en que terminó su vínculo:
     * la comisión de un destituido seguía «en curso» en el listado de ausencias,
     * y la licencia del Consejo de una autoridad cesada se aplicaba igual
     * (hallazgo T5 de la tercera prueba). Si la cesación se anula, el contrato
     * se reabre y la ausencia vuelve a su fin.
     */
    public function finEfectivo(): ?CarbonInterface
    {
        $regreso = $this->reintegroEmitido()?->fecha_efectiva;
        $fin = $this->fecha_fin;

        if ($regreso) {
            $antes = $regreso->copy()->subDay();
            $fin = $fin && $fin->lt($antes) ? $fin : $antes;
        }

        $cese = $this->esAusenciaTemporal() ? $this->ceseDelAusente() : null;

        return $cese && ($fin === null || $cese->lt($fin)) ? $cese : $fin;
    }

    /**
     * El día en que terminó el vínculo del servidor ausente, si ya terminó: el
     * del último contrato que empezó a más tardar el día en que empieza la
     * ausencia. Null mientras ese vínculo siga vigente.
     *
     * Si quien lo llama precargó `servidor.contratos`, no consulta: el listado
     * de ausencias lo pide para cada fila.
     */
    public function ceseDelAusente(): ?CarbonInterface
    {
        $inicio = ($this->fecha_inicio ?? $this->fecha_efectiva)?->toDateString();

        if (! $inicio || ! $this->servidor_id) {
            return null;
        }

        $contratos = $this->relationLoaded('servidor') && $this->servidor?->relationLoaded('contratos')
            ? $this->servidor->contratos
            : ContratoServidor::where('servidor_id', $this->servidor_id)->get();

        $vinculo = $contratos
            ->filter(fn (ContratoServidor $c) => $c->estado !== EstadoContrato::CANCELADO
                && $c->fecha_inicio
                && $c->fecha_inicio->toDateString() <= $inicio)
            ->sortBy([['fecha_inicio', 'desc'], ['id', 'desc']])
            ->first();

        return $vinculo?->estado === EstadoContrato::TERMINADO ? $vinculo->fecha_fin : null;
    }

    /**
     * Versión SQL de ceseDelAusente(): fuera las ausencias cuyo servidor dejó de
     * tener vínculo antes de esa fecha (hallazgo T5). El vínculo es el del
     * último contrato que empezó a más tardar el día en que empieza la
     * ausencia; si después volvió con otro, ese no la revive.
     */
    public function scopeSinCeseDelAusenteAntesDe(Builder $query, string $fecha): Builder
    {
        $inicio = 'COALESCE('.$query->qualifyColumn('fecha_inicio').', '.$query->qualifyColumn('fecha_efectiva').')';

        return $query->whereNotExists(fn ($cerrado) => $cerrado->selectRaw('1')
            ->from('contratos_servidor as cerrado')
            ->whereColumn('cerrado.servidor_id', $query->qualifyColumn('servidor_id'))
            ->where('cerrado.estado', EstadoContrato::TERMINADO->value)
            ->whereDate('cerrado.fecha_fin', '<', $fecha)
            ->whereRaw("cerrado.fecha_inicio <= {$inicio}")
            ->whereNotExists(fn ($despues) => $despues->selectRaw('1')
                ->from('contratos_servidor as despues')
                ->whereColumn('despues.servidor_id', 'cerrado.servidor_id')
                ->where('despues.estado', '!=', EstadoContrato::CANCELADO->value)
                ->whereColumn('despues.fecha_inicio', '>', 'cerrado.fecha_inicio')
                ->whereRaw("despues.fecha_inicio <= {$inicio}")));
    }

    /**
     * Lo que el titular puede ver de sus propias acciones (diseño, 6.3): los
     * actos registrados o notificados, y los anulados que llegaron a tener
     * número —esos circularon y su anulación también le concierne—. Un
     * borrador anulado nunca fue nada.
     */
    public function scopeVisibleParaElTitular(Builder $query): Builder
    {
        return $query->whereIn('estado', array_map(
            fn (EstadoAccionPersonal $e) => $e->value,
            EstadoAccionPersonal::visiblesParaElTitular(),
        ))->where(function (Builder $q) {
            $q->where('estado', '!=', EstadoAccionPersonal::ANULADA->value)
                ->orWhereNotNull('codigo_registro');
        });
    }

    /**
     * Registrada, pero su efecto todavía no se aplicó porque rige más tarde
     * (diseño, 6.1 y 6.2; fase 1.6). No es un estado: es una situación que se
     * deduce, y el comando diario la cierra el día en que rige.
     */
    public function scopePendientesDeVigencia(Builder $query): Builder
    {
        return $query->whereIn('estado', [
            EstadoAccionPersonal::REGISTRADA->value,
            EstadoAccionPersonal::NOTIFICADA->value,
        ])
            ->whereNotNull('codigo_registro')
            ->whereNull('efecto_aplicado_en');
    }

    public function pendienteDeVigencia(): bool
    {
        return in_array($this->estado, [EstadoAccionPersonal::REGISTRADA, EstadoAccionPersonal::NOTIFICADA], true)
            && filled($this->codigo_registro)
            && $this->efecto_aplicado_en === null;
    }

    /**
     * Los ingresos que esperan la posesión dentro de su plazo para
     * presentarse (Reglamento a la LOSEP, Art. 20; fase 6.4). Solo los que
     * tienen plazo: los registrados antes de la fase no lo tienen y no alertan.
     */
    public function scopeSinPosesion(Builder $query): Builder
    {
        return $query->whereIn('estado', [
            EstadoAccionPersonal::REGISTRADA->value,
            EstadoAccionPersonal::NOTIFICADA->value,
        ])
            ->whereNotNull('presentacion_vence_el')
            ->whereNull('fecha_posesion');
    }

    /**
     * ¿Venció el plazo sin posesión? El nombramiento queda insubsistente
     * (Reglamento a la LOSEP, Art. 20): Talento Humano lo anula. El día del
     * vencimiento todavía cuenta.
     */
    public function presentacionVencida(): bool
    {
        return $this->presentacion_vence_el !== null
            && $this->fecha_posesion === null
            && in_array($this->estado, [EstadoAccionPersonal::REGISTRADA, EstadoAccionPersonal::NOTIFICADA], true)
            && $this->presentacion_vence_el->lessThan(today());
    }

    /** ¿Se posesionó después del día en que vencía su plazo? */
    public function posesionFueraDePlazo(): bool
    {
        return $this->presentacion_vence_el !== null
            && $this->fecha_posesion !== null
            && $this->fecha_posesion->greaterThan($this->presentacion_vence_el);
    }

    /**
     * ¿Tiene el documento del Ministerio? Depende del tipo y, desde la fase
     * 2.7, del instrumento: el registro del contrato de un ocasional no tiene,
     * porque el contrato se firma aparte.
     */
    public function tieneDocumentoImprimible(): bool
    {
        return (bool) $this->tipo_movimiento?->tieneDocumentoImprimible()
            && ($this->instrumento ?? InstrumentoActo::ACCION_PERSONAL)->tieneDocumento();
    }

    /**
     * ¿La ausencia es de una jefatura? Se cubre siempre con subrogación o
     * encargo, nunca con un reemplazo contratado [TH 19; fase 3.1]. El puesto
     * es el congelado en la acción, o el que el titular ocupa si no se guardó.
     */
    public function esAusenciaDeJefatura(): bool
    {
        $puesto = $this->puestoOrigen
            ?? Servidor::with('contratoVigente.puesto')->find($this->servidor_id)?->contratoVigente?->puesto;

        return (bool) $puesto?->es_jefe;
    }

    public function esRegistroDeContrato(): bool
    {
        return $this->instrumento === InstrumentoActo::REGISTRO_CONTRATO;
    }

    /** ¿Es un acto del contrato civil de Servicios Profesionales (fase 4.2)? */
    public function esDelContratoCivil(): bool
    {
        return $this->instrumento === InstrumentoActo::CONTRATO_CIVIL;
    }

    /** ¿Es un acto de un obrero, con su hoja de registro interno (fase 4.3)? */
    public function esDelRegistroInterno(): bool
    {
        return $this->instrumento === InstrumentoActo::DOCUMENTO_CT;
    }

    /** ¿Ya rige en esa fecha? */
    public function rigeEn(string $fecha): bool
    {
        return $this->fecha_efectiva !== null && $this->fecha_efectiva->toDateString() <= $fecha;
    }

    /** Las cesaciones: renuncia, destitución, jubilación… */
    public function cierraElVinculo(): bool
    {
        return (bool) $this->subtipoEfectivo()?->cierraVinculo();
    }

    public function esVisibleParaElTitular(): bool
    {
        if (! in_array($this->estado, EstadoAccionPersonal::visiblesParaElTitular(), true)) {
            return false;
        }

        return $this->estado !== EstadoAccionPersonal::ANULADA || filled($this->codigo_registro);
    }

    /** ¿La persona que pregunta es aquella sobre quien versa la acción? */
    public function esSobre(?User $usuario): bool
    {
        return $usuario?->servidor_id !== null
            && (int) $usuario->servidor_id === (int) $this->servidor_id;
    }
}
