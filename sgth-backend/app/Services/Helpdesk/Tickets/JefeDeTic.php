<?php

namespace App\Services\Helpdesk\Tickets;

use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\Servidor;
use App\Services\Estructura\FirmanteOrganigramaService;

/**
 * Quién pide las actividades relevantes (2026-12-14): el Jefe de la Unidad de
 * TIC según la estructura orgánica, o quien lo subroga ese día. La unidad sale
 * de su código en `config/helpdesk.php`, como las subunidades.
 */
final class JefeDeTic
{
    public function __construct(private readonly FirmanteOrganigramaService $organigrama) {}

    public function en(string $fecha): ?Servidor
    {
        $unidadId = UnidadAdministrativa::where('codigo', config('helpdesk.unidad_tic_codigo'))->value('id');

        return $unidadId ? $this->organigrama->jefeDeUnidadEn($unidadId, $fecha)['servidor'] : null;
    }
}
