<?php

namespace App\Models\Expediente;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoCampanaDocumentos;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Una campaña con la que Talento Humano pide la cédula, la papeleta o las dos
 * a los servidores (docs/diseno-actualizacion-documentos-identidad.md, 4.2).
 *
 * Si está programada, abierta o cerrada se calcula con las fechas y con
 * `cerrada_en`: abre y cierra sola, sin tarea programada.
 *
 * @property list<string> $tipos_documento
 * @property array{unidades?: list<int>, regimenes?: list<string>} $alcance
 */
class CampanaDocumentos extends Model
{
    use LogsActivity;

    protected $table = 'campanas_documentos';

    protected $fillable = [
        'nombre',
        'instrucciones',
        'tipos_documento',
        'alcance',
        'abre_el',
        'cierra_el',
        'cerrada_en',
        'alcance_fijado_en',
        'creada_por',
    ];

    protected function casts(): array
    {
        return [
            'tipos_documento'   => 'array',
            'alcance'           => 'array',
            'abre_el'           => 'date',
            'cierra_el'         => 'date',
            'cerrada_en'        => 'datetime',
            'alcance_fijado_en' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre', 'tipos_documento', 'alcance', 'abre_el', 'cierra_el', 'cerrada_en'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function estado(?Carbon $hoy = null): EstadoCampanaDocumentos
    {
        $hoy = ($hoy ?? today())->toDateString();

        if ($this->cerrada_en !== null || $this->cierra_el->toDateString() < $hoy) {
            return EstadoCampanaDocumentos::CERRADA;
        }

        return $this->abre_el->toDateString() > $hoy
            ? EstadoCampanaDocumentos::PROGRAMADA
            : EstadoCampanaDocumentos::ABIERTA;
    }

    /** Las que están abiertas hoy. */
    public function scopeAbiertas(Builder $query): Builder
    {
        $hoy = today()->toDateString();

        return $query->whereNull('cerrada_en')
            ->whereDate('abre_el', '<=', $hoy)
            ->whereDate('cierra_el', '>=', $hoy);
    }

    /** Programadas o abiertas: las que todavía pueden pedir algo. */
    public function scopeVivas(Builder $query): Builder
    {
        return $query->whereNull('cerrada_en')->whereDate('cierra_el', '>=', today()->toDateString());
    }

    /** @return list<DocumentoDeIdentidad> */
    public function documentos(): array
    {
        return array_values(array_filter(array_map(
            fn (string $tipo) => DocumentoDeIdentidad::tryFrom($tipo),
            $this->tipos_documento ?? [],
        )));
    }

    public function pide(DocumentoDeIdentidad $documento): bool
    {
        return in_array($documento->value, $this->tipos_documento ?? [], true);
    }

    /** @return list<int> */
    public function unidadesElegidas(): array
    {
        return array_values(array_map('intval', $this->alcance['unidades'] ?? []));
    }

    /** @return list<string> */
    public function regimenesElegidos(): array
    {
        return array_values($this->alcance['regimenes'] ?? []);
    }

    /** A quién alcanzaba el día que abrió. */
    public function alcanzados(): BelongsToMany
    {
        return $this->belongsToMany(Servidor::class, 'campana_documentos_alcanzados', 'campana_id', 'servidor_id');
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(EntregaDocumento::class, 'campana_id');
    }

    public function creadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creada_por');
    }
}
