<?php

namespace App\Models\Pasantias;

use App\Enums\EstadoPasantia;
use App\Enums\ModalidadPasantia;
use App\Enums\SituacionPasantia;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\Servidor;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Un período de un estudiante en el GADPE, en cualquiera de las modalidades
 * (docs/diseno-pasantias.md, 6.1 y 6.3). Se guarda el estado; la situación de
 * una registrada sale de las fechas (`situacionEn`).
 *
 * @property ModalidadPasantia $modalidad
 * @property EstadoPasantia $estado
 * @property Carbon $fecha_inicio
 * @property Carbon $fecha_fin_prevista
 * @property list<int> $dias_jornada
 * @property ?string $enlace_codigo
 * @property ?Carbon $enlace_generado_en
 */
class Pasantia extends Model
{
    use LogsActivity;

    protected $table = 'pasantias';

    protected $fillable = [
        'pasante_id', 'modalidad', 'institucion_educativa_id', 'convenio_id',
        'oficio_institucion_numero', 'oficio_institucion_fecha', 'oficio_institucion_firmante', 'oficio_institucion_cargo',
        'carrera', 'nivel', 'tutor_academico_nombre', 'tutor_academico_correo', 'tutor_academico_telefono',
        'unidad_administrativa_id', 'tutor_servidor_id', 'tutor_designado_por', 'tutor_designado_en',
        'oficio_aceptacion_quipux',
        'fecha_inicio', 'fecha_fin_prevista', 'dias_jornada', 'hora_entrada', 'hora_salida',
        'horas_requeridas', 'actividades_planificadas',
        'reconocimiento_mensual', 'certificacion_presupuestaria', 'iess_entrada', 'iess_salida',
        'estado', 'motivo_anulacion', 'anulada_por', 'anulada_en',
        'fecha_fin_real', 'motivo_terminacion', 'detalle_terminacion', 'cerrada_por', 'cerrada_en',
        'enlace_codigo', 'enlace_generado_por', 'enlace_generado_en',
        'created_by', 'updated_by',
    ];

    /** El código abre el enlace del estudiante: no viaja si no se pide. */
    protected $hidden = ['enlace_codigo'];

    protected function casts(): array
    {
        return [
            'modalidad'                => ModalidadPasantia::class,
            'estado'                   => EstadoPasantia::class,
            'oficio_institucion_fecha' => 'date',
            'tutor_designado_en'       => 'datetime',
            'fecha_inicio'             => 'date',
            'fecha_fin_prevista'       => 'date',
            'dias_jornada'             => 'array',
            'horas_requeridas'         => 'integer',
            'reconocimiento_mensual'   => 'decimal:2',
            'iess_entrada'             => 'date',
            'iess_salida'              => 'date',
            'anulada_en'               => 'datetime',
            'fecha_fin_real'           => 'date',
            'motivo_terminacion'       => \App\Enums\MotivoTerminacionPasantia::class,
            'cerrada_en'               => 'datetime',
            'enlace_generado_en'       => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'modalidad', 'institucion_educativa_id', 'convenio_id', 'unidad_administrativa_id',
                'tutor_servidor_id', 'fecha_inicio', 'fecha_fin_prevista', 'dias_jornada', 'hora_entrada',
                'hora_salida', 'reconocimiento_mensual', 'estado', 'motivo_anulacion',
                'fecha_fin_real', 'motivo_terminacion',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function pasante(): BelongsTo
    {
        return $this->belongsTo(Pasante::class);
    }

    public function institucion(): BelongsTo
    {
        return $this->belongsTo(InstitucionEducativa::class, 'institucion_educativa_id');
    }

    public function convenio(): BelongsTo
    {
        return $this->belongsTo(ConvenioInstitucionEducativa::class, 'convenio_id');
    }

    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadAdministrativa::class, 'unidad_administrativa_id');
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class, 'tutor_servidor_id');
    }

    public function tutorDesignadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tutor_designado_por');
    }

    public function anuladaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulada_por');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(PasantiaDocumento::class)->orderBy('created_at')->orderBy('id');
    }

    /** La evaluación final del tutor (diseño, 6.6). */
    public function evaluacion(): HasOne
    {
        return $this->hasOne(EvaluacionPasantia::class);
    }

    /** Los certificados y constancias emitidos, el último primero (diseño, 6.7). */
    public function emisiones(): HasMany
    {
        return $this->hasMany(EmisionCertificadoPasantia::class)->orderByDesc('emitido_en')->orderByDesc('id');
    }

    public function cerradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrada_por');
    }

    public function enlaceGeneradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enlace_generado_por');
    }

    /** La dirección del enlace del estudiante, si tiene uno vigente. */
    public function urlEnlace(): ?string
    {
        return $this->enlace_codigo
            ? rtrim((string) config('app.frontend_url'), '/').'/pasantia/'.$this->enlace_codigo
            : null;
    }

    /**
     * Hasta cuándo va: el día que se fue, si terminó antes, o el previsto. Es
     * el fin del período para la asistencia y para los cruces.
     */
    public function fechaFin(): Carbon
    {
        return ($this->fecha_fin_real ?? $this->fecha_fin_prevista)->copy();
    }

    /** Los meses de asistencia confirmados con la hoja de firmas. */
    public function meses(): HasMany
    {
        return $this->hasMany(AsistenciaMensualPasantia::class)->orderBy('mes');
    }

    public function estaRegistrada(): bool
    {
        return $this->estado === EstadoPasantia::REGISTRADA;
    }

    /** En qué punto está ese día (diseño, 6.3). */
    public function situacionEn(CarbonInterface|string|null $fecha = null): SituacionPasantia
    {
        $dia = Carbon::parse($fecha ?? now())->startOfDay();

        return match ($this->estado) {
            EstadoPasantia::FINALIZADA => SituacionPasantia::FINALIZADA,
            EstadoPasantia::TERMINADA  => SituacionPasantia::TERMINADA,
            EstadoPasantia::ANULADA    => SituacionPasantia::ANULADA,
            EstadoPasantia::REGISTRADA => match (true) {
                $dia->lt($this->fecha_inicio)       => SituacionPasantia::POR_INICIAR,
                $dia->lte($this->fecha_fin_prevista) => SituacionPasantia::EN_CURSO,
                default                             => SituacionPasantia::POR_CERRAR,
            },
        };
    }

    /** La misma regla que `situacionEn`, escrita para filtrar en la base. */
    public function scopeEnSituacion(Builder $query, SituacionPasantia $situacion, ?string $fecha = null): Builder
    {
        $hoy = $fecha ?? now()->toDateString();

        if (! $situacion->esDeRegistrada()) {
            return $query->where('estado', $situacion->value);
        }

        $query->where('estado', EstadoPasantia::REGISTRADA->value);

        return match ($situacion) {
            SituacionPasantia::POR_INICIAR => $query->whereDate('fecha_inicio', '>', $hoy),
            SituacionPasantia::EN_CURSO    => $query->whereDate('fecha_inicio', '<=', $hoy)->whereDate('fecha_fin_prevista', '>=', $hoy),
            default                        => $query->whereDate('fecha_fin_prevista', '<', $hoy),
        };
    }

    /** Horas de un día de la jornada declarada, de la entrada a la salida. */
    public function horasDiarias(): float
    {
        return self::horasEntre((string) $this->hora_entrada, (string) $this->hora_salida);
    }

    public function horasSemanales(): float
    {
        return round($this->horasDiarias() * count($this->dias_jornada ?? []), 2);
    }

    public static function horasEntre(string $entrada, string $salida): float
    {
        $desde = Carbon::createFromFormat('H:i', substr($entrada, 0, 5));
        $hasta = Carbon::createFromFormat('H:i', substr($salida, 0, 5));

        return round($desde->diffInMinutes($hasta, false) / 60, 2);
    }
}
