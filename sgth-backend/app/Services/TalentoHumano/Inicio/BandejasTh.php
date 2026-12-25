<?php

namespace App\Services\TalentoHumano\Inicio;

use App\Enums\EstadoAccionPersonal;
use App\Enums\EstadoEntregaDocumento;
use App\Enums\EstadoFormacion;
use App\Enums\EstadoPermiso;
use App\Enums\EstadoSolicitudAccion;
use App\Enums\EstadoSolicitudCarga;
use App\Enums\EstadoVacacion;
use App\Enums\Permiso;
use App\Enums\SubtipoMovimientoPersonal;
use App\Enums\TipoMovimientoPersonal;
use App\Models\Asistencia\Licencia;
use App\Models\Asistencia\PermisoServidor;
use App\Models\Asistencia\Vacacion;
use App\Models\Dispensario\CertificadoMedico;
use App\Models\Expediente\CampanaDocumentos;
use App\Models\Expediente\EntregaDocumento;
use App\Models\Expediente\HistorialAcademicoServidor;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\SolicitudAccionPersonal;
use App\Models\Expediente\SolicitudCargaFamiliar;
use App\Models\Nomina\EntregaNovedadesNomina;
use App\Models\User;
use App\Policies\Asistencia\LicenciaPolicy;
use App\Services\Asistencia\Feriados\GestionCalendarioService;
use App\Services\Expediente\Declaraciones\ArchivoContraloria;
use App\Services\Expediente\Declaraciones\DeclaracionesPorPresentar;
use Illuminate\Database\Eloquent\Builder;

/**
 * «Por atender» del Inicio de Talento Humano: lo que espera en cada bandeja
 * (docs/diseno-inicio-talento-humano.md, 4.3). Cada fila sale solo con el
 * permiso del listado al que lleva, y cuenta con la misma regla que él. Sin
 * caché: quien acaba de confirmar un permiso tiene que ver bajar la cifra.
 *
 * @phpstan-type Fila array{grupo: string, clave: string, total: int, vencen_hoy?: int, mas_antiguo?: ?string, campana?: ?string, cesaciones_automaticas?: int, periodo?: string, anio?: int, desde?: ?string, en_archivo?: int, sin_presentar?: int, limite?: string}
 */
final class BandejasTh
{
    /** Las declaraciones se informan en los diez primeros días de cada mes (Acuerdo 031-CG-2025, art. 11). */
    private const DIA_LIMITE_DE_LA_CONTRALORIA = 10;

    public function __construct(
        private readonly GestionCalendarioService $feriados,
        private readonly ArchivoContraloria $contraloria,
        private readonly DeclaracionesPorPresentar $porPresentar,
    ) {}

    /**
     * Las filas que el usuario puede abrir, agrupadas por `grupo`, o null si
     * no le toca ninguna.
     *
     * @return list<array{grupo: string, clave: string, total: int, vencen_hoy?: int, mas_antiguo?: ?string, campana?: ?string, cesaciones_automaticas?: int, periodo?: string, anio?: int, desde?: ?string, en_archivo?: int, sin_presentar?: int, limite?: string}>|null
     */
    public function para(User $user): ?array
    {
        $filas = array_values(array_filter([
            // Asistencia
            $user->can(Permiso::CONFIRMAR_RECEPCION->value) ? $this->permisosPorConfirmar() : null,
            $user->canAny([Permiso::APROBAR_PERMISO_SIRHA7->value, Permiso::VALIDAR_TRABAJO_SOCIAL->value])
                ? $this->certificadosPorAprobar() : null,
            // Registrar una vacación autorizada es de `aprobar-vacaciones`,
            // no de `gestionar-vacaciones` (VacacionPolicy::registrar).
            $user->can(Permiso::APROBAR_VACACIONES->value) ? $this->vacacionesPorRegistrar() : null,
            $user->canAny([
                Permiso::GESTIONAR_LICENCIAS->value,
                Permiso::APROBAR_PERMISO_SIRHA7->value,
                Permiso::VALIDAR_TRABAJO_SOCIAL->value,
            ]) ? $this->licenciasPorAprobar($user) : null,
            $user->can(Permiso::GESTIONAR_FERIADOS->value) ? $this->calendarioPorConfirmar() : null,

            // Expediente
            $user->can(Permiso::GESTIONAR_EXPEDIENTE->value) ? $this->titulosPorValidar() : null,
            $user->can(Permiso::GESTIONAR_CARGAS_FAMILIARES->value) ? $this->cargasPorValidar() : null,
            $user->can(Permiso::CARGAR_DOCUMENTOS->value) ? $this->documentosPorValidar() : null,
            $user->can(Permiso::GESTIONAR_EXPEDIENTE->value) ? $this->declaracionesPorInformar() : null,

            // Acciones de personal, por paso
            $user->can(Permiso::PREPARAR_ACCION_PERSONAL->value) ? $this->solicitudesDeAccion() : null,
            $user->can(Permiso::SUSCRIBIR_ACCION_PERSONAL->value) ? $this->accionesPorSuscribir($user) : null,
            $user->can(Permiso::REGISTRAR_ACCION_PERSONAL->value)
                ? $this->accionesEn('acciones_por_registrar', EstadoAccionPersonal::SUSCRITA, $user) : null,
            $user->can(Permiso::NOTIFICAR_ACCION_PERSONAL->value)
                ? $this->accionesEn('acciones_por_notificar', EstadoAccionPersonal::REGISTRADA, $user) : null,

            // Novedades del mes
            $user->can(Permiso::ENTREGAR_NOVEDADES_NOMINA->value) ? $this->novedadesPorEntregar() : null,
        ]));

        return $filas === [] ? null : $filas;
    }

    /**
     * Pendientes de confirmar en Recepción. `vencen_hoy`: los que pasan a
     * falta injustificada en la próxima revisión de `VencerPermisosJob`, que
     * marca los que tienen `vence_en` anterior a ese momento.
     *
     * @return array{grupo: string, clave: string, total: int, vencen_hoy: int}
     */
    private function permisosPorConfirmar(): array
    {
        $pendientes = PermisoServidor::where('estado', EstadoPermiso::PENDIENTE->value);

        return [
            'grupo'      => 'asistencia',
            'clave'      => 'permisos_por_confirmar',
            'total'      => (clone $pendientes)->count(),
            'vencen_hoy' => (clone $pendientes)->where('vence_en', '<', today()->addDay())->count(),
        ];
    }

    /** @return array{grupo: string, clave: string, total: int, mas_antiguo: ?string} */
    private function certificadosPorAprobar(): array
    {
        // La regla de CertificadoMedico::estaPendienteDeAprobacion().
        $pendientes = CertificadoMedico::whereNotNull('servidor_id')
            ->whereNull('anulado_en')
            ->whereNull('aprobado_en');

        $antiguo = (clone $pendientes)->min('created_at');

        return [
            'grupo'       => 'asistencia',
            'clave'       => 'certificados_por_aprobar',
            'total'       => (clone $pendientes)->count(),
            'mas_antiguo' => $antiguo ? substr((string) $antiguo, 0, 10) : null,
        ];
    }

    /** @return array{grupo: string, clave: string, total: int} */
    private function vacacionesPorRegistrar(): array
    {
        return [
            'grupo' => 'asistencia',
            'clave' => 'vacaciones_por_registrar',
            'total' => Vacacion::where('estado', EstadoVacacion::AUTORIZADA->value)->count(),
        ];
    }

    /**
     * Sin aprobar ni anular, con las causas que ve quien mira: Trabajo Social
     * solo las de salud y calamidad (LicenciaPolicy::causasVisibles).
     *
     * @return array{grupo: string, clave: string, total: int}
     */
    private function licenciasPorAprobar(User $user): array
    {
        $causas = LicenciaPolicy::causasVisibles($user);

        return [
            'grupo' => 'asistencia',
            'clave' => 'licencias_por_aprobar',
            'total' => Licencia::whereNull('anulado_en')
                ->whereNull('aprobado_en')
                ->when($causas !== null, fn (Builder $q) => $q->whereIn('causa', $causas))
                ->count(),
        ];
    }

    /**
     * El calendario de feriados (docs/diseno-feriados.md, D7): en diciembre, el
     * del año siguiente, también «Al día» si ya se confirmó; el resto del año,
     * el que corre, y solo si sigue sin confirmar.
     *
     * @return array{grupo: string, clave: string, total: int, anio: int}|null
     */
    private function calendarioPorConfirmar(): ?array
    {
        $anio = GestionCalendarioService::anioInicial();
        $falta = $this->feriados->porConfirmar($anio);

        if (! $falta && now()->month !== 12) {
            return null;
        }

        return [
            'grupo' => 'asistencia',
            'clave' => 'calendario_por_confirmar',
            'total' => $falta ? 1 : 0,
            'anio'  => $anio,
        ];
    }

    /** @return array{grupo: string, clave: string, total: int} */
    private function titulosPorValidar(): array
    {
        return [
            'grupo' => 'expediente',
            'clave' => 'titulos_por_validar',
            'total' => HistorialAcademicoServidor::where('estado', EstadoFormacion::POR_VALIDAR->value)->count(),
        ];
    }

    /** @return array{grupo: string, clave: string, total: int} */
    private function cargasPorValidar(): array
    {
        return [
            'grupo' => 'expediente',
            'clave' => 'cargas_por_validar',
            'total' => SolicitudCargaFamiliar::where('estado', EstadoSolicitudCarga::PENDIENTE->value)->count(),
        ];
    }

    /** @return array{grupo: string, clave: string, total: int, campana: ?string} */
    private function documentosPorValidar(): array
    {
        return [
            'grupo'   => 'expediente',
            'clave'   => 'documentos_por_validar',
            'total'   => EntregaDocumento::where('estado', EstadoEntregaDocumento::POR_VALIDAR->value)->count(),
            'campana' => CampanaDocumentos::abiertas()->orderBy('cierra_el')->orderBy('id')->value('nombre'),
        ];
    }

    /**
     * Las declaraciones juramentadas del mes anterior que faltan por informar a
     * la Contraloría (docs/diseno-declaraciones-juramentadas.md, 4.6): del 1 al
     * 10, siempre; después, solo si queda alguna. También las de antes que
     * nadie informó.
     *
     * Generar el archivo no es informarlo: si ya van todas en uno, cuenta esas
     * hasta que se marque como subido. `sin_presentar`: a quiénes les tocaba ese
     * mes y no tienen ninguna registrada. Sin esa cifra, un mes que nadie ha
     * registrado diría «Al día».
     *
     * @return array{grupo: string, clave: string, total: int, periodo: string, desde: ?string, en_archivo: int, sin_presentar: int, limite: string}|null
     */
    private function declaracionesPorInformar(): ?array
    {
        $mes = today()->startOfMonth()->subMonth();
        $sinInformar = $this->contraloria->sinInformar($mes->copy()->endOfMonth()->toDateString());
        $total = $sinInformar['por_informar'] ?: $sinInformar['en_archivo'];

        if ($total === 0 && today()->day > self::DIA_LIMITE_DE_LA_CONTRALORIA) {
            return null;
        }

        return [
            'grupo'         => 'expediente',
            'clave'         => 'declaraciones_por_informar',
            'total'         => $total,
            'periodo'       => $mes->format('Y-m'),
            // Vacío si ninguna falta por poner en un archivo.
            'desde'         => $sinInformar['desde'],
            'en_archivo'    => $sinInformar['en_archivo'],
            'sin_presentar' => $this->porPresentar->delMes($mes->format('Y-m'))->count(),
            'limite'        => today()->setDay(self::DIA_LIMITE_DE_LA_CONTRALORIA)->toDateString(),
        ];
    }

    /** @return array{grupo: string, clave: string, total: int} */
    private function solicitudesDeAccion(): array
    {
        return [
            'grupo' => 'acciones',
            'clave' => 'solicitudes_de_accion',
            'total' => SolicitudAccionPersonal::where('estado', EstadoSolicitudAccion::PENDIENTE->value)->count(),
        ];
    }

    /**
     * Los borradores, y entre ellos las cesaciones que `ContratoVencidoService`
     * prepara cada madrugada por contrato vencido. No dejan una marca propia:
     * se reconocen por su tipo y subtipo, como una cesación manual con la
     * misma causal.
     *
     * @return array{grupo: string, clave: string, total: int, cesaciones_automaticas: int}
     */
    private function accionesPorSuscribir(User $user): array
    {
        $borradores = $this->bandeja($user)->where('estado', EstadoAccionPersonal::BORRADOR->value);

        return [
            'grupo'                  => 'acciones',
            'clave'                  => 'acciones_por_suscribir',
            'total'                  => (clone $borradores)->count(),
            'cesaciones_automaticas' => (clone $borradores)
                ->where('tipo_movimiento', TipoMovimientoPersonal::CESACION_FUNCIONES->value)
                ->whereIn('subtipo_movimiento', [
                    SubtipoMovimientoPersonal::FIN_DEL_PLAZO->value,
                    SubtipoMovimientoPersonal::CONTRATO_FINALIZADO->value,
                ])
                ->count(),
        ];
    }

    /** @return array{grupo: string, clave: string, total: int} */
    private function accionesEn(string $clave, EstadoAccionPersonal $estado, User $user): array
    {
        return [
            'grupo' => 'acciones',
            'clave' => $clave,
            'total' => $this->bandeja($user)->where('estado', $estado->value)->count(),
        ];
    }

    /**
     * La bandeja de acciones como la arma MovimientoPersonalController::bandeja:
     * quien la revisa no ve lo que se le está preparando a él.
     *
     * @return Builder<MovimientoPersonal>
     */
    private function bandeja(User $user): Builder
    {
        return MovimientoPersonal::query()
            ->when($user->servidor_id, fn (Builder $q, $propio) => $q->where(
                fn (Builder $w) => $w->where('servidor_id', '!=', $propio)->orWhere(
                    fn (Builder $suyas) => $suyas->visibleParaElTitular()
                )
            ));
    }

    /**
     * Las novedades del mes anterior, si todavía no se entregaron a
     * Financiero. Solo mira si la entrega existe: recalcular las novedades
     * (`NovedadesNominaService::delMes`) es caro y aquí no hace falta.
     *
     * @return array{grupo: string, clave: string, total: int, periodo: string}
     */
    private function novedadesPorEntregar(): array
    {
        $periodo = now()->subMonthNoOverflow()->format('Y-m');

        return [
            'grupo'   => 'novedades',
            'clave'   => 'novedades_por_entregar',
            'total'   => EntregaNovedadesNomina::where('periodo', $periodo)->exists() ? 0 : 1,
            'periodo' => $periodo,
        ];
    }
}
