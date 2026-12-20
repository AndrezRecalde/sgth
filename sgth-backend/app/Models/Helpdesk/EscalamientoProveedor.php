<?php

namespace App\Models\Helpdesk;

use App\Enums\VeredictoProveedor;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una vez que un ticket fue al proveedor de un contrato
 * (docs/diseno-mantenimientos-y-proveedor-tic.md, §4.9): el requerimiento
 * `RP-AAAA-NNNN` con el diagnóstico de TIC, quién lo recibió o lo devolvió, y
 * el veredicto del proveedor con lo que hizo.
 *
 * Está abierto mientras no tenga veredicto ni se haya devuelto; un ticket
 * tiene uno abierto a la vez. Quién lo gestiona sale del contrato: si cambia
 * su administrador, pasa al nuevo.
 */
class EscalamientoProveedor extends Model
{
    protected $table = 'escalamientos_proveedor';

    /**
     * El veredicto que resuelve el ticket lo hace en el mismo paso: su
     * `veredicto_en` y el `resuelto_en` del ticket no se separan más que esto.
     * Más tarde, el ticket se reabrió y lo resolvió TIC.
     */
    public const SEGUNDOS_DEL_MISMO_PASO = 60;

    protected $fillable = [
        'ticket_id', 'contrato_vigencia_id', 'numero', 'diagnostico', 'escalado_por', 'escalado_en',
        'recibido_por', 'recibido_en', 'devuelto_por', 'devuelto_en', 'motivo_devolucion',
        'documento_generado_en',
        'veredicto', 'resolucion_proveedor', 'atendido_en', 'tecnico_proveedor', 'informe_ruta', 'informe_nombre',
        'veredicto_por', 'veredicto_en', 'mantenimiento_id',
    ];

    protected function casts(): array
    {
        return [
            'escalado_en'           => 'datetime',
            'recibido_en'           => 'datetime',
            'devuelto_en'           => 'datetime',
            'documento_generado_en' => 'datetime',
            'veredicto'             => VeredictoProveedor::class,
            'atendido_en'           => 'date',
            'veredicto_en'          => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(ContratoVigencia::class, 'contrato_vigencia_id')->withTrashed();
    }

    public function mantenimiento(): BelongsTo
    {
        return $this->belongsTo(MantenimientoBien::class, 'mantenimiento_id');
    }

    public function escaladoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'escalado_por');
    }

    public function recibidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recibido_por');
    }

    public function devueltoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'devuelto_por');
    }

    public function veredictoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'veredicto_por');
    }

    public function abierto(): bool
    {
        return $this->veredicto === null && $this->devuelto_en === null;
    }

    public function scopeAbiertos(Builder $query): Builder
    {
        return $query->whereNull('veredicto')->whereNull('devuelto_en');
    }
}
