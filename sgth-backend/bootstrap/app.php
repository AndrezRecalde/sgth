<?php

use App\Http\Responses\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Antes que `auth:sanctum`: convierte la cookie HttpOnly del token
        // en la cabecera Bearer que Sanctum espera.
        $middleware->api(prepend: [
            \App\Http\Middleware\TokenDesdeCookie::class,
        ]);

        $middleware->alias([
            'role'       => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'primer-login' => \App\Http\Middleware\PrimerLoginMiddleware::class,
            'usuario-activo' => \App\Http\Middleware\UsuarioActivoMiddleware::class,
            // Nadie gestiona sus propias cargas ni su propia condición.
            'gestion-ajena' => \App\Http\Middleware\GestionAjenaMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {

        $exceptions->render(function (ValidationException $e) {
            return ApiResponse::error(
                'Los datos enviados no son válidos.',
                $e->errors(),
                422,
            );
        });

        $exceptions->render(function (AuthorizationException $e) {
            return ApiResponse::noAutorizado();
        });

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
            return ApiResponse::noAutorizado();
        });

        $exceptions->render(function (\Spatie\Permission\Exceptions\UnauthorizedException $e) {
            return ApiResponse::noAutorizado();
        });

        /*
         * Un permiso o un rol que el código exige y que no está en la base.
         *
         * El middleware `permission:` no llega aquí: por dentro usa la variante
         * indulgente de Spatie, que si el permiso no existe responde «no lo
         * tienes» y acaba en un 403 correcto. Esto es para cuando el permiso se
         * consulta con `hasPermissionTo()` —la variante estricta, que la carga
         * inicial de servidores usa a propósito—: ahí Spatie lo trata como
         * error de programación y deja salir un 500. Con el efecto perverso de
         * que solo lo ve quien pasó el filtro anterior.
         *
         * Un 403 es la respuesta honesta: nadie puede tener un permiso que no
         * existe, y para quien está delante de la pantalla el hecho es el mismo.
         *
         * Pero se registra como error, y con el nombre que faltaba. Sin eso, un
         * permiso sin sembrar dejaría a todo el mundo fuera de esa pantalla en
         * silencio y con un 403 de aspecto perfectamente normal, que es la
         * clase de avería que tarda semanas en encontrarse.
         */
        $exceptions->render(function (
            \Spatie\Permission\Exceptions\PermissionDoesNotExist
            |\Spatie\Permission\Exceptions\RoleDoesNotExist $e
        ) {
            \Illuminate\Support\Facades\Log::error(
                'Falta sembrar un permiso o un rol que el sistema exige.',
                ['detalle' => $e->getMessage()]
            );

            return ApiResponse::noAutorizado();
        });

        $exceptions->render(function (AuthenticationException $e) {
            $mensaje = $e->getMessage() === 'Unauthenticated.' 
                ? 'No autenticado. Por favor inicie sesión.' 
                : $e->getMessage();

            return ApiResponse::error(
                $mensaje,
                null,
                401,
            );
        });

        $exceptions->render(function (ModelNotFoundException $e) {
            return ApiResponse::noEncontrado();
        });

        $exceptions->render(function (NotFoundHttpException $e) {
            return ApiResponse::noEncontrado('La ruta solicitada no existe.');
        });

        $exceptions->render(function (\App\Exceptions\ReglaNegocioException $e) {
            return ApiResponse::error($e->getMessage(), null, 422);
        });

        $exceptions->render(function (\App\Exceptions\CuentaDesactivadaException $e) {
            return ApiResponse::error($e->getMessage(), null, 403);
        });

        /*
         * Un reporte que todavía no se puede armar porque falta el dato.
         *
         * 501 y no 422: no hay nada que quien lo pide pueda corregir en su
         * petición. El mensaje dice qué falta, que es lo único útil aquí.
         */
        $exceptions->render(function (\App\Exceptions\ReporteNoDisponibleException $e) {
            return ApiResponse::error($e->getMessage(), null, 501);
        });

        // Olympo, el sistema financiero, es otro servidor: que no responda no
        // es un fallo del SGTH. De él solo se leen los roles de pago y los
        // bienes, así que no hay nada que deshacer. «Mis bienes» atrapa la
        // excepción para seguir mostrando los equipos de TIC.
        $exceptions->render(function (\App\Exceptions\OlympoNoDisponibleException $e) {
            \Illuminate\Support\Facades\Log::error('Olympo no respondió: ' . $e->getPrevious()?->getMessage());

            return ApiResponse::error($e->getMessage(), null, 503);
        });

        // Red de seguridad para violaciones de restricción única no
        // atrapadas por una validación previa (ej. dos flujos distintos
        // intentando crear el mismo registro único a la vez). No sustituye
        // la validación preventiva en el punto de origen — solo evita que
        // el usuario vea un 500 genérico con SQL crudo si algo se escapa.
        $exceptions->render(function (QueryException $e) {
            // Sirha7, el biométrico, es otro servidor: que no responda no es un
            // fallo del SGTH. Lo que pasa por él —aprobar, revertir o anular un
            // permiso ya registrado allí— va en una transacción que se deshace,
            // así que también se dice que no cambió nada. Los RAISERROR de sus
            // procedimientos no llegan aquí: ya salen como regla de negocio.
            if ($e->getConnectionName() === 'sqlsrv') {
                \Illuminate\Support\Facades\Log::error('Sirha7 no respondió: ' . $e->getMessage());

                return ApiResponse::error(
                    'No se pudo completar la operación en el sistema biométrico (Sirha7). No se cambió nada; inténtelo de nuevo.',
                    null, 503
                );
            }
            $sqlState = $e->errorInfo[0] ?? null;

            if ($sqlState === '23505') { // unique_violation (Postgres)
                return ApiResponse::error(
                    'El registro ya existe — verifique que no esté duplicando datos que deben ser únicos (ej. cédula).',
                    null, 409
                );
            }

            // check_violation: una regla que la base exige y que ninguna
            // validación atrapó antes. Pasó con la jefatura de dos plazas
            // (`puesto_jefe_una_sola_plaza_check`), que salía como un 500
            // genérico. El arreglo va en la validación; esto es la red.
            if ($sqlState === '23514') {
                \Illuminate\Support\Facades\Log::warning('Restricción CHECK sin validación previa: ' . $e->getMessage());

                return ApiResponse::error(
                    'Los datos no cumplen una regla del registro y no se guardaron. Revise los campos e inténtelo de nuevo.',
                    null, 422
                );
            }

            return null; // ni unicidad ni CHECK: sigue al handler genérico
        });

        // El `throttle` de las rutas responde «Too Many Attempts.», en inglés
        // y sin decir cuánto esperar. Los límites propios —el del login—
        // ya traen su mensaje y se respetan.
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e) {
            if ($e->getMessage() !== 'Too Many Attempts.') {
                return null;
            }

            $segundos = $e->getHeaders()['Retry-After'] ?? null;

            return ApiResponse::error(
                $segundos
                    ? "Demasiados intentos. Intente nuevamente en {$segundos} segundos."
                    : 'Demasiados intentos. Intente nuevamente en un momento.',
                null,
                429,
            )->withHeaders($e->getHeaders());
        });

        // Cualquier excepción HTTP no cubierta arriba (405, 400, 409, 429...)
        // debe responder con su código real, no caer al catch-all de 500.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            $exponerTrace = app()->environment('local') && config('app.debug');

            return ApiResponse::error(
                $e->getMessage() ?: 'Error en la solicitud.',
                $exponerTrace ? ['trace' => $e->getTraceAsString()] : null,
                $e->getStatusCode(),
            );
        });

        $exceptions->render(function (\Throwable $e) {
            $exponerTrace = app()->environment('local') && config('app.debug');

            if ($exponerTrace) {
                return ApiResponse::error(
                    $e->getMessage(),
                    ['trace' => $e->getTraceAsString()],
                    500,
                );
            }
            return ApiResponse::errorServidor();
        });
    })
    ->create();
