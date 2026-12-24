<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Database\Eloquent\Relations\Relation;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use App\Models\User;
use App\Support\ProxiesDeConfianza;
use App\Contracts\Auth\AuthServiceInterface;
use App\Services\Auth\AuthService;
use App\Contracts\Admin\UsuarioServiceInterface;
use App\Services\Admin\UsuarioService;
use App\Contracts\Estructura\EstructuraServiceInterface;
use App\Services\Estructura\EstructuraService;
use App\Contracts\Expediente\SubrogacionServiceInterface;
use App\Services\Expediente\SubrogacionService;
use App\Contracts\Expediente\ExpedienteServiceInterface;
use App\Services\Expediente\ExpedienteService;
use App\Contracts\Sso\SsoServiceInterface;
use App\Services\Sso\SsoService;
use App\Contracts\Dispensario\HistoriaClinicaServiceInterface;
use App\Services\Dispensario\HistoriaClinicaService;
use App\Contracts\Dispensario\RecetaServiceInterface;
use App\Services\Dispensario\RecetaService;
use App\Contracts\Dispensario\OrdenExamenServiceInterface;
use App\Services\Dispensario\OrdenExamenService;
use App\Contracts\Dispensario\EstadisticasDispensarioServiceInterface;
use App\Services\Dispensario\EstadisticasDispensarioService;
use App\Contracts\Dispensario\AgendaServiceInterface;
use App\Services\Dispensario\AgendaService;
use App\Contracts\Dispensario\PacienteServiceInterface;
use App\Services\Dispensario\PacienteService;
use App\Contracts\Dispensario\DisponibilidadServiceInterface;
use App\Services\Dispensario\DisponibilidadService;
use App\Contracts\Dispensario\AdquisicionServiceInterface;
use App\Services\Dispensario\AdquisicionService;
use App\Contracts\Dispensario\AtencionEnfermeriaServiceInterface;
use App\Services\Dispensario\AtencionEnfermeriaService;
use App\Contracts\Dispensario\InventarioMedicinasServiceInterface;
use App\Services\Dispensario\InventarioMedicinasService;
use App\Contracts\InventarioTi\InventarioTiServiceInterface;
use App\Services\InventarioTi\InventarioTiService;
use App\Contracts\Helpdesk\HelpdeskServiceInterface;
use App\Services\Helpdesk\HelpdeskService;
use App\Contracts\Capacitacion\CapacitacionServiceInterface;
use App\Services\Capacitacion\CapacitacionService;
use App\Contracts\Bienestar\BienestarServiceInterface;
use App\Services\Bienestar\BienestarService;
use App\Contracts\Reporteria\ReporteriaServiceInterface;
use App\Services\Reporteria\ReporteriaService;
use App\Contracts\Asistencia\PermisoServiceInterface;
use App\Services\Asistencia\PermisoService;
use App\Services\Asistencia\Feriados\CalendarioInstitucional;
use App\Contracts\Asistencia\VacacionServiceInterface;
use App\Services\Asistencia\VacacionService;
use App\Contracts\Autoservicio\AutoservicioServiceInterface;
use App\Services\Autoservicio\AutoservicioService;
use App\Contracts\Disciplinario\DisciplinarioServiceInterface;
use App\Services\Disciplinario\DisciplinarioService;
use App\Contracts\Evaluacion\EvaluacionServiceInterface;
use App\Services\Evaluacion\EvaluacionService;
use App\Contracts\Seleccion\SeleccionServiceInterface;
use App\Services\Seleccion\SeleccionService;
use App\Contracts\Sgd\SgdServiceInterface;
use App\Services\Sgd\SgdService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Uno por petición, y por trabajo de la cola: guarda en memoria el calendario.
        $this->app->scoped(CalendarioInstitucional::class);

        $this->app->bind(
            AuthServiceInterface::class,
            AuthService::class
        );
        $this->app->bind(
            UsuarioServiceInterface::class,
            UsuarioService::class
        );
        $this->app->bind(
            EstructuraServiceInterface::class,
            EstructuraService::class
        );
        $this->app->bind(
            SubrogacionServiceInterface::class,
            SubrogacionService::class
        );
        $this->app->bind(
            ExpedienteServiceInterface::class,
            ExpedienteService::class
        );
        $this->app->bind(
            \App\Contracts\Reporte\ReporteSiithSutServiceInterface::class,
            \App\Services\Reporte\ReporteSiithSutService::class
        );
        $this->app->bind(
            SsoServiceInterface::class,
            SsoService::class
        );
        $this->app->bind(
            HistoriaClinicaServiceInterface::class,
            HistoriaClinicaService::class
        );
        $this->app->bind(
            RecetaServiceInterface::class,
            RecetaService::class
        );
        $this->app->bind(
            OrdenExamenServiceInterface::class,
            OrdenExamenService::class
        );
        $this->app->bind(
            EstadisticasDispensarioServiceInterface::class,
            EstadisticasDispensarioService::class
        );
        $this->app->bind(
            AgendaServiceInterface::class,
            AgendaService::class
        );
        $this->app->bind(
            PacienteServiceInterface::class,
            PacienteService::class
        );
        $this->app->bind(
            DisponibilidadServiceInterface::class,
            DisponibilidadService::class
        );
        $this->app->bind(
            AdquisicionServiceInterface::class,
            AdquisicionService::class
        );
        $this->app->bind(
            AtencionEnfermeriaServiceInterface::class,
            AtencionEnfermeriaService::class
        );
        $this->app->bind(
            \App\Contracts\Dispensario\CatalogoReportesDispensarioInterface::class,
            \App\Services\Dispensario\Reportes\CatalogoReportesDispensario::class
        );
        $this->app->bind(
            InventarioMedicinasServiceInterface::class,
            InventarioMedicinasService::class
        );
        $this->app->bind(
            InventarioTiServiceInterface::class,
            InventarioTiService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\BienInformaticoServiceInterface::class,
            \App\Services\InventarioTi\BienInformaticoService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\CatalogoInventarioServiceInterface::class,
            \App\Services\InventarioTi\CatalogoInventarioService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\CustodiaServiceInterface::class,
            \App\Services\InventarioTi\CustodiaService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\MantenimientoServiceInterface::class,
            \App\Services\InventarioTi\MantenimientoService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\BajaServiceInterface::class,
            \App\Services\InventarioTi\BajaService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\ReglasPrestamoServiceInterface::class,
            \App\Services\InventarioTi\ReglasPrestamoService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\PrestamoServiceInterface::class,
            \App\Services\InventarioTi\PrestamoService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\PrestamoEstadoServiceInterface::class,
            \App\Services\InventarioTi\PrestamoEstadoService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\DisponibilidadPrestamoServiceInterface::class,
            \App\Services\InventarioTi\DisponibilidadPrestamoService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\ConsumibleServiceInterface::class,
            \App\Services\InventarioTi\ConsumibleService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\MovimientoConsumibleServiceInterface::class,
            \App\Services\InventarioTi\MovimientoConsumibleService::class
        );
        $this->app->bind(
            \App\Contracts\InventarioTi\SolicitudBodegaServiceInterface::class,
            \App\Services\InventarioTi\SolicitudBodegaService::class
        );
        // Comunicación Social (docs/diseno-comunicacion-social.md, 1.1).
        $this->app->bind(
            \App\Contracts\Comunicacion\FotografiaServiceInterface::class,
            \App\Services\Comunicacion\FotografiaService::class
        );
        $this->app->bind(
            \App\Contracts\Comunicacion\CargaFotografiasServiceInterface::class,
            \App\Services\Comunicacion\CargaFotografiasService::class
        );
        $this->app->bind(
            \App\Contracts\Comunicacion\IdentidadInstitucionalServiceInterface::class,
            \App\Services\Comunicacion\IdentidadInstitucionalService::class
        );
        $this->app->bind(
            \App\Contracts\Comunicacion\CredencialServiceInterface::class,
            \App\Services\Comunicacion\CredencialService::class
        );
        // Noticias y comunicados de Talento Humano (docs/diseno-noticias-comunicados.md, 7.1).
        $this->app->bind(
            \App\Contracts\Comunicados\ComunicadoServiceInterface::class,
            \App\Services\Comunicados\ComunicadoService::class
        );
        $this->app->bind(
            \App\Contracts\Comunicados\DestinatariosComunicadoServiceInterface::class,
            \App\Services\Comunicados\DestinatariosComunicadoService::class
        );
        $this->app->bind(
            \App\Contracts\Comunicados\ArchivosComunicadoServiceInterface::class,
            \App\Services\Comunicados\ArchivosComunicadoService::class
        );
        $this->app->bind(
            \App\Contracts\Comunicados\MisComunicadosServiceInterface::class,
            \App\Services\Comunicados\MisComunicadosService::class
        );
        $this->app->bind(
            \App\Contracts\Comunicados\SeguimientoComunicadoServiceInterface::class,
            \App\Services\Comunicados\SeguimientoComunicadoService::class
        );
        $this->app->bind(
            HelpdeskServiceInterface::class,
            HelpdeskService::class
        );
        $this->app->bind(
            \App\Contracts\Helpdesk\TicketServiceInterface::class,
            \App\Services\Helpdesk\TicketService::class
        );
        $this->app->bind(
            \App\Contracts\Helpdesk\TicketEstadoServiceInterface::class,
            \App\Services\Helpdesk\TicketEstadoService::class
        );
        $this->app->bind(
            \App\Contracts\Helpdesk\EscalamientoProveedorServiceInterface::class,
            \App\Services\Helpdesk\Proveedor\EscalamientoProveedorService::class
        );
        $this->app->bind(
            CapacitacionServiceInterface::class,
            CapacitacionService::class
        );
        $this->app->bind(
            BienestarServiceInterface::class,
            BienestarService::class
        );
        $this->app->bind(
            ReporteriaServiceInterface::class,
            ReporteriaService::class
        );
        $this->app->bind(
            PermisoServiceInterface::class,
            PermisoService::class
        );
        $this->app->bind(
            VacacionServiceInterface::class,
            VacacionService::class
        );
        $this->app->bind(
            \App\Contracts\Viatico\ViaticoServiceInterface::class,
            \App\Services\Viatico\ViaticoService::class
        );
        $this->app->bind(
            AutoservicioServiceInterface::class,
            AutoservicioService::class
        );
        $this->app->bind(
            DisciplinarioServiceInterface::class,
            DisciplinarioService::class
        );
        $this->app->bind(
            EvaluacionServiceInterface::class,
            EvaluacionService::class
        );
        $this->app->bind(
            SeleccionServiceInterface::class,
            SeleccionService::class
        );
        $this->app->bind(
            SgdServiceInterface::class,
            SgdService::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Servidor ya se observa declarativamente vía #[ObservedBy] en el
        // modelo — este registro duplicaba el observer (cada evento
        // disparaba ServidorObserver dos veces).

        // Morph map de documentos_sso (Fase 9): guarda un alias corto en 'documentable_type'
        // en vez del FQCN completo, para no acoplar la BD a la estructura interna de namespaces.
        // No se usa enforceMorphMap(): Spatie Permission morphea User/Role internamente
        // (model_has_roles) sin registrar esos modelos, y enforce() los rompería.
        Relation::morphMap([
            'cumplimiento_normativa' => \App\Models\Sso\CumplimientoNormativa::class,
            'inspeccion_sso' => \App\Models\Sso\InspeccionSso::class,
            'capacitacion_sso' => \App\Models\Sso\CapacitacionSso::class,
            'programa_drogas_seguimiento' => \App\Models\Sso\ProgramaDrogaSeguimiento::class,
        ]);

        $this->desviarCorreoFueraDeProduccion();
        $this->confiarEnLosProxies();
        $this->fechasRelativasEnEspanol();

        Gate::define('viewPulse', function (?User $user) {
            if (app()->environment('local')) {
                return true;
            }
            return $user?->hasRole('admin-ti');
        });

        Gate::define('viewApiDocs', function (?User $user) {
            if (app()->environment('local')) {
                return true;
            }
            return $user?->hasRole('admin-ti');
        });

        // Aquí había un Gate::before que le daba a admin-ti todo permiso y toda
        // policy, salvo sobre un Servidor. Se quitó el 2026-10-26: admin-ti es
        // el administrador técnico —Usuarios, TIC, Comunicación, comunicados,
        // configuración y la vinculación inicial— y tiene esos permisos de
        // forma explícita en su rol (docs/plan-roles-y-accesos.md, PR 3).
        //
        // Con el atajo, por el API marcaba asistencia sin `marcar-en-linea`,
        // leía los motivos de enfermedad de los permisos, aprobaba licencias y
        // abría cualquier viático, mientras el menú, que mira los permisos
        // reales, no le enseñaba nada de eso. Si una persona de TI tiene que
        // trabajar en Talento Humano, se le asigna además el rol de TH.

        // El autodescubrimiento busca App\Policies\UserPolicy, así que sin este
        // registro la policy del módulo de usuarios nunca se ejecutaba: todo
        // authorize() sobre User caía en "sin policy".
        Gate::policy(User::class, \App\Policies\Admin\UsuarioPolicy::class);

        Scramble::configure()
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->secure(
                    SecurityScheme::http('bearer')
                );
            });
    }

    /**
     * «…igual o anterior a hoy», no «…a today».
     *
     * Las reglas de fecha relativa —`before_or_equal:today` y sus parientes,
     * unas 80 en el proyecto— ponen en el mensaje la palabra de la regla tal
     * cual: Laravel solo la traduce si se declara campo por campo en
     * `validation.values`. Salió en la providencia del reintegro (hallazgo T10
     * de la tercera prueba de Acciones de Personal).
     *
     * Un replacer sustituye al de Laravel, así que lo que no es una fecha
     * relativa se resuelve como lo hace él: el nombre de otro campo
     * (`after_or_equal:fecha_inicio`) o la fecha escrita.
     */
    private function fechasRelativasEnEspanol(): void
    {
        $relativas = [
            'today' => 'hoy',
            'tomorrow' => 'mañana',
            'yesterday' => 'ayer',
            'now' => 'ahora',
        ];

        $reemplazo = function (string $mensaje, string $atributo, string $regla, array $parametros, $validador) use ($relativas): string {
            $fecha = (string) ($parametros[0] ?? '');

            $legible = $relativas[strtolower($fecha)]
                ?? (strtotime($fecha)
                    ? $validador->getDisplayableValue($atributo, $fecha)
                    : $validador->getDisplayableAttribute($fecha));

            return str_replace(':date', $legible, $mensaje);
        };

        foreach (['before', 'before_or_equal', 'after', 'after_or_equal', 'date_equals'] as $regla) {
            Validator::replacer($regla, $reemplazo);
        }
    }

    /**
     * Los proxies delante de Laravel, de `app.trusted_proxies`.
     *
     * Va aquí y no en `bootstrap/app.php` porque allí se leería el entorno a
     * pelo, y con `config:cache` en producción `env()` devuelve null fuera de
     * los archivos de configuración: la variable quedaría ignorada en silencio
     * justo donde hace falta. El middleware lee esto al atender cada petición.
     * Las reglas —comas, comodines— viven en ProxiesDeConfianza.
     */
    private function confiarEnLosProxies(): void
    {
        ProxiesDeConfianza::aplicar(config('app.trusted_proxies'));
    }

    /**
     * Fuera de producción, todo el correo va a un solo buzón.
     *
     * La base de desarrollo lleva direcciones reales de servidores, y el
     * sistema manda documentos con cédula —roles de pago, certificados—. Sin
     * esto, un fallo resolviendo el destinatario escribe de verdad a una
     * persona desde el portátil de quien esté programando, y no hay forma de
     * retirarlo.
     *
     * No estorba a las pruebas manuales: el correo llega igual, con su adjunto
     * y su formato, y el destinatario que el código pretendía sigue anotado en
     * el registro. Quién debía recibirlo se comprueba con `Mail::fake()`, que
     * es donde esa comprobación corresponde.
     *
     * Se activa poniendo MAIL_BUZON_DE_PRUEBAS en el .env. Sin esa variable no
     * hace nada, para no romper a quien ya tenga su propio arreglo.
     */
    private function desviarCorreoFueraDeProduccion(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $buzon = config('mail.buzon_de_pruebas');

        if ($buzon) {
            Mail::alwaysTo($buzon);
        }
    }
}
