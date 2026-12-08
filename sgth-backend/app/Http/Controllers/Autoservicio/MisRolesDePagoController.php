<?php

namespace App\Http\Controllers\Autoservicio;

use App\Contracts\Comunicacion\IdentidadInstitucionalServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Resources\Autoservicio\MiRolDePagoResource;
use App\Http\Resources\Autoservicio\MiRolDePagoResumenResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\Servidor;
use App\Services\Nomina\Olympo\RolDePago;
use App\Services\Nomina\Olympo\RolesDePagoOlympo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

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
    public function __construct(
        private readonly RolesDePagoOlympo $roles,
        private readonly IdentidadInstitucionalServiceInterface $identidad,
    ) {}

    /**
     * Los roles de un mes («AAAA-MM») y los meses que tienen roles. Sin
     * `mes`, el más reciente. Antes se filtraba por año; el servidor busca el
     * rol de un mes concreto, así que el filtro es el mes (2026-12-01).
     */
    public function index(Request $request): JsonResponse
    {
        $validados = $request->validate([
            'mes' => ['nullable', 'date_format:Y-m', 'after_or_equal:2024-01', 'before_or_equal:'.now()->format('Y-m')],
        ]);

        // Una sola respuesta, con la misma forma en todos los casos: cuando no
        // hay nada que mostrar, el mensaje dice por qué.
        $cedula = $this->cedula($request);
        $meses = $cedula === null ? [] : $this->roles->meses($cedula);
        $mes = $meses === [] ? null : (string) ($validados['mes'] ?? $meses[0]);
        $roles = $mes === null ? [] : $this->roles->delMes($cedula, $mes);
        $mesEnLetras = $mes === null ? '' : Carbon::createFromFormat('!Y-m', $mes)->locale('es')->isoFormat('MMMM [de] YYYY');

        return ApiResponse::ok(
            [
                'meses' => $meses,
                'mes'   => $mes,
                'roles' => MiRolDePagoResumenResource::collection($roles),
            ],
            match (true) {
                $cedula === null => 'Su usuario no está vinculado a un expediente.',
                $mes === null    => 'No encontramos roles de pago para su cédula en el sistema financiero.',
                $roles === []    => "No tiene roles de pago de {$mesEnLetras}.",
                default          => "Sus roles de pago de {$mesEnLetras}.",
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

    /**
     * El rol en PDF, con el estilo de la casa: lo mismo que la pantalla. Un
     * rol ajeno responde 404, igual que en `show`.
     */
    public function pdf(Request $request, int $rol): Response|JsonResponse
    {
        $cedula = $this->cedula($request);
        $detalle = $cedula === null ? null : $this->roles->detalle($cedula, $rol);

        if (! $detalle) {
            return ApiResponse::noEncontrado('No encontramos ese rol de pago.');
        }

        $pdf = app('dompdf.wrapper')
            ->setPaper('a4', 'portrait')
            ->loadView('pdf.autoservicio.rol-de-pago', [
                'rol' => $detalle,
                // El logo vigente en el mes del rol.
                ...$this->identidad->paraDocumento(Carbon::parse($detalle->resumen->periodoHasta)),
                // La unidad financiera de Estructura, tal cual (revisión de
                // los PDF, 2026-12-08).
                'dependencia' => app(\App\Services\Estructura\DependenciaDelDocumento::class)->financiera(),
            ]);

        // Sin esto, DejaVu entera pesa cerca de 1 MB por PDF; con el
        // subconjunto queda en unos 135 KB y se ve igual (hallazgo del #665).
        $pdf->getDomPDF()->getOptions()->setIsFontSubsettingEnabled(true);

        return $pdf->download(self::nombreDelArchivo($detalle));
    }

    /** «rol-de-pago_2026-10_mensual.pdf»: se ordena por mes en la carpeta de descargas. */
    private static function nombreDelArchivo(RolDePago $rol): string
    {
        return 'rol-de-pago_'
            .substr($rol->resumen->periodoDesde, 0, 7)
            .'_'.Str::slug($rol->resumen->tipo)
            .'.pdf';
    }

    private function cedula(Request $request): ?string
    {
        $servidorId = $request->user()->servidor_id;
        $cedula = $servidorId ? Servidor::whereKey($servidorId)->value('cedula') : null;

        return filled($cedula) ? trim($cedula) : null;
    }
}
