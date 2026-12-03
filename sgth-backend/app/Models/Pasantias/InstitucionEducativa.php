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
 */
class InstitucionEducativa extends Model
{
    use LogsActivity;

    protected $table = 'instituciones_educativas';

    protected $fillable = ['nombre', 'siglas', 'tipo', 'canton_id', 'activa', 'created_by', 'updated_by'];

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
            ->logOnly(['nombre', 'siglas', 'tipo', 'canton_id', 'activa'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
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
