<?php

namespace App\Models\Pasantias;

use App\Enums\TipoInstitucionEducativa;
use App\Models\Geografia\Canton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Una universidad, escuela politécnica, instituto o colegio del que vienen
 * estudiantes (docs/diseno-pasantias.md, 6.8). El catálogo se arma a medida
 * que llegan; no se importa el listado nacional. No se borra: se desactiva,
 * y deja de ofrecerse.
 *
 * Puede ser extranjera, como la UNIR: entonces lleva su país y no un cantón.
 */
class InstitucionEducativa extends Model
{
    use LogsActivity;

    protected $table = 'instituciones_educativas';

    public const ECUADOR = 'Ecuador';

    protected $fillable = ['nombre', 'siglas', 'tipo', 'pais', 'canton_id', 'activa', 'created_by', 'updated_by'];

    /** Como en la base: sin país, es de Ecuador. */
    protected $attributes = ['pais' => self::ECUADOR];

    protected function casts(): array
    {
        return [
            'tipo'   => TipoInstitucionEducativa::class,
            'activa' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre', 'siglas', 'tipo', 'pais', 'canton_id', 'activa'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function esExtranjera(): bool
    {
        return $this->pais !== self::ECUADOR;
    }

    public function canton(): BelongsTo
    {
        return $this->belongsTo(Canton::class);
    }

    public function convenios(): HasMany
    {
        return $this->hasMany(ConvenioInstitucionEducativa::class);
    }
}
