<?php

namespace App\Http\Controllers\Autoservicio;

use App\Http\Controllers\Controller;
use App\Http\Resources\Autoservicio\MiRolDePagoResource;
use App\Http\Resources\Autoservicio\MiRolDePagoResumenResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\Servidor;
use App\Services\Nomina\Olympo\RolesDePagoOlympo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Mis roles de pago» del Portal (docs/analisis-rol-de-pago-olympo.md): los
 * roles que Financiero cerró en Olympo, siempre los del propio servidor.
 *
 * La cédula sale del expediente vinculado a la sesión, nunca de la petición.
 * El detalle se pide por el número del rol, y uno ajeno responde igual que uno
 * que no existe: 404.
 *
 * Si Olympo no responde, bootstrap/app.php contesta 503.
 */
final class MisRolesDePagoController extends Controller
{
    public function __construct(private readonly RolesDePagoOlympo $roles) {}

    /**
     * Los roles de un año y los años que tienen roles. Sin `anio`, el más
     * reciente.
     */
    public function index(Request $request): JsonResponse
    {
        $validados = $request->validate([
            'anio' => ['nullable', 'integer', 'min:2024', 'max:'.now()->year],
        ]);

        // Una sola respuesta, con la misma forma en todos los casos: cuando no
        // hay nada que mostrar, el mensaje dice por qué.
        $cedula = $this->cedula($request);
        $anios = $cedula === null ? [] : $this->roles->anios($cedula);
        $anio = $anios === [] ? null : (int) ($validados['anio'] ?? $anios[0]);
        $roles = $anio === null ? [] : $this->roles->delAnio($cedula, $anio);

        return ApiResponse::ok(
            [
                'anios' => $anios,
                'anio'  => $anio,
                'roles' => MiRolDePagoResumenResource::collection($roles),
            ],
            match (true) {
                $cedula === null => 'Su usuario no está vinculado a un expediente.',
                $anio === null   => 'No encontramos roles de pago para su cédula en el sistema financiero.',
                $roles === []    => "No tiene roles de pago de {$anio}.",
                default          => "Sus roles de pago de {$anio}.",
            },
        );
    }

    /** Un rol completo: encabezado, líneas y totales. */
    public function show(Request $request, int $rol): JsonResponse
    {
        $cedula = $this->cedula($request);
        $detalle = $cedula === null ? null : $this->roles->detalle($cedula, $rol);

        if (! $detalle) {
            return ApiResponse::noEncontrado('No encontramos ese rol de pago.');
        }

        return ApiResponse::ok(new MiRolDePagoResource($detalle), 'Su rol de pago.');
    }

    private function cedula(Request $request): ?string
    {
        $servidorId = $request->user()->servidor_id;
        $cedula = $servidorId ? Servidor::whereKey($servidorId)->value('cedula') : null;

        return filled($cedula) ? trim($cedula) : null;
    }
}
