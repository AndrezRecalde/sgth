<?php

namespace App\Models\InventarioTi;

use App\Enums\TipoContrato;
use App\Models\Expediente\Servidor;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * El contrato de vigencia tecnológica de un proceso de compra: el proveedor
 * mantiene los equipos durante unos años, con un cronograma, y un servidor
 * administra el contrato. En el Excel de TIC era un texto por equipo
 * («VIGENCIA TECNOLOGICA, PROCESO SIE-GADPE-018-2021; CRONOGRAMA…»).
 *
 * Desde el 2026-12-18 lleva el tipo de procedimiento (`TipoContrato`) y el PDF
 * del contrato, en el disco privado.
 */
class ContratoVigencia extends Model
{
    use SoftDeletes;

    protected $table = 'contratos_vigencia';

    protected $fillable = [
        'proceso', 'tipo_contrato', 'proveedor', 'objeto', 'administrador_id',
        'fecha_inicio', 'fecha_fin', 'observaciones', 'created_by', 'updated_by',
        'archivo_ruta', 'archivo_nombre', 'archivo_subido_por', 'archivo_subido_en',
    ];

    protected function casts(): array
    {
        return [
            'tipo_contrato'     => TipoContrato::class,
            'fecha_inicio'      => 'date',
            'fecha_fin'         => 'date',
            'archivo_subido_en' => 'datetime',
        ];
    }

    public function administrador(): BelongsTo
    {
        return $this->belongsTo(Servidor::class, 'administrador_id');
    }

    public function archivoSubidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archivo_subido_por');
    }

    public function cronograma(): HasMany
    {
        return $this->hasMany(CronogramaVigencia::class)->orderBy('fecha_desde')->orderBy('id');
    }

    public function bienes(): HasMany
    {
        return $this->hasMany(BienInformatico::class);
    }
}
