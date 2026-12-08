<?php

namespace App\Models\Pasantias;

use App\Enums\ModalidadPasantia;
use App\Enums\SituacionConvenio;
use App\Models\Expediente\Servidor;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Un convenio del GADPE con una institución educativa
 * (docs/diseno-pasantias.md, 6.8). La pasantía del Ministerio del Trabajo se
 * sustenta en uno vigente (Reglamento de la LOSEP, art. 149; D3).
 *
 * Su situación no se guarda: sale de las fechas y de si se terminó antes
 * (`situacionEn`). Un convenio terminado ya no se cambia.
 */
class ConvenioInstitucionEducativa extends Model
{
    use LogsActivity;

    protected $table = 'convenios_institucion_educativa';

    protected $fillable = [
        'institucion_educativa_id',
        'numero',
        'objeto',
        'modalidades',
        'fecha_suscripcion',
        'vigente_desde',
        'vigente_hasta',
        'administrador_servidor_id',
        'documento_ruta',
        'documento_nombre',
        'observacion',
        'terminado_en',
        'motivo_terminacion',
        'terminado_por',
        'created_by',
        'updated_by',
    ];

    /** La ruta del archivo no sale del API: se descarga por su endpoint. */
    protected $hidden = ['documento_ruta'];

    protected function casts(): array
    {
        return [
            'modalidades'       => 'array',
            'fecha_suscripcion' => 'date',
            'vigente_desde'     => 'date',
            'vigente_hasta'     => 'date',
            'terminado_en'      => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'numero', 'modalidades', 'vigente_desde', 'vigente_hasta', 'administrador_servidor_id',
                'documento_nombre', 'terminado_en', 'motivo_terminacion',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function institucion(): BelongsTo
    {
        return $this->belongsTo(InstitucionEducativa::class, 'institucion_educativa_id');
    }

    public function administrador(): BelongsTo
    {
        return $this->belongsTo(Servidor::class, 'administrador_servidor_id');
    }

    /** Las pasantías que se sustentan en él. */
    public function pasantias(): HasMany
    {
        return $this->hasMany(Pasantia::class, 'convenio_id');
    }

    /** Las que cubre, como enum, sin las que hubieran dejado de existir. */
    public function modalidadesCubiertas(): array
    {
        return array_values(array_filter(array_map(
            fn (string $valor) => ModalidadPasantia::tryFrom($valor),
            $this->modalidades ?? [],
        )));
    }

    public function cubre(ModalidadPasantia $modalidad): bool
    {
        return in_array($modalidad->value, $this->modalidades ?? [], true);
    }

    public function estaTerminado(): bool
    {
        return $this->terminado_en !== null;
    }

    /**
     * En qué punto está en esa fecha. Terminado antes de su fin, desde el día
     * de la terminación; por vencer, en los últimos 60 días antes de su fin
     * efectivo, que es la terminación si llega antes que el vencimiento.
     */
    public function situacionEn(CarbonInterface|string|null $fecha = null): SituacionConvenio
    {
        $dia = Carbon::parse($fecha ?? now())->startOfDay();

        if ($this->terminado_en && $this->terminado_en->lte($dia)) {
            return SituacionConvenio::TERMINADO;
        }
        if ($this->vigente_desde->gt($dia)) {
            return SituacionConvenio::POR_INICIAR;
        }
        if ($this->vigente_hasta?->lt($dia)) {
            return SituacionConvenio::VENCIDO;
        }

        $fin = $this->finEfectivo();

        return $fin !== null && (int) $dia->diffInDays($fin) <= SituacionConvenio::DIAS_DE_AVISO
            ? SituacionConvenio::POR_VENCER
            : SituacionConvenio::VIGENTE;
    }

    /**
     * El último día que rige: el vencimiento o, si se terminó antes, la víspera
     * de la terminación. Sin ninguno de los dos, no tiene fin. Antes «por
     * vencer» miraba solo el vencimiento, y uno terminado en pocos días salía
     * «vigente» (revisión del #758).
     */
    public function finEfectivo(): ?Carbon
    {
        $vispera = $this->terminado_en?->copy()->subDay();

        return match (true) {
            $vispera === null           => $this->vigente_hasta,
            $this->vigente_hasta === null => $vispera,
            default                     => $vispera->min($this->vigente_hasta),
        };
    }

    /**
     * Los que rigen en todo el período: empezaron, no vencen antes del fin y no
     * se terminan dentro. Sin fin, basta con el día de inicio.
     */
    public function scopeQueRigenEntre(Builder $query, string $desde, ?string $hasta = null): Builder
    {
        $hasta ??= $desde;

        return $query->whereDate('vigente_desde', '<=', $desde)
            ->where(fn (Builder $q) => $q->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $hasta))
            ->where(fn (Builder $q) => $q->whereNull('terminado_en')->orWhereDate('terminado_en', '>', $hasta));
    }
}
