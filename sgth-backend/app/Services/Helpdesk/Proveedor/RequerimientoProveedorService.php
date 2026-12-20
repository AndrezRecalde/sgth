<?php

namespace App\Services\Helpdesk\Proveedor;

use App\Contracts\Comunicacion\IdentidadInstitucionalServiceInterface;
use App\Exceptions\ReglaNegocioException;
use App\Models\Helpdesk\EscalamientoProveedor;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * El «Requerimiento de atención técnica» para el proveedor
 * (docs/diseno-mantenimientos-y-proveedor-tic.md, §4.7): lo imprime el
 * administrador del contrato, o el jefe de TIC como suplente, cuando recibe
 * el ticket, y lo envía al proveedor por el canal oficial. El sistema no le
 * manda nada al proveedor.
 *
 * Lleva el contrato, el equipo, lo que reportó el servidor y el diagnóstico
 * de TIC, con la firma del administrador. La primera vez que se imprime queda
 * la fecha del requerimiento (`documento_generado_en`); una reimpresión la
 * conserva, para que el papel diga siempre lo mismo.
 */
final class RequerimientoProveedorService
{
    private const RELACIONES = [
        'contrato.administrador.puesto.cargo', 'escaladoPor.servidor',
        'ticket.solicitante.unidadAdministrativa', 'ticket.problemaFrecuente:id,nombre',
        'ticket.bien.tipo', 'ticket.bien.marca', 'ticket.bien.ubicacion', 'ticket.bien.asignacionVigente.servidor',
    ];

    public function __construct(private readonly IdentidadInstitucionalServiceInterface $identidad) {}

    /** @return array{content: string, filename: string} */
    public function generar(EscalamientoProveedor $escalamiento): array
    {
        if (! $escalamiento->recibido_en) {
            throw new ReglaNegocioException('El requerimiento se imprime cuando el administrador del contrato recibe el ticket.');
        }

        // Solo la primera vez, aunque dos lo pidan a la vez.
        EscalamientoProveedor::whereKey($escalamiento->id)->whereNull('documento_generado_en')->update(['documento_generado_en' => now()]);
        $escalamiento->refresh()->load(self::RELACIONES);
        $fecha = $escalamiento->documento_generado_en;

        $pdf = Pdf::loadView('pdf.helpdesk.requerimiento-proveedor', [
            'escalamiento' => $escalamiento,
            'ticket'       => $escalamiento->ticket,
            // El logo vigente el día del requerimiento, como los demás documentos (D3).
            ...$this->identidad->paraDocumento($fecha),
        ])->setPaper('a4', 'portrait');

        return ['content' => $pdf->output(), 'filename' => "requerimiento-{$escalamiento->numero}.pdf"];
    }
}
