<?php

namespace App\Services\Helpdesk\Proveedor;

use App\Enums\Permiso;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\User;

/**
 * El administrador de un contrato es un servidor, no un usuario
 * (docs/diseno-mantenimientos-y-proveedor-tic.md, §2). Para recibir el aviso
 * del proveedor y gestionar el ticket necesita una cuenta activa, con correo y
 * con la bandeja de TIC, que es donde lo ve (D2: siempre es personal de TIC).
 * Sin ella no se escala a ese contrato (§4.2), y el contrato lo avisa (§5).
 */
final class AdministradorDelContrato
{
    /** Los permisos que abren la bandeja de tickets de TIC, como su menú. */
    private const BANDEJA = [Permiso::GESTIONAR_TICKETS, Permiso::VER_TICKETS_TODOS];

    /** La cuenta con la que recibe el aviso, o null si no tiene una que sirva. */
    public function cuenta(ContratoVigencia $contrato): ?User
    {
        return $this->problema($contrato) === null ? $this->activa($contrato) : null;
    }

    /** Por qué no recibiría el aviso; null si lo recibe. */
    public function problema(ContratoVigencia $contrato): ?string
    {
        if (! $contrato->administrador_id) {
            return 'El contrato no tiene administrador: regístrelo en Configuración → Contratos.';
        }

        $cuenta = $this->activa($contrato);
        if (! $cuenta) {
            return 'El administrador del contrato no tiene cuenta en el SGTH: no recibiría el aviso.';
        }
        if (trim((string) $cuenta->email) === '') {
            return 'La cuenta del administrador del contrato no tiene correo: no recibiría el aviso.';
        }
        if (! $cuenta->canAny(array_map(fn (Permiso $p) => $p->value, self::BANDEJA))) {
            return 'El administrador del contrato no tiene acceso a la mesa de ayuda de TIC: no vería el ticket.';
        }

        return null;
    }

    /** Si el usuario es hoy el administrador del contrato. */
    public function es(User $user, ?ContratoVigencia $contrato): bool
    {
        return $contrato !== null && $user->servidor_id !== null
            && (int) $contrato->administrador_id === (int) $user->servidor_id;
    }

    private function activa(ContratoVigencia $contrato): ?User
    {
        return $contrato->administrador_id
            ? User::where('servidor_id', $contrato->administrador_id)->where('activo', true)->orderBy('id')->first()
            : null;
    }
}
