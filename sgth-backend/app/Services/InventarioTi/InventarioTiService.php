<?php
namespace App\Services\InventarioTi;
use App\Contracts\InventarioTi\InventarioTiServiceInterface;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\AsignacionBien;
use App\Models\InventarioTi\BajaBien;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\InventarioTi\MovimientoUbicacionBien;
final class InventarioTiService implements InventarioTiServiceInterface
{
    /**
     * Lo que queda aquí es el historial. La ficha del equipo se mudó a
     * `BienInformaticoService` (1.1), la custodia a `CustodiaService` (1.3), la
     * baja a `BajaService` (1.6) y la auditoría física, que era simulada, a
     * `ConstatacionService` (5.2).
     */

    /**
     * La vida del bien: quién lo ha tenido y qué se le ha hecho.
     *
     * Devolvía un molde vacío —`bien` a null y las dos listas sin nada— y el
     * controlador ni siquiera tenía el método que la ruta declaraba, así que
     * `bienes/{id}/historial` respondía con un 500. Los modelos y sus tablas
     * estaban completos desde el principio.
     *
     * @return array{bien: BienInformatico, asignaciones: mixed, mantenimientos: mixed, bajas: mixed, ubicaciones: mixed}
     */
    public function obtenerFichaTecnicaCompleta(array $filtros): array
    {
        $bien = BienInformatico::with(['tipo', 'marca', 'origen'])
            ->findOrFail($filtros['bien_informatico_id']);

        return [
            'bien' => $bien,
            // De la más reciente a la más antigua: lo que interesa de un
            // historial es dónde está el bien ahora y de dónde viene.
            // Con la unidad del custodio: sin ella, la tarjeta «Custodia
            // vigente» decía siempre «Unidad: —» (prueba funcional de
            // Tecnologías, 2026-12-10).
            'asignaciones' => AsignacionBien::with([
                'servidor:id,nombre,apellido,cedula,unidad_administrativa_id',
                'servidor.unidadAdministrativa:id,nombre,acronimo',
                'usuario:id,nombre,apellido,cedula',
                'anterior:id,servidor_id', 'anterior.servidor:id,nombre,apellido,cedula',
                'registradaPor:id,usuario_ti,email,servidor_id', 'registradaPor.servidor:id,nombre,apellido',
            ])
                ->where('bien_informatico_id', $bien->id)
                ->orderByDesc('fecha_asignacion')
                ->orderByDesc('id')
                ->get(),
            // Con los anulados: el historial no esconde lo que se corrigió. Los
            // sin fecha (del Excel de TIC) van al final.
            'mantenimientos' => MantenimientoBien::with([
                'tecnico:id,usuario_ti,email,servidor_id', 'tecnico.servidor:id,nombre,apellido',
                'contratoVigencia:id,proceso,proveedor',
                'registradoPor:id,usuario_ti,email,servidor_id', 'registradoPor.servidor:id,nombre,apellido',
                'anuladoPor:id,usuario_ti,email,servidor_id', 'anuladoPor.servidor:id,nombre,apellido',
            ])
                ->withExists('campaniaEquipo as de_campania')
                ->where('bien_informatico_id', $bien->id)
                ->orderByRaw('fecha_mantenimiento DESC NULLS LAST')
                ->orderByDesc('id')
                ->get(),
            // Las bajas, también las rechazadas: un informe que no prosperó
            // dice que el equipo ya dio problemas.
            'bajas' => BajaBien::with([
                'informadoPor:id,usuario_ti,email,servidor_id', 'informadoPor.servidor:id,nombre,apellido',
                'aprobadoPor:id,usuario_ti,email,servidor_id', 'aprobadoPor.servidor:id,nombre,apellido',
                'rechazadoPor:id,usuario_ti,email,servidor_id', 'rechazadoPor.servidor:id,nombre,apellido',
                'principal.bien:id,codigo_institucional', 'ticket:id,codigo_ticket',
            ])
                ->where('bien_informatico_id', $bien->id)
                ->orderByDesc('fecha_informe')
                ->orderByDesc('id')
                ->get(),
            // Por dónde ha estado: cada cambio de ubicación, el último primero.
            'ubicaciones' => MovimientoUbicacionBien::with([
                'anterior:id,sede,piso', 'nueva:id,sede,piso',
                'registradoPor:id,usuario_ti,email,servidor_id', 'registradoPor.servidor:id,nombre,apellido',
            ])
                ->where('bien_informatico_id', $bien->id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (MovimientoUbicacionBien $m) => [
                    'id'             => $m->id,
                    'fecha'          => $m->created_at->toIso8601String(),
                    'anterior'       => $m->anterior?->nombre,
                    'nueva'          => $m->nueva?->nombre,
                    'motivo'         => MovimientoUbicacionBien::MOTIVOS[$m->motivo] ?? $m->motivo,
                    'detalle'        => $m->detalle,
                    'registrado_por' => $m->registradoPor?->nombre_completo,
                ]),
        ];
    }
}
