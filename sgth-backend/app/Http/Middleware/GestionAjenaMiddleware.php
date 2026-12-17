<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiResponse;
use App\Models\Expediente\CargaFamiliar;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nadie registra ni cambia sus propias cargas familiares ni su propia
 * condición (discapacidades y enfermedades catastróficas): lo hace otra
 * persona de Talento Humano o de Trabajo Social (decisión del 2026-12-16).
 * Es la regla que ya tenía «Cargas por validar» para las solicitudes del
 * Portal, que sin esto se saltaba quien tenía el permiso: registraba a su
 * familia directamente, sin que nadie la revisara.
 *
 * Solo frena lo que escribe; leer lo propio sí se puede. El servidor dueño
 * sale de la ruta: `{servidorId}` o, en las condiciones de una carga, el de
 * `{cargaId}`. Un usuario sin servidor (una cuenta de sistema) no tiene nada
 * propio.
 */
class GestionAjenaMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($request->isMethodSafe() || $usuario?->servidor_id === null) {
            return $next($request);
        }

        $esDeUnaCarga = $request->route('cargaId') !== null
            || str_contains($request->route()?->uri() ?? '', 'cargas-familiares');

        if ($this->servidorDeLaRuta($request) === (int) $usuario->servidor_id) {
            return ApiResponse::error(
                $esDeUnaCarga
                    ? 'Las cargas de su propia familia las registra otra persona. Usted puede pedir el registro, la corrección o la baja desde «Mi perfil» del Portal.'
                    : 'Su propia discapacidad o enfermedad catastrófica la registra otra persona de Talento Humano o de Trabajo Social.',
                null,
                422,
            );
        }

        return $next($request);
    }

    private function servidorDeLaRuta(Request $request): ?int
    {
        $servidorId = $request->route('servidorId');
        if ($servidorId !== null) {
            return (int) $servidorId;
        }

        $cargaId = $request->route('cargaId');
        if ($cargaId === null) {
            return null;
        }

        $dueno = CargaFamiliar::withTrashed()->whereKey((int) $cargaId)->value('servidor_id');

        return $dueno === null ? null : (int) $dueno;
    }
}
