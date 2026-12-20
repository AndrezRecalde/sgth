<?php

namespace App\Contracts\Helpdesk;

use App\Models\Helpdesk\EscalamientoProveedor;
use App\Models\Helpdesk\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/** Escalar un ticket al proveedor de un contrato (docs/diseno-mantenimientos-y-proveedor-tic.md, §4). */
interface EscalamientoProveedorServiceInterface
{
    /**
     * Los contratos vigentes a los que se puede escalar, primero el que cubre
     * el equipo —el del ticket, o `$bienId` si se elige al escalar—, con el
     * aviso si su administrador no recibiría el correo. El del equipo va
     * aunque haya vencido, con `vigente` en falso.
     *
     * @return list<array<string, mixed>>
     */
    public function contratosPara(Ticket $ticket, ?int $bienId = null): array;

    /**
     * Al proveedor, con el contrato y el diagnóstico de TIC: queda «por recibir
     * del administrador» y se le avisa.
     *
     * @param  array{contrato_vigencia_id: int, diagnostico: string, bien_informatico_id?: ?int}  $datos
     */
    public function escalar(Ticket $ticket, User $user, array $datos): Ticket;

    /** El administrador lo recibe: queda «con el proveedor». */
    public function recibir(Ticket $ticket, User $user): Ticket;

    /** El administrador lo devuelve a TIC sin pasarlo al proveedor: vuelve al técnico. */
    public function devolver(Ticket $ticket, User $user, string $motivo): Ticket;

    /**
     * Lo que dijo el proveedor. Atendido o reemplazado: resuelto, con el
     * mantenimiento correctivo del proveedor. No cubierto o sin arreglo: vuelve al técnico.
     *
     * @param  array{veredicto: string, resolucion_proveedor: string, atendido_en: string, tecnico_proveedor?: ?string, estado_equipo?: ?string}  $datos
     */
    public function registrarVeredicto(Ticket $ticket, User $user, array $datos, ?UploadedFile $informe = null): Ticket;

    /** Dónde está el informe del proveedor en el disco privado, si lo hay. */
    public function rutaInforme(EscalamientoProveedor $escalamiento): ?string;
}
