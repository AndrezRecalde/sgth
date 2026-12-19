<?php

namespace App\Models\Helpdesk;

use App\Models\Estructura\UnidadAdministrativa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * La categoría de un ticket (D7): de qué se trata y qué subunidad de TIC lo
 * atiende por defecto. La de hardware lleva el equipo, y al resolverse queda
 * el mantenimiento en su ficha.
 */
class CategoriaTicket extends Model
{
    use SoftDeletes;

    protected $table = 'categorias_ticket';

    protected $fillable = ['nombre', 'es_hardware', 'es_consumibles', 'tipo_soporte_sugerido', 'descripcion', 'unidad_tic_id', 'activa'];

    protected function casts(): array
    {
        // La pista del tipo de soporte al resolver (2026-12-19); no queda marcada.
        return ['es_hardware' => 'boolean', 'es_consumibles' => 'boolean', 'activa' => 'boolean', 'tipo_soporte_sugerido' => \App\Enums\TipoSoporte::class];
    }

    public function unidadTic(): BelongsTo
    {
        return $this->belongsTo(UnidadAdministrativa::class, 'unidad_tic_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'categoria_id');
    }
}
