<?php

namespace App\Services\Expediente;

use App\Enums\AptitudMedica;
use App\Enums\EstadoAccionPersonal;
use App\Enums\EstadoContrato;
use App\Enums\InstrumentoActo;
use App\Enums\MedioNotificacion;
use App\Enums\PartidaPorModalidad;
use App\Enums\ResultadoNotificacion;
use App\Enums\RolFirmaAccionPersonal;
use App\Enums\SubtipoMovimientoPersonal;
use App\Enums\SupuestoProvisional;
use App\Enums\TipoEventoVinculo;
use App\Enums\TipoAusenciaTitular;
use App\Enums\TipoMovimientoPersonal;
use App\Enums\TipoNombramiento;
use App\Exceptions\ReglaNegocioException;
use App\Models\Dispensario\SolicitudCertificacionMedica;
use App\Models\Estructura\Puesto;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\EventoVinculo;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\User;
use App\Services\Comunicados\AvisoDeSubrogacionService;
use App\Services\Disciplinario\SancionSinEfectoService;
use Illuminate\Support\Facades\DB;

class MovimientoPersonalStateService
{
    public function __construct(
        private readonly ContratoServidorService $contratoServidorService,
        private readonly FirmanteAccionPersonalService $firmanteService,
        private readonly SubrogacionService $subrogacionService,
        private readonly ReintegroService $reintegros,
        private readonly SancionSinEfectoService $sanciones,
        private readonly RestitucionService $restituciones,
        private readonly TrasladoService $traslados,
        private readonly AscensoService $ascensos,
        private readonly ContratoCivilService $contratoCivil,
        private readonly ContratoDeTrabajoService $contratoDeTrabajo,
        private readonly PeriodoDePruebaService $periodosDePrueba,
    ) {
    }


    /**
     * Grafo de transiciones permitidas. No es "cualquier estado hacia
     * adelante": REGISTRADA solo se alcanza desde SUSCRITA. ANULADA es el
     * único estado terminal.
     *
     * Anular desde REGISTRADA y desde NOTIFICADA se abrió el 2026-09-29. Antes
     * solo se podía anular lo que aún no había surtido efecto, y eso dejaba a
     * Talento Humano sin ninguna salida cuando el error aparecía después: la
     * acción ya no se editaba —guarda de inmutabilidad—, ya no se anulaba, y lo
     * único que existía era `corregir()`, que emitía un SEGUNDO documento con
     * otro correlativo dejando el primero vigente. Preguntado, TH dijo que lo
     * correcto es anular y emitir uno nuevo, no enmendar.
     *
     * Anular después de registrar no es un cambio de estado a secas: hay que
     * deshacer lo que el registro hizo sobre el vínculo. De eso se ocupa
     * `revertirEfectoSobreElVinculo()`.
     */
    private const TRANSICIONES = [
        'borrador'   => ['suscrita', 'anulada'],
        'suscrita'   => ['registrada', 'anulada'],
        'registrada' => ['notificada', 'anulada'],
        'notificada' => ['anulada'],
        'anulada'    => [],
    ];

    public function transicionar(
        MovimientoPersonal $movimiento,
        EstadoAccionPersonal $destino,
        array $datos = []
    ): MovimientoPersonal {
        $origen = $movimiento->estado;

        // También en las cascadas —anular una sanción desde Disciplinario, una
        // subrogación desde su pantalla—: quien las dispara sobre sí mismo
        // sigue tramitando su propia acción.
        TramiteSobreSiMismo::impedir($movimiento->servidor_id);

        $this->assertTransicionPermitida($origen, $destino);

        // El traspaso de un puesto (fase 7.1a) y la revisión de su
        // clasificación (7.1b) se suscriben, se registran y se anulan con su
        // lote, todos a la vez: un puesto no puede quedar con unos ocupantes en
        // cada situación. Notificar, sí, a cada uno por su lado.
        if ($movimiento->seTramitaEnLote() && $destino !== EstadoAccionPersonal::NOTIFICADA
            && ! ($datos['por_el_lote'] ?? false)
        ) {
            throw new ReglaNegocioException(
                "Este acto es parte del lote #{$movimiento->lote_id}: se suscribe, se registra y se anula desde el "
                    .'lote, con los de los demás ocupantes.'
            );
        }

        if ($destino === EstadoAccionPersonal::NOTIFICADA && ! $this->seNotifica($movimiento)) {
            throw new ReglaNegocioException(
                'Un registro del contrato no se notifica: el contrato lo firmó la persona.'
            );
        }

        return DB::transaction(function () use ($movimiento, $destino, $datos) {
            // Sin rama 'default': los cuatro estados de arriba son los únicos
            // alcanzables. El quinto, BORRADOR, no figura como destino en
            // ninguna entrada de TRANSICIONES —de un borrador se sale, nunca se
            // vuelve— y assertTransicionPermitida() ya lo rechazó. La rama
            // existía y no se ejecutaba nunca; sin ella, el match es exhaustivo
            // y añadir un estado al enum falla ruidosamente aquí en vez de caer
            // en silencio sobre el dictamen.
            match ($destino) {
                EstadoAccionPersonal::SUSCRITA   => $this->aplicarSuscrita($movimiento, $datos),
                EstadoAccionPersonal::REGISTRADA => $this->aplicarRegistro($movimiento, $datos),
                EstadoAccionPersonal::NOTIFICADA => $this->aplicarNotificacion($movimiento, $datos),
                EstadoAccionPersonal::ANULADA    => $this->aplicarAnulacion($movimiento, $datos),
            };

            $movimiento->estado = $destino;
            $movimiento->save();

            return $movimiento->fresh();
        });
    }

    /**
     * A qué estados puede llevar esta acción quien pregunta: los que el grafo
     * permite desde el actual y para los que tiene el permiso, y ninguno si la
     * acción es suya. Lo lee la pantalla, para no ofrecer un botón que
     * respondería 403 o 422.
     *
     * @return list<EstadoAccionPersonal>
     */
    public function destinosPara(MovimientoPersonal $movimiento, ?User $usuario): array
    {
        if ($usuario === null || $movimiento->estado === null || $movimiento->esSobre($usuario)) {
            return [];
        }

        $destinos = array_map(
            fn (string $estado) => EstadoAccionPersonal::from($estado),
            self::TRANSICIONES[$movimiento->estado->value] ?? [],
        );

        return array_values(array_filter(
            $destinos,
            fn (EstadoAccionPersonal $destino) => (($permiso = $destino->permisoParaLlegar()) === null
                || $usuario->can($permiso->value))
                && ($destino !== EstadoAccionPersonal::NOTIFICADA || $this->seNotifica($movimiento))
                // El traspaso y la revisión se tramitan desde su lote (7.1a y 7.1b).
                && (! $movimiento->seTramitaEnLote() || $destino === EstadoAccionPersonal::NOTIFICADA),
        ));
    }

    /** Lo que la persona no firmó (fase 2.7): el contrato del ocasional sí. */
    private function seNotifica(MovimientoPersonal $movimiento): bool
    {
        return ($movimiento->instrumento ?? InstrumentoActo::ACCION_PERSONAL)->seNotifica();
    }

    private function assertTransicionPermitida(EstadoAccionPersonal $origen, EstadoAccionPersonal $destino): void
    {
        $permitidas = self::TRANSICIONES[$origen->value] ?? [];

        if (!in_array($destino->value, $permitidas, true)) {
            throw new ReglaNegocioException(
                "No se puede pasar de '{$origen->etiqueta()}' a '{$destino->etiqueta()}'."
            );
        }
    }

    /**
     * El ingreso, el traslado y el ascenso dicen a qué lugar de trabajo va la
     * persona (observación O2 de Talento Humano). El formulario lo pide al
     * preparar la acción; aquí se exige porque es el punto por donde pasan
     * todas, también las que nacen en borrador fuera del formulario: el
     * ingreso y el ascenso del ganador de un concurso los prepara el
     * Dispensario al confirmar la aptitud, y los completa Talento Humano.
     */
    private function exigirLugarDeTrabajo(MovimientoPersonal $movimiento): void
    {
        if (! $movimiento->clase?->pideLugarDeTrabajo() || filled($movimiento->lugar_trabajo)) {
            return;
        }

        throw new ReglaNegocioException(
            "No se puede suscribir «{$movimiento->clase->etiqueta()}» sin el lugar de trabajo: indique en la "
                .'situación propuesta a qué sede va la persona.'
        );
    }

    private function aplicarDictamenSiViene(MovimientoPersonal $movimiento, array $datos): void
    {
        if (!empty($datos['dictamen_presupuestario_ref'])) {
            $movimiento->dictamen_presupuestario_ref = $datos['dictamen_presupuestario_ref'];
        }
    }

    /**
     * Si el tipo de movimiento tiene efecto económico (Art. 105 LOSEP):
     * exige dictamen_presupuestario_ref y disponibilidad verificada en la
     * partida del puesto involucrado antes de poder suscribirse.
     */
    private function aplicarSuscrita(MovimientoPersonal $movimiento, array $datos): void
    {
        $this->validarSupuestoDelProvisional($movimiento);
        $this->exigirLugarDeTrabajo($movimiento);

        // La causal, contra el nombramiento de hoy; y la prueba no superada y
        // el definitivo, que no conviven (hallazgo T3).
        $this->revalidarLaCausal($movimiento);
        $this->periodosDePrueba->impedirLaCesacionConDefinitivo($movimiento);
        $this->periodosDePrueba->impedirElDefinitivoConCesacion($movimiento);

        if ($movimiento->tipo_movimiento->asciende()) {
            $this->ascensos->exigirActa($movimiento);
        }

        $this->aplicarDictamenSiViene($movimiento, $datos);

        // Suscribir es el acto de firma: aquí se sella quién firmó, porque las
        // autoridades rotan y el documento debe seguir mostrando a quien firmó
        // entonces aunque hoy el cargo lo ocupe otra persona.
        //
        // El registro del contrato no lo firma nadie aquí: el contrato se firmó
        // aparte (fase 2.7). Suscribirlo es darlo por revisado, y es también
        // cuando se pide la ficha médica.
        $instrumento = $movimiento->instrumento ?? InstrumentoActo::ACCION_PERSONAL;

        if ($instrumento->sellaFirmantes()) {
            $this->firmanteService->sellarEn(
                $movimiento,
                $datos['fecha_suscripcion'] ?? null
            );

            $this->exigirFirmantesSellados(
                $movimiento,
                RolFirmaAccionPersonal::AUTORIDAD_NOMINADORA,
                RolFirmaAccionPersonal::RESPONSABLE_TALENTO_HUMANO,
            );

            // Y la base legal que imprime: la que Talento Humano dejó en el
            // borrador o, si la vació, la de su clase (fase 6.1). Desde aquí
            // no cambia, aunque cambie la tabla de la clase.
            if (blank($movimiento->base_legal)) {
                $movimiento->base_legal = $movimiento->baseLegalDeLaClase();
            }
        } elseif ($instrumento === InstrumentoActo::ACTO_AUTORIDAD) {
            // El acto de una autoridad electa lleva su documento de origen, y
            // su constancia la firma solo Talento Humano (fase 4.1b).
            $this->exigirDocumentoDeOrigen($movimiento);
            $this->firmanteService->sellarTalentoHumanoEn($movimiento, $datos['fecha_suscripcion'] ?? null);
            $this->exigirFirmantesSellados($movimiento, RolFirmaAccionPersonal::RESPONSABLE_TALENTO_HUMANO);

            // Desde la fase 4.1c su constancia imprime la base legal, así que
            // se congela por el mismo motivo que la de la acción de personal:
            // reimprimirla mañana no puede decir otra cosa.
            if (blank($movimiento->base_legal)) {
                $movimiento->base_legal = $movimiento->baseLegalDeLaClase();
            }
        } elseif ($instrumento === InstrumentoActo::CONTRATO_CIVIL) {
            // El del contrato civil lo firmaron las partes: lleva el número de
            // la adenda o del acta (fase 4.2).
            $this->contratoCivil->exigirDocumentoFirmado($movimiento);
        } elseif ($instrumento === InstrumentoActo::DOCUMENTO_CT) {
            // El del obrero: la adenda la firman el empleador y el trabajador,
            // y la hoja de registro interno, Talento Humano (fase 4.3).
            $this->contratoDeTrabajo->exigirAdenda($movimiento);
            $this->firmanteService->sellarTalentoHumanoEn($movimiento, $datos['fecha_suscripcion'] ?? null);
            $this->exigirFirmantesSellados($movimiento, RolFirmaAccionPersonal::RESPONSABLE_TALENTO_HUMANO);
        }

        // Rija lo que rija el acto: el despido del obrero va en su hoja de
        // registro interno, y la incapacidad, en la acción de personal.
        $this->exigirDocumentoQueLaDispone($movimiento);

        $this->solicitarCertificacionMedicaSiHaceFalta($movimiento);

        // La subrogación y el encargo sin diferencia de remuneración no
        // comprometen presupuesto: ni dictamen ni partida (TH, P3).
        if (! $movimiento->exigeDictamenPresupuestario()) {
            return;
        }

        if (empty($movimiento->dictamen_presupuestario_ref)) {
            throw new ReglaNegocioException(
                'Este movimiento tiene efecto económico: requiere un dictamen presupuestario antes de suscribirse.'
            );
        }

        // Se verifica la partida que se va a usar, en este orden: la que la
        // acción fijó —que es la que Talento Humano eligió—, luego la del
        // vínculo vigente, y solo al final la del puesto. Mirar únicamente la
        // del puesto certificaba una partida distinta de la que paga: un
        // contrato ocasional sobre un puesto de carrera se imputa a 510510 y no
        // a la 510105 con la que el orgánico presupuesta la plaza.
        $puesto = $movimiento->puestoDestino ?? $movimiento->puestoOrigen ?? $movimiento->servidor?->puesto;

        // La subrogación y el encargo son la excepción a esa cadena: lo que se
        // paga no es el sueldo del puesto sino la diferencia, y esa tiene
        // partida propia —510512 y 510513, confirmadas por la Dirección
        // Financiera—. Si la acción no la trae, es porque no están registradas
        // o están inactivas, y entonces el respaldo imputaba el gasto a la
        // partida del contrato del subrogante: exactamente lo que
        // SubrogacionService::partidaDeLaDiferencia() decía que este guard
        // rechazaría. Comprobado que no lo rechazaba: la acción se suscribía con
        // la partida de otro vínculo.
        $heredaPartida = $movimiento->tipo_movimiento !== TipoMovimientoPersonal::SUBROGACION;

        $partida = $movimiento->partidaPresupuestaria ?? ($heredaPartida
            ? ($movimiento->servidor?->contratoVigente?->partidaPresupuestaria
                ?? $puesto?->partidaPresupuestaria)
            : null);

        if (!$partida && ! $heredaPartida) {
            throw new ReglaNegocioException(
                'La partida de la diferencia no está disponible en el catálogo '
                    .'('.PartidaPorModalidad::SUBROGACION.' subrogaciones, '
                    .PartidaPorModalidad::ENCARGO.' encargos). Solicítela a la '
                    .'Dirección Financiera: la diferencia no puede imputarse a la '
                    .'partida del puesto ni a la del contrato del servidor.'
            );
        }

        if (!$partida) {
            throw new ReglaNegocioException(
                'Esta acción no tiene partida presupuestaria asignada: '
                    .'indíquela antes de suscribirla.'
            );
        }

        if (!$partida->disponible) {
            throw new ReglaNegocioException(
                "La partida {$partida->codigo} no tiene disponibilidad presupuestaria "
                    .'verificada. Solicítela a la Dirección Financiera antes de suscribir.'
            );
        }
    }

    /**
     * La causal que se respalda con un documento lo lleva en «Número de
     * resolución», y se pide al suscribir: el borrador se puede preparar antes.
     * El despido intempestivo, el oficio o la resolución que lo dispone
     * (observación O4); la incapacidad, el documento que la declara (P6). Hasta
     * aquí solo se pedía en la hoja del obrero, así que la incapacidad no lo
     * pedía nunca.
     */
    private function exigirDocumentoQueLaDispone(MovimientoPersonal $movimiento): void
    {
        $causal = $movimiento->subtipoEfectivo();
        $documento = $causal?->documentoQueLaDispone();

        if ($documento === null || filled($movimiento->resolucion_numero)) {
            return;
        }

        throw new ReglaNegocioException(
            "No se puede suscribir «{$causal->etiqueta()}» sin el {$documento}: indíquelo en «"
                .ucfirst($documento).' N.º».'
        );
    }

    /**
     * El provisional dice para qué se da (LOSEP 17 b), y el de prueba entra
     * por concurso, con su acta (fase 3.2). Se pide al suscribir, cuando el
     * borrador todavía se corrige: lo suscrito antes de existir el supuesto ya
     * no se edita, y se registra sin él como los provisionales de antes.
     */
    private function validarSupuestoDelProvisional(MovimientoPersonal $movimiento): void
    {
        if ($movimiento->tipo_movimiento !== TipoMovimientoPersonal::INGRESO
            || $movimiento->tipo_nombramiento_propuesto !== TipoNombramiento::PROVISIONAL
        ) {
            return;
        }

        if (! $movimiento->supuesto_provisional_propuesto) {
            throw new ReglaNegocioException(
                'No se puede suscribir el ingreso sin el supuesto del nombramiento provisional.'
            );
        }

        if ($movimiento->supuesto_provisional_propuesto === SupuestoProvisional::DE_PRUEBA
            && (blank($movimiento->acta_concurso_numero) || ! $movimiento->acta_concurso_fecha)
        ) {
            throw new ReglaNegocioException(
                'No se puede suscribir el ingreso de prueba sin el acta final del concurso (número y fecha).'
            );
        }
    }

    /**
     * Al llegar a REGISTRADA, los tipos que crean o modifican un vínculo
     * (creaVinculo() / modificaVinculo()) materializan ese vínculo recién
     * aquí — antes de esto, todo lo propuesto vivía solo en las columnas
     * del propio MovimientoPersonal (tipo_nombramiento_propuesto,
     * remuneracion_propuesta, puesto_destino_id, unidad_destino_id).
     */
    private function aplicarRegistro(MovimientoPersonal $movimiento, array $datos = []): void
    {
        // Los datos del vínculo llegan con la transición, no por edición: una
        // acción suscrita ya no se edita, pero sí se completa en el acto de
        // aprobarla, que es cuando Talento Humano tiene a la mano el número de
        // contrato, la resolución y la remuneración pactada.
        $this->aplicarDatosVinculo($movimiento, $datos);

        // El período anterior de la autoridad reelegida que ya terminó y el
        // comando todavía no cerró: se cierra antes, y antes de tomar número,
        // porque su fin lleva el suyo (fase 4.1).
        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::INICIO_PERIODO && $movimiento->rigeEn(now()->toDateString())) {
            app(AutoridadElectaService::class)->cerrarPeriodosTerminados(now()->toDateString(), $movimiento->servidor_id);
        }

        // Y quien sucede a otra autoridad: el período de esa termina a más
        // tardar el día en que empieza este. Se vio al preparar el borrador,
        // pero el saliente pudo cambiar desde entonces (2026-10-21).
        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::INICIO_PERIODO && $movimiento->fecha_efectiva) {
            app(AutoridadElectaService::class)->validarQueTerminaElSaliente(
                (int) $movimiento->servidor_id,
                $movimiento->puesto_destino_id ? (int) $movimiento->puesto_destino_id : null,
                $movimiento->fecha_efectiva->copy(),
            );
        }

        $this->validarDatosPropuestos($movimiento);
        $this->validarDictamenMedico($movimiento);

        // La remuneración del obrero que vuelve por despido ineficaz, ya
        // fijada al aprobarlo, no baja (CT 195.3; fase 4.5b).
        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::RESTITUCION) {
            $this->restituciones->validarAlRegistrar($movimiento);
        }

        // El registro del contrato lleva el número del contrato, no el
        // correlativo AP, que solo cuenta acciones de personal (fase 2.7). El
        // acto de autoridad lleva el suyo, AU [TH 6; fase 4.1]. Y el contrato
        // civil, su número; su adenda y su terminación, el correlativo CC
        // (fase 4.2). Todo acto de un obrero, el de su hoja de registro
        // interno, RI; el número del contrato queda en el vínculo (fase 4.3).
        $movimiento->codigo_registro = match ($movimiento->instrumento ?? InstrumentoActo::ACCION_PERSONAL) {
            InstrumentoActo::REGISTRO_CONTRATO => $this->numeroDelRegistroDeContrato($movimiento),
            InstrumentoActo::ACTO_AUTORIDAD    => $this->generarCodigoRegistro('AU'),
            InstrumentoActo::CONTRATO_CIVIL    => $movimiento->tipo_movimiento->creaVinculo()
                ? $this->numeroDelContrato($movimiento)
                : $this->generarCodigoRegistro('CC'),
            InstrumentoActo::DOCUMENTO_CT      => $this->generarCodigoRegistro('RI'),
            default                            => $this->generarCodigoRegistro(),
        };
        $movimiento->fecha_registro  = now()->toDateString();

        // Hasta cuándo puede presentarse quien ingresa (Reglamento a la LOSEP,
        // Art. 20; fase 6.4): se calcula aquí, una vez, y queda guardado.
        $movimiento->presentacion_vence_el = app(PosesionService::class)->venceEl($movimiento)?->toDateString();

        // El grupo y la denominación del puesto de destino, congelados al
        // registrar (fase 7.1b): una revisión posterior no reescribe lo
        // firmado. La revisión trae los suyos desde el lote.
        if ($movimiento->puesto_destino_id && $movimiento->puestoDestino) {
            $movimiento->grupo_ocupacional_destino_id ??= $movimiento->puestoDestino->grupo_ocupacional_id;
            $movimiento->cargo_destino_id ??= $movimiento->puestoDestino->cargo_id;
        }

        /*
        | Registrar no es lo mismo que surtir efecto (diseño, 6.2; fase 1.6).
        | Lo que rige hoy o antes se aplica aquí mismo; lo que rige más tarde
        | queda pendiente de vigencia y lo aplica `aplicarVigentes()`, desde el
        | comando diario, el día en que rige. Hasta aquí todo se aplicaba al
        | registrar: una cesación que regía el mes próximo cerraba hoy el
        | vínculo y sacaba hoy al servidor de la nómina.
        |
        | Lo que el efecto necesita se comprueba ahora, rija cuando rija, para
        | que el día en que se aplique no aparezca un obstáculo que nadie vio.
        */
        $this->validarQueElEfectoSePodraAplicar($movimiento);

        $hoy = now()->toDateString();

        if ($movimiento->rigeEn($hoy)) {
            // Antes, lo que ya debía regir para este servidor y el comando aún
            // no aplicó: la cesación va antes que el ingreso que la sigue. Si
            // algo de eso falla, este registro no sigue sobre un vínculo a medias.
            //
            // Solo lo que rige hasta el día de esta, no hasta hoy: lo de después
            // puede depender de ella. El fin de un período que se registra el
            // día siguiente no puede esperar al período nuevo, que lo necesita
            // cerrado (fase 4.1).
            $previas = $this->aplicarVigentes(
                min($hoy, $movimiento->fecha_efectiva->toDateString()), $movimiento->servidor_id, $movimiento->id,
            );

            if ($previas['fallidas'] !== []) {
                throw new ReglaNegocioException(
                    "Antes de esta acción hay que aplicar '{$previas['fallidas'][0]['codigo']}', "
                        .'que ya rige, y no se pudo: '.$previas['fallidas'][0]['motivo']
                );
            }

            $this->aplicarEfecto($movimiento);
        }

        // Aprobada la subrogación o el encargo, se avisa a todos los
        // servidores con un comunicado (2026-12-08). Aquí y no al activarse:
        // la que empieza más adelante se activa ese día con la tarea diaria,
        // y el aviso sale ya. Si no se puede publicar, no detiene el registro.
        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::SUBROGACION) {
            app(AvisoDeSubrogacionService::class)->alRegistrarseLaAccion($movimiento);
        }

        // Lo que arrastra en borrador (fase 4.1b): la licencia del Prefecto, la
        // subrogación por ley del Viceprefecto; su cese anticipado, la asunción
        // definitiva. Si no se puede, no detiene este registro.
        $autoridades = app(AutoridadElectaService::class);
        $autoridades->prepararSubrogacionPorLey($movimiento);
        $autoridades->prepararAsuncion($movimiento);
    }

    /**
     * El acto de una autoridad electa se registra con su documento de origen
     * —la resolución del Consejo, el oficio, el resultado del CNE— en «Número
     * de resolución» (diseño, 9.14; fase 4.1b). No lo piden el inicio del
     * período, que tiene la credencial, ni el fin del período, que lo marca la
     * fecha.
     */
    private function exigirDocumentoDeOrigen(MovimientoPersonal $movimiento): void
    {
        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::INICIO_PERIODO
            || $movimiento->subtipoEfectivo() === SubtipoMovimientoPersonal::FIN_DEL_PERIODO
            || filled($movimiento->resolucion_numero)
        ) {
            return;
        }

        throw new ReglaNegocioException(
            'No se puede suscribir sin el documento de origen: la resolución del Consejo, el oficio que comunica la '
                .'ausencia o el resultado del CNE, en «Número de resolución».'
        );
    }

    /**
     * Que los firmantes que el acto sella hayan salido con nombre.
     *
     * Suscribir sella a quien firma, y lo sellado ya no se edita: el documento
     * circuló. Con el puesto del firmante vacante —la Prefectura entre el cese
     * y la asunción, Talento Humano sin director—, `copiar()` escribe el nombre
     * en null y el acto quedaba firmado por nadie. La plantilla caía entonces
     * al cargo, así que el renglón del nombre imprimía «Prefecto/a Provincial»
     * y debajo se repetía: un acto a nombre de un cargo vacante, irreparable
     * salvo anulando y rehaciendo.
     *
     * La regla ya estaba decidida y anunciada: la pestaña de autoridades
     * electas avisa, al registrar el cese del Prefecto, que «hasta que esa
     * asunción se registre, ninguna acción de personal se puede suscribir».
     * Aquí se cumple (hallazgo N14).
     */
    private function exigirFirmantesSellados(MovimientoPersonal $movimiento, RolFirmaAccionPersonal ...$roles): void
    {
        foreach ($roles as $rol) {
            $prefijo = match ($rol) {
                RolFirmaAccionPersonal::AUTORIDAD_NOMINADORA       => 'firmante_autoridad',
                RolFirmaAccionPersonal::RESPONSABLE_TALENTO_HUMANO => 'firmante_th',
            };

            if (filled($movimiento->{"{$prefijo}_nombre"})) {
                continue;
            }

            $cargo = $movimiento->{"{$prefijo}_cargo"} ?: $rol->cargoPorDefecto();
            $quien = $rol === RolFirmaAccionPersonal::AUTORIDAD_NOMINADORA
                ? 'No hay autoridad nominadora que firme'
                : 'No hay quien firme por Talento Humano';
            $consecuencia = 'Suscribirla ahora dejaría el acto firmado por nadie, y eso ya no se corrige.';

            // Si quien llega al puesto ya está registrado y solo falta que rija,
            // pedir que se registre era pedir lo que ya estaba hecho (hallazgo
            // T16 de la tercera prueba): se dice cuál es y desde cuándo.
            if ($llega = $this->quienLlegaAlPuestoDelFirmante($rol)) {
                throw new ReglaNegocioException(
                    "{$quien} hoy: el puesto de {$cargo} está vacante. Ya está registrado el acto "
                        .($llega->codigo_registro ?: "#{$llega->id}").' ('.$llega->etiqueta().'), que rige desde el '
                        .$llega->fecha_efectiva->format('d/m/Y').": suscriba desde ese día. {$consecuencia}"
                );
            }

            throw new ReglaNegocioException(
                $rol === RolFirmaAccionPersonal::AUTORIDAD_NOMINADORA
                    ? "{$quien}: el puesto de {$cargo} está vacante. Registre "
                        .'primero quién lo ocupa —la asunción del Viceprefecto o el inicio del período— y vuelva '
                        ."a suscribir. {$consecuencia}"
                    : "{$quien}: el puesto de {$cargo} está vacante. Registre primero "
                        ."quién lo ocupa y vuelva a suscribir. {$consecuencia}"
            );
        }
    }

    /**
     * El acto registrado que todavía no rige y pone a alguien en el puesto que
     * firma por ese rol —el jefe de su unidad anclada—: la asunción definitiva,
     * el inicio del período, un ingreso, un ascenso o un traslado. Null si no
     * hay ninguno.
     */
    private function quienLlegaAlPuestoDelFirmante(RolFirmaAccionPersonal $rol): ?MovimientoPersonal
    {
        $unidad = $this->firmanteService->unidadDe($rol);
        $puestos = $unidad
            ? Puesto::where('unidad_administrativa_id', $unidad->id)->where('es_jefe', true)->pluck('id')
            : collect();

        if ($puestos->isEmpty()) {
            return null;
        }

        return MovimientoPersonal::pendientesDeVigencia()
            ->whereIn('puesto_destino_id', $puestos)
            ->orderBy('fecha_efectiva')
            ->orderBy('id')
            ->get()
            ->first(fn (MovimientoPersonal $m) => $m->fecha_efectiva
                && ($m->tipo_movimiento->creaVinculo()
                    || $m->tipo_movimiento->asumeLaPrimeraAutoridad()
                    || $m->tipo_movimiento->asciende()
                    || $m->reubicaAlServidor()));
    }

    /**
     * Aplica los efectos pendientes de lo que ya rige en `$fecha`: crea, mueve
     * o cierra los vínculos y activa las subrogaciones (fase 1.6). Lo llama
     * el comando diario `sgth:acciones:aplicar-vigentes`, y también el registro
     * de una acción que rige ya, para que nada quede atrás.
     *
     * En orden de fecha, y en un mismo día los cierres antes que los ingresos:
     * el ganador interno que no asciende —cesación y nuevo ingreso el mismo
     * día—, y el ingreso no puede nacer con el vínculo anterior abierto.
     *
     * Cada acción va en su propia transacción: si una falla, queda pendiente
     * con su motivo y las demás siguen.
     *
     * @return array{aplicadas: list<array{id: int, codigo: string, servidor_id: int}>, fallidas: list<array{id: int, codigo: string, servidor_id: int, motivo: string}>}
     */
    public function aplicarVigentes(string $fecha, ?int $servidorId = null, ?int $excepto = null): array
    {
        $pendientes = MovimientoPersonal::pendientesDeVigencia()
            ->whereDate('fecha_efectiva', '<=', $fecha)
            ->when($servidorId, fn ($q) => $q->where('servidor_id', $servidorId))
            ->when($excepto, fn ($q) => $q->where('id', '!=', $excepto))
            ->orderBy('fecha_efectiva')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (MovimientoPersonal $m) => [
                $m->fecha_efectiva->toDateString(),
                match (true) {
                    $m->cierraElVinculo()                  => 0,
                    $m->reubicaAlServidor(),
                    $m->tipo_movimiento->asciende(),
                    $m->esReintegroDelAscenso()            => 1,
                    $m->tipo_movimiento->creaVinculo()     => 3,
                    default                                => 2,
                },
                $m->id,
            ])
            ->values();

        $resultado = ['aplicadas' => [], 'fallidas' => []];

        foreach ($pendientes as $movimiento) {
            $fila = [
                'id'          => $movimiento->id,
                'codigo'      => (string) $movimiento->codigo_registro,
                'servidor_id' => $movimiento->servidor_id,
            ];

            try {
                DB::transaction(function () use ($movimiento) {
                    $this->aplicarEfecto($movimiento);
                    $movimiento->save();
                });

                $resultado['aplicadas'][] = $fila;
            } catch (ReglaNegocioException $e) {
                $resultado['fallidas'][] = [...$fila, 'motivo' => $e->getMessage()];
            }
        }

        return $resultado;
    }

    /**
     * Lo que el registro de una acción le hace al vínculo, una sola vez.
     */
    private function aplicarEfecto(MovimientoPersonal $movimiento): void
    {
        if ($movimiento->efecto_aplicado_en !== null) {
            return;
        }

        $this->impedirLaAusenciaDeQuienYaCeso($movimiento);

        $tipo = $movimiento->tipo_movimiento;

        if ($tipo->creaVinculo()) {
            // Al registrar se admitió un vínculo abierto si su cesación ya
            // estaba registrada para antes; el día en que rige el ingreso, esa
            // cesación tiene que haberse aplicado (`aplicarVigentes()` va por
            // fecha y con los cierres primero). Si no, no se crea un segundo
            // vínculo encima del primero.
            if (Servidor::with('contratoVigente')->find($movimiento->servidor_id)?->contratoVigente) {
                throw new ReglaNegocioException(
                    'El servidor todavía tiene un vínculo vigente: aplique o revise primero la '
                        .'Cesación de Funciones del puesto actual.'
                );
            }

            $this->contratoServidorService->crear($movimiento->servidor_id, [
                'tipo_nombramiento'        => $movimiento->tipo_nombramiento_propuesto->value,
                'numero_contrato'          => $movimiento->numero_contrato,
                'unidad_administrativa_id' => $movimiento->unidad_destino_id,
                'puesto_id'                => $movimiento->puesto_destino_id,
                // Si el ingreso es un reemplazo, el contrato hereda el enlace:
                // es lo que consulta el control de plazas para no contar dos
                // veces la misma, y lo que permite listar quién cubre a quién.
                'cubre_movimiento_id'      => $movimiento->cubre_movimiento_id,
                // Dónde va a trabajar: desde la fase 4.3 lo guarda el vínculo.
                'lugar_trabajo'            => filled($movimiento->lugar_trabajo) ? $movimiento->lugar_trabajo : null,
                // Para qué se da el provisional (LOSEP 17 b; fase 3.2).
                'supuesto_provisional'     => $movimiento->supuesto_provisional_propuesto?->value,
                'fecha_inicio'             => $movimiento->fecha_efectiva?->toDateString(),
                // Solo para vínculos con plazo pactado; si va null, Servicios
                // Profesionales recibe igualmente su vencimiento derivado en
                // ContratoServidorService.
                'fecha_fin'                => $movimiento->fecha_fin_propuesta?->toDateString(),
                'remuneracion'             => $movimiento->remuneracion_propuesta,
                // La partida viaja de la acción al contrato: es la que Talento
                // Humano eligió al aprobar, y la que va a pagar este vínculo.
                // Si la acción no se pronunció, cae a la del puesto.
                'partida_presupuestaria_id' => $movimiento->partida_presupuestaria_id
                    ?? $movimiento->puestoDestino?->partida_presupuestaria_id,
                'resolucion_numero'        => $movimiento->resolucion_numero,
                // null = la acción no se pronunció: el contrato conserva su
                // propio default en vez de forzarle un false.
                ...($movimiento->puede_marcar === null
                    ? []
                    : ['puede_marcar' => $movimiento->puede_marcar]),
                'estado'                   => 'vigente',
            ], $movimiento);
        } elseif ($movimiento->esTraspasoDePuesto()) {
            // El puesto pasa a la unidad nueva, y el vínculo del ocupante con
            // él (LOSEP Art. 37; fase 7.1a).
            $this->contratoServidorService->traspasarConElPuesto($movimiento);
        } elseif ($movimiento->esRevisionDeClasificacion()) {
            // El puesto cambia de grado o de denominación, y el vínculo del
            // ocupante, de remuneración (LOSEP Arts. 61 y 62; fase 7.1b).
            $this->contratoServidorService->aplicarRevisionDeClasificacion($movimiento);
        } elseif ($movimiento->reubicaAlServidor()) {
            // El traspaso y la prestación de servicios reubican dentro del
            // mismo vínculo. Los otros tres subtipos del tipo paraguas no entran
            // aquí: las comisiones son ausencias temporales y el servidor
            // conserva su puesto, y el traslado es entre instituciones —ver
            // modificaPuesto()—, así que no hay puesto de destino dentro del GAD
            // al que moverlo.
            $this->contratoServidorService->reestructurarDesdeMovimiento($movimiento);
        } elseif ($movimiento->subtipoEfectivo()?->cierraVinculo()) {
            $this->cerrarVinculo($movimiento);
            $this->aplicarCascadasDeLaCesacion($movimiento);
        } elseif ($tipo->convierteNombramiento()) {
            // El provisional de prueba pasa a permanente en el mismo vínculo
            // (fase 3.2).
            $this->contratoServidorService->convertirEnDefinitivo($movimiento);
        } elseif ($tipo->asciende()) {
            // Al puesto ganado, de prueba y con el de antes reservado (fase 3.3).
            $this->contratoServidorService->ascender($movimiento);
        } elseif ($movimiento->esReintegroDelAscenso()) {
            // No superó la prueba: vuelve a su puesto anterior con su
            // remuneración anterior (LOSEP 17 b.5).
            $this->contratoServidorService->volverAlPuestoDeAntes($movimiento->movimientoRelacionado);
        } elseif ($tipo->asumeLaPrimeraAutoridad()) {
            // El Viceprefecto asume la Prefectura hasta el fin del período
            // (COOTAD Art. 52 núm. 1; fase 4.1b).
            $this->contratoServidorService->asumirLaPrimeraAutoridad($movimiento);
        } elseif ($tipo->esAdenda()) {
            // El contrato civil cambia en lo que dice la adenda (fase 4.2).
            $this->contratoServidorService->aplicarAdenda($movimiento);
        } elseif ($movimiento->cambiaElContratoDeTrabajo()) {
            // Y el de trabajo del obrero, en lo que dice la suya (fase 4.3).
            $this->contratoServidorService->aplicarCambioDelObrero($movimiento);
        }

        // La subrogación no crea vínculo: reemplaza temporalmente al titular
        // en su puesto. Recién aquí surte efecto, y con ella la facultad de
        // firmar que FirmanteAccionPersonalService le reconoce al subrogante.
        if ($tipo === TipoMovimientoPersonal::SUBROGACION) {
            $this->subrogacionService->activarPorMovimiento($movimiento);
        }

        // El reintegro no toca el vínculo del titular, que nunca se cerró: la
        // ausencia termina sola el día anterior. Lo que sí arrastra es la
        // salida de quien lo cubría [TH 18; fase 2.4].
        if ($tipo === TipoMovimientoPersonal::REINTEGRO) {
            $this->reintegros->prepararSalidaDelReemplazo($movimiento);
            // Y la subrogación del titular termina la víspera (fase 5.2).
            $this->subrogacionService->acortarPorReintegro($movimiento);
        }

        // Llega un titular al puesto: el encargo que lo cubría termina la
        // víspera (LOSEP, Art. 127; fase 5.2).
        if ($movimiento->puesto_destino_id
            && ($tipo->creaVinculo() || $movimiento->reubicaAlServidor() || $tipo->asciende())
        ) {
            $this->subrogacionService->cerrarEncargosDelPuesto($movimiento);
        }

        // La sentencia deja sin efecto la destitución, y con ella la sanción
        // del sumario (fase 2.6). El vínculo ya lo creó la rama de arriba.
        if ($tipo === TipoMovimientoPersonal::RESTITUCION) {
            $this->sanciones->porSentencia($movimiento);
        }

        $movimiento->efecto_aplicado_en = now();
    }

    /**
     * Lo que arrastra la salida de alguien (diseño de Acciones de Personal,
     * 9.5 y fase 2.1). La plaza no necesita nada: se libera sola al cerrarse el
     * contrato, y quien cubre un reemplazo —ocasional o profesional— no la
     * consume.
     *
     * - Las subrogaciones en que es subrogante o titular se cierran.
     * - Los contratos de reemplazo que cubrían una ausencia suya pierden su
     *   razón de ser. No se inventa un acto: se anota en la bitácora del
     *   reemplazo, y el comando diario lo lista hasta que Talento Humano decida
     *   si sigue o termina.
     */
    private function aplicarCascadasDeLaCesacion(MovimientoPersonal $cesacion): void
    {
        $this->subrogacionService->cerrarPorCesacion($cesacion);
        $this->anularAusenciasEnTramite($cesacion);

        // Si no le queda otro vínculo, empieza su desvinculación: los bienes,
        // el usuario, el certificado, la declaración de fin de gestión y lo que
        // se le paga (diseño, 9.9; fase 7.4a). Por el contenedor, como el
        // resto de lo que depende de este servicio.
        app(DesvinculacionService::class)->abrirPorCierre($cesacion);

        $reemplazos = ContratoServidor::where('estado', 'vigente')
            ->whereIn('cubre_movimiento_id', MovimientoPersonal::where('servidor_id', $cesacion->servidor_id)->select('id'))
            ->get();

        if ($reemplazos->isEmpty()) {
            return;
        }

        $titular = Servidor::find($cesacion->servidor_id);
        $nombre = trim(($titular?->apellido ?? '').' '.($titular?->nombre ?? ''));

        foreach ($reemplazos as $contrato) {
            EventoVinculo::create([
                'servidor_id'            => $contrato->servidor_id,
                'contrato_servidor_id'   => $contrato->id,
                'movimiento_personal_id' => $cesacion->id,
                'tipo'                   => TipoEventoVinculo::TITULAR_CESADO,
                'fecha'                  => $cesacion->fecha_efectiva->toDateString(),
                'descripcion'            => "{$nombre}, a quien cubría este contrato, cesó el "
                    .$cesacion->fecha_efectiva->format('d/m/Y').' ('.$cesacion->codigo_registro.'). '
                    .'Decida si el contrato sigue o termina.',
                'registrado_por'         => auth()->id(),
            ]);
        }
    }

    /**
     * Las ausencias del cesado que no llegaron a registrarse y pasan del día en
     * que cesa se anulan: ya no hay vínculo del que ausentarse (hallazgo T5 de
     * la tercera prueba). Las registradas terminan solas con el vínculo
     * (`MovimientoPersonal::finEfectivo`), porque un acto registrado no se
     * reescribe; y la que todavía no empieza no se aplica
     * (`impedirLaAusenciaDeQuienYaCeso`).
     */
    private function anularAusenciasEnTramite(MovimientoPersonal $cesacion): void
    {
        $cese = $cesacion->fecha_efectiva;
        $codigo = $cesacion->codigo_registro ?? "#{$cesacion->id}";

        MovimientoPersonal::query()
            ->esAusenciaTemporal()
            ->where('servidor_id', $cesacion->servidor_id)
            ->whereIn('estado', [EstadoAccionPersonal::BORRADOR->value, EstadoAccionPersonal::SUSCRITA->value])
            ->when($cese, fn ($q) => $q->where(fn ($f) => $f->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>', $cese->toDateString())))
            ->orderBy('id')
            ->get()
            ->each(fn (MovimientoPersonal $ausencia) => $this->transicionar($ausencia, EstadoAccionPersonal::ANULADA, [
                'motivo_anulacion' => 'El servidor cesó'.($cese ? ' el '.$cese->format('d/m/Y') : '')
                    ." ({$codigo}): ya no hay vínculo del que ausentarse.",
            ]));
    }

    /**
     * Una ausencia registrada que empieza después de que el servidor cesó no
     * surte efecto: la licencia del Consejo de una autoridad ya cesada se
     * aplicaba igual (hallazgo T5). Queda en «fallidas» del comando diario, con
     * lo que hay que hacer.
     */
    private function impedirLaAusenciaDeQuienYaCeso(MovimientoPersonal $movimiento): void
    {
        if (! $movimiento->esAusenciaTemporal()) {
            return;
        }

        $cese = $movimiento->ceseDelAusente();
        $inicio = $movimiento->fecha_inicio ?? $movimiento->fecha_efectiva;

        if ($cese && $inicio && $cese->toDateString() < $inicio->toDateString()) {
            throw new ReglaNegocioException(
                'El servidor cesó el '.$cese->format('d/m/Y').', antes de que empezara la '
                    .mb_strtolower($movimiento->etiquetaAusencia() ?? $movimiento->etiqueta()).': anule esta acción.'
            );
        }
    }

    /**
     * Lo que el efecto va a necesitar el día en que rija, comprobado al
     * registrar. El ingreso ya lo valida `validarDatosPropuestos()`; aquí, la
     * plaza del ingreso que espera su fecha, y el vínculo que una cesación o un
     * traslado van a tocar.
     */
    private function validarQueElEfectoSePodraAplicar(MovimientoPersonal $movimiento): void
    {
        $hoy = now()->toDateString();

        if ($movimiento->subtipoEfectivo()?->seImpideAProtegida()) {
            MovimientoPersonalService::impedirTerminacionDeProtegida($movimiento->servidor_id, $movimiento->subtipoEfectivo());
        }

        // El período de prueba del obrero no pasa de 90 días (fase 4.5).
        if ($movimiento->subtipoEfectivo() === SubtipoMovimientoPersonal::PRUEBA_NO_SUPERADA_CT) {
            app(TerminacionObreroService::class)->validarPeriodoDePrueba(
                Servidor::with('contratoVigente')->find($movimiento->servidor_id)?->contratoVigente,
                $movimiento->fecha_efectiva?->toDateString(),
            );
        }

        // El nombramiento definitivo: del provisional de prueba, cumplidos los
        // tres meses (LOSEP 17 b.5).
        if ($movimiento->tipo_movimiento->convierteNombramiento()) {
            $vigente = Servidor::with('contratoVigente')->find($movimiento->servidor_id)?->contratoVigente;
            $fin = $vigente?->finDelPeriodoDePrueba();

            if (! $fin) {
                throw new ReglaNegocioException(
                    'El servidor ya no tiene un nombramiento provisional de prueba que convertir en definitivo.'
                );
            }

            if ($movimiento->fecha_efectiva && $movimiento->fecha_efectiva->toDateString() <= $fin->toDateString()) {
                throw new ReglaNegocioException(
                    'El nombramiento definitivo rige después del período de prueba, que termina el '
                        .$fin->format('d/m/Y').'.'
                );
            }
        }

        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::REINTEGRO
            && ! in_array($movimiento->movimientoRelacionado?->estado, [
                EstadoAccionPersonal::REGISTRADA,
                EstadoAccionPersonal::NOTIFICADA,
            ], true)
        ) {
            throw new ReglaNegocioException(
                $movimiento->esReintegroDelAscenso()
                    ? 'El ascenso del que este reintegro devuelve ya no está registrado: anule el reintegro.'
                    : 'La ausencia que este reintegro cierra ya no está registrada: anule el reintegro.'
            );
        }

        // La asunción definitiva: el cese del Prefecto que la origina tiene que
        // estar registrado (fase 4.1b).
        if ($movimiento->tipo_movimiento->asumeLaPrimeraAutoridad()
            && ! in_array($movimiento->movimientoRelacionado?->estado, [
                EstadoAccionPersonal::REGISTRADA,
                EstadoAccionPersonal::NOTIFICADA,
            ], true)
        ) {
            throw new ReglaNegocioException(
                'Registre antes el cese del Prefecto: la asunción definitiva nace de su ausencia definitiva.'
            );
        }

        // El reintegro del ascendido: tiene que seguir en la prueba de ese
        // ascenso (fase 3.3).
        if ($movimiento->esReintegroDelAscenso()) {
            $vigente = Servidor::with('contratoVigente')->find($movimiento->servidor_id)?->contratoVigente;

            if (! $vigente || (int) $vigente->movimiento_ascenso_id !== (int) $movimiento->movimiento_relacionado_id) {
                throw new ReglaNegocioException(
                    'El servidor ya no está en el período de prueba de ese ascenso: no hay a qué puesto reintegrarlo.'
                );
            }
        }

        // La adenda, otra vez: el contrato o el puesto pueden haber cambiado
        // desde el borrador (fase 4.2).
        if ($movimiento->tipo_movimiento->esAdenda()) {
            $this->contratoCivil->validarAlRegistrar($movimiento);
        }

        // Y el cambio del contrato de trabajo de un obrero (fase 4.3).
        if ($movimiento->cambiaElContratoDeTrabajo()) {
            $this->contratoDeTrabajo->validarAlRegistrar($movimiento);
        }

        // El ascenso, otra vez: el puesto o su escala pueden haber cambiado desde
        // el borrador, y la edad corre (fase 3.3).
        if ($movimiento->tipo_movimiento->asciende()) {
            $servidor = Servidor::with('contratoVigente.puesto')->findOrFail($movimiento->servidor_id);

            $this->ascensos->validarDestino(
                $servidor->contratoVigente,
                $movimiento->puesto_destino_id ? (int) $movimiento->puesto_destino_id : null,
                $movimiento->unidad_destino_id ? (int) $movimiento->unidad_destino_id : null,
            );
            $this->ascensos->validarEdad($servidor, $movimiento->fecha_efectiva?->toDateString());

            // Si rige ya, `ascender()` lo comprueba al aplicarlo.
            if (! $movimiento->rigeEn($hoy) && $movimiento->puesto_destino_id) {
                $this->contratoServidorService->validarVacante(
                    (int) $movimiento->puesto_destino_id,
                    TipoNombramiento::PROVISIONAL->value,
                    $servidor->contratoVigente->id,
                    null,
                    $movimiento->id,
                );
            }
        }

        if ($movimiento->tipo_movimiento->creaVinculo()) {
            $liberado = $movimiento->tipo_movimiento === TipoMovimientoPersonal::RESTITUCION
                ? $this->contratoQueLiberaLaRemocion($movimiento)
                : null;

            // Si rige ya, `crear()` lo comprueba al materializarlo.
            if (! $movimiento->rigeEn($hoy) && $movimiento->puesto_destino_id && $movimiento->tipo_nombramiento_propuesto) {
                $this->contratoServidorService->validarVacante(
                    (int) $movimiento->puesto_destino_id,
                    $movimiento->tipo_nombramiento_propuesto->value,
                    $liberado,
                    $movimiento->cubre_movimiento_id ? (int) $movimiento->cubre_movimiento_id : null,
                    $movimiento->id,
                );
            }

            return;
        }

        $servidor = Servidor::with('contratoVigente')->find($movimiento->servidor_id);
        $vigente = $servidor?->contratoVigente;

        if (($movimiento->cierraElVinculo() || $movimiento->reubicaAlServidor()) && ! $vigente) {
            throw new ReglaNegocioException(
                $movimiento->cierraElVinculo()
                    ? 'El servidor no tiene un vínculo laboral vigente que cesar.'
                    : 'El servidor no tiene un vínculo vigente para reubicar.'
            );
        }

        // La causal, otra vez contra el nombramiento de hoy (hallazgo T3).
        $this->revalidarLaCausal($movimiento, $servidor);

        // La prueba no superada y el definitivo no conviven (hallazgo T3).
        $this->periodosDePrueba->impedirLaCesacionConDefinitivo($movimiento);
        $this->periodosDePrueba->impedirElDefinitivoConCesacion($movimiento);

        // El puesto o su escala pueden haber cambiado desde el borrador: el
        // traslado se vuelve a comprobar al registrarse (fase 3.1).
        if ($vigente && TrasladoService::aplica(
            $movimiento->tipo_movimiento, $movimiento->subtipoEfectivo(), $vigente->tipo_nombramiento
        )) {
            $this->traslados->validarDestino(
                $vigente,
                $movimiento->puesto_destino_id ? (int) $movimiento->puesto_destino_id : null,
                $movimiento->unidad_destino_id ? (int) $movimiento->unidad_destino_id : null,
            );
        }
    }

    /**
     * Anular la acción arrastra lo que dependía de ella. Hoy solo la
     * subrogación: sin acto que la respalde no puede seguir vigente, ni su
     * subrogante conservar la firma.
     *
     * @param  array<string, mixed>  $datos
     */
    private function aplicarAnulacion(MovimientoPersonal $movimiento, array $datos): void
    {
        if ($movimiento->esAusenciaTemporal()) {
            $this->impedirAnularAusenciaConReintegroOReemplazo($movimiento);

            // La subrogación que esta ausencia motivaba se cancela con ella
            // (fase 5.2).
            $this->subrogacionService->cancelarPorAusencia(
                TipoAusenciaTitular::ACCION_PERSONAL,
                $movimiento->id,
                'Se anuló la '.mb_strtolower($movimiento->etiquetaAusencia() ?? $movimiento->etiqueta())
                    .' '.($movimiento->codigo_registro ?? "#{$movimiento->id}").' del titular.',
            );
        }

        if ($movimiento->tipo_movimiento->asciende()) {
            $this->impedirAnularAscensoConSuSalida($movimiento);
        }

        // La subrogación por ley y la asunción que salieron de este acto
        // (fase 4.1b).
        $this->anularLoQueSalioDeLaAutoridad($movimiento);

        $this->aplicarDictamenSiViene($movimiento, $datos);

        if (! blank($datos['motivo_anulacion'] ?? null)) {
            $movimiento->motivo_anulacion = trim($datos['motivo_anulacion']);
        }

        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::SUBROGACION) {
            $this->subrogacionService->cancelarPorMovimiento($movimiento);
        }

        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::REINTEGRO) {
            $this->anularSalidasDelReemplazo($movimiento);
        }

        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::RESTITUCION) {
            $this->anularRemocionesEnTramite($movimiento);
        }

        // Y si ya estaba registrada, deshacer lo que el registro hizo sobre el
        // vínculo: anular un acto que ya surtió efecto no es solo cambiarle el
        // estado a la fila.
        $this->revertirEfectoSobreElVinculo($movimiento);

        // Anular la restitución devuelve la sanción que la sentencia había
        // dejado sin efecto (fase 2.6).
        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::RESTITUCION) {
            $this->sanciones->revertirSentencia($movimiento);
        }

        // Sin su acto, la sanción no puede seguir impuesta: queda sin efecto y
        // el sumario vuelve a resolverse (fase 2.5). Vale para la sanción y
        // para la cesación de una destitución.
        if ($movimiento->tipo_movimiento === TipoMovimientoPersonal::REGIMEN_DISCIPLINARIO
            || $movimiento->subtipoEfectivo() === SubtipoMovimientoPersonal::DESTITUCION
        ) {
            $this->sanciones->porAnulacionDe($movimiento);
        }
    }

    /**
     * Una ausencia que ya tiene reintegro, o quien la cubra, no se anula [TH
     * 18; fase 2.4]. Si el servidor volvió antes, lo que corresponde es el
     * reintegro: la ausencia termina el día anterior y el reemplazo sale con
     * ella. Anularla dejaría al reemplazo cubriendo algo que nunca existió.
     */
    private function impedirAnularAusenciaConReintegroOReemplazo(MovimientoPersonal $ausencia): void
    {
        $reintegro = $ausencia->reintegro()->first();

        if ($reintegro) {
            throw new ReglaNegocioException(
                'Esta ausencia tiene su reintegro'
                    .($reintegro->codigo_registro ? " ({$reintegro->codigo_registro})" : ' en trámite')
                    .': anule antes el reintegro.'
            );
        }

        $contrato = ContratoServidor::where('cubre_movimiento_id', $ausencia->id)
            ->where('estado', EstadoContrato::VIGENTE->value)
            ->with('servidor:id,nombre,apellido')
            ->first();

        if ($contrato) {
            $nombre = trim(($contrato->servidor?->nombre ?? '').' '.($contrato->servidor?->apellido ?? ''));

            throw new ReglaNegocioException(
                "Esta ausencia tiene un reemplazo vigente ({$nombre}). Si el servidor volvió antes, "
                    .'use el reintegro: la ausencia termina el día anterior y al reemplazo se le '
                    .'prepara la salida. Si la ausencia nunca debió existir, cese antes al reemplazo.'
            );
        }

        // El ingreso del reemplazo que todavía no surtió efecto: quedaría
        // cubriendo una ausencia anulada.
        if ($ausencia->reemplazos()
            ->where('estado', '!=', EstadoAccionPersonal::ANULADA->value)
            ->whereNull('efecto_aplicado_en')
            ->exists()
        ) {
            throw new ReglaNegocioException(
                'Hay un ingreso de reemplazo en trámite para esta ausencia: anúlelo antes.'
            );
        }
    }

    /**
     * Anular la licencia del Consejo arrastra la subrogación por ley que se
     * preparó con ella, y anular el cese del Prefecto, la asunción del
     * Viceprefecto, mientras sigan en trámite. Si ya se registraron surtieron
     * su propio efecto —la firma, el puesto—, y se anulan antes, aparte.
     */
    private function anularLoQueSalioDeLaAutoridad(MovimientoPersonal $movimiento): void
    {
        $derivados = MovimientoPersonal::where('movimiento_relacionado_id', $movimiento->id)
            ->whereIn('tipo_movimiento', [
                TipoMovimientoPersonal::SUBROGACION->value,
                TipoMovimientoPersonal::ASUNCION_DEFINITIVA->value,
            ])
            ->where('estado', '!=', EstadoAccionPersonal::ANULADA->value)
            ->orderBy('id')
            ->get();

        $emitido = $derivados->first(fn (MovimientoPersonal $d) => in_array(
            $d->estado, [EstadoAccionPersonal::REGISTRADA, EstadoAccionPersonal::NOTIFICADA], true
        ));

        if ($emitido) {
            throw new ReglaNegocioException(
                "De este acto salió «{$emitido->etiqueta()}» ({$emitido->codigo_registro}), ya registrada: anúlela antes."
            );
        }

        $codigo = $movimiento->codigo_registro ?? "#{$movimiento->id}";

        foreach ($derivados as $derivado) {
            $this->transicionar($derivado, EstadoAccionPersonal::ANULADA, [
                'motivo_anulacion' => "Se anuló {$codigo}, del que salía.",
            ]);
        }
    }

    /**
     * Un ascenso cuya prueba ya tiene salida —el definitivo o el reintegro, en
     * trámite o emitidos— no se anula: se anula antes esa salida (fase 3.3).
     * Sin esto, el borrador quedaba colgando de un ascenso que no existe.
     */
    private function impedirAnularAscensoConSuSalida(MovimientoPersonal $ascenso): void
    {
        foreach ([
            'nombramiento definitivo' => $ascenso->nombramientoDefinitivo()->first(),
            'reintegro'               => $ascenso->reintegro()->first(),
        ] as $nombre => $salida) {
            if ($salida) {
                throw new ReglaNegocioException(
                    "Este ascenso tiene su {$nombre}"
                        .($salida->codigo_registro ? " ({$salida->codigo_registro})" : ' en trámite')
                        .": anule antes el {$nombre}."
                );
            }
        }
    }

    /**
     * La plaza de la restitución la libera la remoción del provisional (fase
     * 2.6), que tiene que estar registrada antes. Si lo está y todavía espera
     * su fecha, su contrato no cuenta como ocupado: se cerrará la víspera.
     */
    private function contratoQueLiberaLaRemocion(MovimientoPersonal $restitucion): ?int
    {
        $remocion = $this->restituciones->remociones($restitucion)->first();

        if (! $remocion) {
            return null;
        }

        if (! in_array($remocion->estado, [EstadoAccionPersonal::REGISTRADA, EstadoAccionPersonal::NOTIFICADA], true)) {
            $provisional = $remocion->servidor;

            throw new ReglaNegocioException(
                'Registre antes la remoción de '.trim(($provisional?->nombre ?? '').' '.($provisional?->apellido ?? ''))
                    .', que ocupa el puesto de forma provisional: es la que libera la plaza.'
            );
        }

        if ($remocion->efecto_aplicado_en !== null) {
            return null;
        }

        return ContratoServidor::where('servidor_id', $remocion->servidor_id)
            ->where('estado', EstadoContrato::VIGENTE->value)
            ->value('id');
    }

    /**
     * Anular la restitución anula la remoción del provisional mientras no se
     * haya registrado. Si ya se registró, el provisional dejó el puesto, y
     * devolverlo es otra decisión: se anula esa remoción aparte.
     */
    private function anularRemocionesEnTramite(MovimientoPersonal $restitucion): void
    {
        $codigo = $restitucion->codigo_registro ?? "#{$restitucion->id}";

        $this->restituciones->remociones($restitucion)
            ->filter(fn (MovimientoPersonal $r) => in_array($r->estado, [EstadoAccionPersonal::BORRADOR, EstadoAccionPersonal::SUSCRITA], true))
            ->each(fn (MovimientoPersonal $r) => $this->transicionar($r, EstadoAccionPersonal::ANULADA, [
                'motivo_anulacion' => "Se anuló la restitución {$codigo}, de la que salía.",
            ]));
    }

    /**
     * Anular el reintegro devuelve la ausencia a su fin pactado, y quien la
     * cubría ya no tiene por qué salir: su cesación en trámite se anula con él.
     * Si ya se registró, el reemplazo dejó la plaza, y eso se deshace primero
     * anulando esa cesación —que reabre su contrato—.
     */
    private function anularSalidasDelReemplazo(MovimientoPersonal $reintegro): void
    {
        $salidas = $reintegro->salidasDeReemplazo()
            ->where('estado', '!=', EstadoAccionPersonal::ANULADA->value)
            ->orderBy('id')
            ->get();

        $emitida = $salidas->first(fn (MovimientoPersonal $s) => in_array(
            $s->estado,
            [EstadoAccionPersonal::REGISTRADA, EstadoAccionPersonal::NOTIFICADA],
            true
        ));

        if ($emitida) {
            throw new ReglaNegocioException(
                "El reemplazo ya cesó con {$emitida->codigo_registro}, que salió de este reintegro: "
                    .'anule antes esa cesación.'
            );
        }

        $codigo = $reintegro->codigo_registro ?? "#{$reintegro->id}";

        foreach ($salidas as $salida) {
            $this->transicionar($salida, EstadoAccionPersonal::ANULADA, [
                'motivo_anulacion' => "Se anuló el reintegro {$codigo}, del que salía.",
            ]);
        }
    }

    /**
     * Deshace sobre el vínculo lo que hizo `aplicarRegistro()`.
     *
     * Solo corre si la acción llegó a registrarse —el correlativo es la prueba
     * de que pasó por ahí—; anular un borrador o algo suscrito no tiene nada
     * que revertir, que es como funcionaba hasta ahora.
     *
     * Es el espejo exacto de `aplicarRegistro()`, rama por rama, y pregunta lo
     * mismo que aquél a través de `MovimientoPersonal::tocaElVinculo()`. Si se
     * añade un tipo que toque el vínculo al registrarse, hay que añadirlo
     * también aquí, o su anulación dejará el contrato diciendo algo que ningún
     * acto respalda.
     */
    private function revertirEfectoSobreElVinculo(MovimientoPersonal $movimiento): void
    {
        if (blank($movimiento->codigo_registro) || ! $movimiento->tocaElVinculo()) {
            return;
        }

        // También para la que aún espera su fecha: otra posterior —el ingreso
        // que sigue a una cesación— puede haberla dado por supuesta.
        $this->assertEsLaUltimaQueTocaElVinculo($movimiento);

        // Pendiente de vigencia: no le hizo nada al vínculo todavía, así que no
        // hay nada que deshacer (fase 1.6).
        if ($movimiento->efecto_aplicado_en === null) {
            return;
        }

        if ($movimiento->tipo_movimiento->creaVinculo()) {
            $this->deshacerVinculoCreado($movimiento);
            return;
        }

        if ($movimiento->tipo_movimiento->convierteNombramiento()) {
            $this->contratoServidorService->devolverAPrueba($movimiento);
            return;
        }

        if ($movimiento->tipo_movimiento->asciende()) {
            $this->contratoServidorService->volverAlPuestoDeAntes($movimiento);
            return;
        }

        if ($movimiento->esReintegroDelAscenso()) {
            $this->contratoServidorService->volverAlPuestoGanado($movimiento->movimientoRelacionado);
            return;
        }

        if ($movimiento->tipo_movimiento->asumeLaPrimeraAutoridad()) {
            $this->contratoServidorService->deshacerAsuncion($movimiento);
            return;
        }

        if ($movimiento->tipo_movimiento->esAdenda()) {
            $this->contratoServidorService->deshacerAdenda($movimiento);
            return;
        }

        if ($movimiento->cambiaElContratoDeTrabajo()) {
            $this->contratoServidorService->deshacerCambioDelObrero($movimiento);
            return;
        }

        if ($movimiento->esTraspasoDePuesto()) {
            $this->contratoServidorService->deshacerTraspasoConElPuesto($movimiento);
            return;
        }

        if ($movimiento->esRevisionDeClasificacion()) {
            $this->contratoServidorService->deshacerRevisionDeClasificacion($movimiento);
            return;
        }

        if ($movimiento->reubicaAlServidor()) {
            $this->devolverAlPuestoDeOrigen($movimiento);
            return;
        }

        $this->deshacerCierreDeVinculo($movimiento);
    }

    /**
     * Anular el ingreso que creó un vínculo borra ese vínculo.
     *
     * No lo «cierra»: cerrarlo dejaría en el expediente un contrato terminado
     * que afirma que la persona estuvo vinculada y dejó de estarlo, y eso no
     * ocurrió — el acto que lo creó quedó sin efecto, así que el vínculo nunca
     * debió existir. El borrado es lógico (SoftDeletes), de modo que la fila
     * sigue ahí para auditoría junto al registro de la anulación.
     *
     * Un ingreso nunca cierra el vínculo anterior de nadie
     * (`assertSinVinculoVigente`), así que aquí no hay nada que reabrir.
     */
    private function deshacerVinculoCreado(MovimientoPersonal $movimiento): void
    {
        $contrato = ContratoServidor::where('movimiento_origen_id', $movimiento->id)->first();

        if (! $contrato) {
            throw new ReglaNegocioException(
                'No se encuentra el vínculo que creó esta acción, así que anularla dejaría '
                    .'el expediente a medias. Revíselo con la Dirección de Talento Humano.'
            );
        }

        $servidorId = $contrato->servidor_id;
        $contrato->delete();

        $this->contratoServidorService->sincronizarPuestoDesdeVinculo($servidorId);
    }

    /**
     * Anular una cesación devuelve a la vida el vínculo que cerró.
     */
    private function deshacerCierreDeVinculo(MovimientoPersonal $movimiento): void
    {
        $contrato = ContratoServidor::where('movimiento_cierre_id', $movimiento->id)->first();

        if (! $contrato) {
            throw new ReglaNegocioException(
                'No se encuentra el vínculo que cerró esta acción, así que anularla no '
                    .'devolvería al servidor a su situación anterior. Revíselo con la '
                    .'Dirección de Talento Humano.'
            );
        }

        $this->contratoServidorService->reabrirPorAnulacion($contrato);

        // El vínculo volvió: la desvinculación que abrió el cese no sigue.
        app(DesvinculacionService::class)->cancelarPorAnulacion($movimiento);
    }

    /**
     * Anular un traspaso o una prestación de servicios devuelve al servidor al
     * puesto del que venía.
     *
     * El origen no se deduce: está congelado en la propia acción desde que se
     * creó (`MovimientoPersonalService::capturarSituacionActual()`), y es la
     * columna «situación actual» del documento impreso.
     */
    private function devolverAlPuestoDeOrigen(MovimientoPersonal $movimiento): void
    {
        $contrato = Servidor::with('contratoVigente')
            ->find($movimiento->servidor_id)?->contratoVigente;

        if (! $contrato || ! $movimiento->puesto_origen_id) {
            throw new ReglaNegocioException(
                'No se puede devolver al servidor a su puesto anterior: falta el vínculo '
                    .'vigente o la situación de origen de esta acción.'
            );
        }

        // El puesto de origen pudo ocuparse mientras tanto (fase 3.1): sin
        // plaza, no se vuelve a él.
        try {
            $this->contratoServidorService->validarVacante(
                (int) $movimiento->puesto_origen_id,
                $contrato->tipo_nombramiento->value,
                $contrato->id,
            );
        } catch (ReglaNegocioException) {
            throw new ReglaNegocioException(
                'No se puede anular: el puesto del que venía el servidor ya no tiene plaza libre, así que '
                    .'no hay a dónde devolverlo.'
            );
        }

        $contrato->update([
            'puesto_id'                => $movimiento->puesto_origen_id,
            'unidad_administrativa_id' => $movimiento->unidad_origen_id
                ?? $contrato->unidad_administrativa_id,
            // Y la partida, si el traslado la cambió.
            ...($movimiento->partida_presupuestaria_id && $movimiento->partida_origen_id
                ? ['partida_presupuestaria_id' => $movimiento->partida_origen_id]
                : []),
            // Y la sede, si la cambió: sin esto el vínculo se quedaba en la
            // sede nueva después de anular el acto que lo mandó allí.
            ...(filled($movimiento->lugar_trabajo)
                ? ['lugar_trabajo' => $movimiento->lugar_trabajo_origen]
                : []),
        ]);

        $this->contratoServidorService->sincronizarPuestoDesdeVinculo($movimiento->servidor_id);
    }

    /**
     * No se anula una acción que otra posterior ya dio por supuesta.
     *
     * Revertir mira el estado de HOY del vínculo, no el de entonces: si al
     * traspaso de marzo le siguió otro en julio, deshacer el de marzo
     * devolvería al servidor al puesto de enero y borraría de hecho el de
     * julio, que sigue registrado y con su documento firmado. Igual con una
     * cesación seguida de un ingreso nuevo.
     *
     * Se anula de la última hacia atrás. Quien quiera deshacer la de marzo
     * tiene que anular antes la de julio: es más trabajo y es lo correcto,
     * porque cada acto que se deshace deja su propia constancia.
     */
    private function assertEsLaUltimaQueTocaElVinculo(MovimientoPersonal $movimiento): void
    {
        $ultima = MovimientoPersonal::where('servidor_id', $movimiento->servidor_id)
            ->whereNotNull('codigo_registro')
            ->whereIn('estado', [
                EstadoAccionPersonal::REGISTRADA->value,
                EstadoAccionPersonal::NOTIFICADA->value,
            ])
            // `fecha_registro` es una fecha sin hora, así que dos del mismo día
            // empatan; el id desempata por orden de creación.
            ->orderByDesc('fecha_registro')
            ->orderByDesc('id')
            ->get()
            ->first(fn (MovimientoPersonal $otro) => $otro->tocaElVinculo());

        if ($ultima && $ultima->id !== $movimiento->id) {
            throw new ReglaNegocioException(
                'No se puede anular esta acción: después de ella se registró '
                    ."'{$ultima->codigo_registro}', que también afecta al vínculo del "
                    .'servidor. Anule primero la más reciente.'
            );
        }
    }


    /**
     * Un ingreso ya no cierra por su cuenta el vínculo vigente del servidor.
     * Fuera del ascenso (fase 3.3), cuando alguien pasa a otro puesto se
     * registran dos acciones formales y separadas — primero la Cesación de
     * Funciones, después el Ingreso y Vinculación —, cada una con su propio
     * documento. Cerrar el contrato en silencio desde el ingreso convertía ese
     * acto en un efecto colateral sin acción de personal que lo respaldara.
     */
    private function assertSinVinculoVigente(MovimientoPersonal $movimiento): void
    {
        $servidor = Servidor::with('contratoVigente')->find($movimiento->servidor_id);

        if (!$servidor?->contratoVigente) {
            return;
        }

        // La autoridad reelegida: su período actual termina antes de que
        // empiece el nuevo, y ese día se cierra solo [TH 4; fase 4.1].
        if (AutoridadElectaService::esReeleccion($servidor->contratoVigente, $movimiento)) {
            return;
        }

        // El ganador interno: la cesación del puesto actual ya está registrada y rige
        // a más tardar el día en que rige este ingreso. El vínculo se cierra
        // antes de que este nazca (`aplicarVigentes()` aplica los cierres
        // primero), así que no hay dos vínculos a la vez.
        $cesacionPendiente = MovimientoPersonal::pendientesDeVigencia()
            ->where('servidor_id', $movimiento->servidor_id)
            ->whereDate('fecha_efectiva', '<=', $movimiento->fecha_efectiva)
            ->get()
            ->contains(fn (MovimientoPersonal $m) => $m->cierraElVinculo());

        if ($cesacionPendiente) {
            return;
        }

        throw new ReglaNegocioException(
            'El servidor mantiene un vínculo laboral vigente. Registre primero la '
                .'Cesación de Funciones del puesto actual y luego este Ingreso y Vinculación.'
        );
    }

    /**
     * La causal contra el nombramiento vigente en este momento, con las mismas
     * reglas que al crear el borrador: a qué nombramientos se aplica y, en el
     * provisional, qué supuesto la admite. Se comprobaba solo al crear, y el
     * nombramiento pudo cambiar desde entonces: el definitivo vuelve
     * permanente al provisional de prueba, y a un permanente no se le cesa por
     * no superar la prueba (hallazgo T3). Lo que crea el vínculo no tiene
     * contra qué comprobarse.
     */
    private function revalidarLaCausal(MovimientoPersonal $movimiento, ?Servidor $servidor = null): void
    {
        if (! $movimiento->tipo_movimiento->esAccionDePersonal() || $movimiento->tipo_movimiento->creaVinculo()) {
            return;
        }

        $servidor ??= Servidor::with('contratoVigente')->find($movimiento->servidor_id);

        if (! $servidor?->contratoVigente) {
            return;
        }

        MovimientoPersonalService::validarElegibilidad(
            $servidor, $movimiento->tipo_movimiento, $movimiento->subtipo_movimiento,
        );
        MovimientoPersonalService::validarCausalSegunSupuesto($servidor, $movimiento->subtipo_movimiento);
    }

    /**
     * Las cesaciones de funciones (renuncia, destitución, jubilación,
     * incapacidad, contrato finalizado) cierran el vínculo vigente al
     * registrarse. Antes de esta fase ninguna lo hacía: la acción quedaba
     * registrada pero el ContratoServidor seguía vigente.
     */
    private function cerrarVinculo(MovimientoPersonal $movimiento): void
    {
        $servidor = Servidor::with('contratoVigente')->find($movimiento->servidor_id);

        if (!$servidor?->contratoVigente) {
            throw new ReglaNegocioException(
                'El servidor no tiene un vínculo laboral vigente que cesar.'
            );
        }

        // Y otra vez el día en que rige: entre el registro y hoy el vínculo pudo
        // cambiar (hallazgo T3). Si la causal ya no vale, no se cierra.
        $this->revalidarLaCausal($movimiento, $servidor);

        $subtipo = $movimiento->subtipoEfectivo();

        $this->contratoServidorService->cerrar($servidor->contratoVigente, [
            'motivo_fin' => $subtipo->etiqueta().' — Acción de Personal #'.$movimiento->id.'.',
            'fecha_fin'  => $movimiento->fecha_efectiva?->toDateString() ?? now()->toDateString(),
            // Qué acto lo cerró, para poder reabrirlo si se anula. El texto de
            // `motivo_fin` ya lo decía, pero un texto no es algo contra lo que
            // consultar.
            'movimiento_cierre_id' => $movimiento->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function aplicarDatosVinculo(MovimientoPersonal $movimiento, array $datos): void
    {
        $campos = [
            'numero_contrato', 'remuneracion_propuesta', 'partida_presupuestaria_id',
            'puede_marcar', 'resolucion_numero', 'fecha_fin_propuesta',
        ];

        foreach ($campos as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] !== null) {
                $movimiento->{$campo} = $datos[$campo];
            }
        }
    }

    /**
     * Exclusión mutua y completitud de los datos "propuestos" antes de
     * intentar materializar nada — para fallar con un mensaje de negocio
     * claro en vez de dejar que crear()/reestructurarDesdeMovimiento()
     * truenen con un error de tipo o de BD.
     */
    private function validarDatosPropuestos(MovimientoPersonal $movimiento): void
    {
        $tipo = $movimiento->tipo_movimiento;

        if ($tipo->creaVinculo() && $tipo->modificaVinculo()) {
            throw new \LogicException(
                "El tipo_movimiento '{$tipo->value}' no puede ser creaVinculo() y modificaVinculo() a la vez."
            );
        }

        if ($tipo->creaVinculo()) {
            // Primero lo estructural: si el servidor sigue vinculado, falta un
            // acto de personal completo (la cesación), no un dato del
            // formulario. Reportarlo antes evita que el usuario complete
            // campos para toparse después con el bloqueo de fondo.
            $this->assertSinVinculoVigente($movimiento);

            if (!$movimiento->tipo_nombramiento_propuesto) {
                throw new ReglaNegocioException(
                    'No se puede registrar el ingreso sin especificar el tipo de nombramiento propuesto.'
                );
            }

            if (!$movimiento->puesto_destino_id || !$movimiento->unidad_destino_id) {
                throw new ReglaNegocioException(
                    'No se puede registrar el ingreso sin especificar puesto y unidad administrativa propuestos.'
                );
            }

            // Obligatorios para aprobar: el vínculo se materializa con estos
            // datos, no se completan después. La remuneración se pide aquí y
            // no al crear la acción porque en Código del Trabajo y Servicios
            // Profesionales se negocia en el contrato — no se deriva del
            // puesto como en el régimen LOSEP.
            $faltantes = [];

            // El número, solo si el vínculo nace de un contrato: el
            // nombramiento permanente no lo tiene (hallazgo T9), y por eso
            // tampoco la restitución de un permanente sin número.
            if ($movimiento->tipo_nombramiento_propuesto->llevaNumeroDeContrato() && blank($movimiento->numero_contrato)) {
                $faltantes[] = 'número de contrato';
            }

            if ($movimiento->remuneracion_propuesta === null) {
                $faltantes[] = 'remuneración';
            }

            if ($faltantes !== []) {
                throw new ReglaNegocioException(
                    'No se puede registrar el ingreso sin '.implode(' ni ', $faltantes).'.'
                );
            }

            $this->validarPlazoDelReemplazo($movimiento);
        }

        // Solo lo que reubica necesita puesto destino. Una comisión de
        // servicios comparte el tipo paraguas pero no mueve a nadie de puesto,
        // así que exigírselo sería falso.
        //
        // La etiqueta sale del subtipo cuando lo hay y del tipo cuando no: la
        // prestación de servicios reubica sin tener subtipo, y el mensaje decía
        // el nombre de otra cosa.
        if (($movimiento->reubicaAlServidor() || $movimiento->tipo_movimiento->asciende()
                || $movimiento->tipo_movimiento->asumeLaPrimeraAutoridad())
            && !$movimiento->puesto_destino_id
        ) {
            $etiqueta = $movimiento->subtipoEfectivo()?->etiqueta()
                ?? $movimiento->tipo_movimiento->etiqueta();

            throw new ReglaNegocioException(
                "No se puede registrar '{$etiqueta}' sin especificar el puesto propuesto."
            );
        }
    }

    /**
     * Un reemplazo no puede durar más que la ausencia que cubre.
     *
     * MovimientoPersonalService ya lo comprueba al crear la acción, pero eso no
     * alcanza: el borrador es editable y el plazo también llega en la propia
     * aprobación, así que la fecha puede alargarse después de aquella
     * comprobación. Se vuelve a verificar aquí, que es el instante en que el
     * contrato nace — si no, el suplente quedaría trabajando sobre una plaza
     * cuyo titular ya regresó.
     */
    private function validarPlazoDelReemplazo(MovimientoPersonal $movimiento): void
    {
        if (! $movimiento->cubre_movimiento_id) {
            return;
        }

        $ausencia = $movimiento->cubreMovimiento;
        $finAusencia = $ausencia?->finEfectivo()?->toDateString();

        if (! $finAusencia || ! $movimiento->fecha_fin_propuesta) {
            return;
        }

        if ($movimiento->fecha_fin_propuesta->toDateString() > $finAusencia) {
            throw new ReglaNegocioException(
                "El reemplazo no puede extenderse más allá del {$finAusencia}, "
                    .'que es cuando termina la ausencia que cubre.'
            );
        }
    }

    /**
     * Al suscribirse una acción marcada con 'requiere_dictamen_medico' se abre
     * la solicitud de ficha de salud ocupacional, salvo que ya tenga una
     * enlazada — el caso del ingreso por reclutamiento, donde el dictamen es
     * previo al movimiento y SolicitudCertificacionController lo asocia al
     * confirmar la incorporación.
     */
    private function solicitarCertificacionMedicaSiHaceFalta(MovimientoPersonal $movimiento): void
    {
        if (!$movimiento->requiere_dictamen_medico) {
            return;
        }

        if ($movimiento->solicitudCertificacion()->exists()) {
            return;
        }

        $servidor = $movimiento->servidor()->with('puesto.cargo')->first();

        if (!$servidor) {
            throw new ReglaNegocioException(
                'No se puede solicitar la certificación médica: el movimiento no tiene servidor asociado.'
            );
        }

        SolicitudCertificacionMedica::create([
            'tipo_evento'            => $movimiento->tipo_movimiento->creaVinculo() ? 'ingreso' : 'retiro',
            'origen'                 => 'expediente',
            'servidor_id'            => $servidor->id,
            'movimiento_personal_id' => $movimiento->id,
            'cedula_paciente'        => $servidor->cedula,
            'nombres_paciente'       => trim("{$servidor->nombre} {$servidor->apellido}"),
            'correo_paciente'        => $servidor->correo_personal,
            'puesto_solicitado'      => $servidor->puesto?->cargo?->nombre,
            'solicitado_por'         => auth()->id(),
            'estado'                 => 'pendiente',
            'fecha_limite'           => now()->addDays(7)->toDateString(),
            'observaciones'          => 'Generada automáticamente por la acción de personal #'.$movimiento->id.'.',
        ]);
    }

    /**
     * Una acción que exige ficha de salud ocupacional no puede registrarse sin
     * el dictamen del dispensario. Y si el servidor entra o se queda, el
     * dictamen tiene que ser de aptitud: 'no_apto' no habilita el registro, es
     * una decisión que Talento Humano debe resolver anulando o corrigiendo la
     * acción, no un trámite que el sistema pueda dar por cumplido.
     *
     * La cesación pide la ficha, no la aptitud. La evaluación de retiro deja
     * constancia de cómo sale el servidor, no de si puede seguir trabajando, y
     * quien se jubila no deja de jubilarse por no ser apto. Hasta el
     * 2026-12-02 se le pedía también, y la jubilación con ficha «no apto» no
     * se podía registrar (verificación de la tercera prueba de flujo).
     */
    private function validarDictamenMedico(MovimientoPersonal $movimiento): void
    {
        if (!$movimiento->requiere_dictamen_medico) {
            return;
        }

        $solicitud = $movimiento->solicitudCertificacion()->first();

        if (!$solicitud || $solicitud->estado !== 'completada') {
            throw new ReglaNegocioException(
                'Esta acción de personal requiere ficha de salud ocupacional: '
                    .'el dispensario médico aún no ha emitido el dictamen.'
            );
        }

        if ($movimiento->cierraElVinculo()) {
            return;
        }

        $aptitud = AptitudMedica::tryFrom((string) $solicitud->dictamen);

        if (!$aptitud?->habilitaIncorporacion()) {
            throw new ReglaNegocioException(
                'El dictamen médico no es de aptitud ('.($aptitud?->etiqueta() ?? 'sin dictamen')
                    .'): no se puede registrar esta acción de personal.'
            );
        }
    }

    /**
     * Notificar (Reglamento a la LOSEP, Art. 22; diseño, 6.4; TH 26; fase
     * 6.3a). Por el portal —si no dice otra cosa—, el documento aparece en
     * «Mis documentos laborales» y el correo sale cuando la notificación ya
     * quedó guardada; el servidor acusa recibo después. En persona, queda si
     * la recibió —y su «Recibí» es el acuse— o si se negó, con la razón y un
     * testigo.
     */
    private function aplicarNotificacion(MovimientoPersonal $movimiento, array $datos): void
    {
        $movimiento->notificado_por     = $datos['notificado_por'] ?? auth()->id();
        $movimiento->fecha_notificacion = now();

        $medio = MedioNotificacion::tryFrom((string) ($datos['notificacion_medio'] ?? '')) ?? MedioNotificacion::PORTAL;
        $movimiento->notificacion_medio = $medio;

        if ($medio === MedioNotificacion::PORTAL) {
            DB::afterCommit(fn () => app(AvisoNotificacionService::class)->enviar($movimiento->fresh()));

            return;
        }

        $resultado = ResultadoNotificacion::tryFrom((string) ($datos['notificacion_resultado'] ?? ''))
            ?? throw new ReglaNegocioException('Indique si la recibió o si se negó a recibirla.');
        $movimiento->notificacion_resultado = $resultado;

        if ($resultado === ResultadoNotificacion::RECIBIDA) {
            $movimiento->acuse_en = now();

            return;
        }

        foreach ([
            'notificacion_razon'          => 'la razón',
            'notificacion_testigo_nombre' => 'el nombre del testigo',
            'notificacion_testigo_cedula' => 'la cédula del testigo',
        ] as $campo => $que) {
            if (blank($datos[$campo] ?? null)) {
                throw new ReglaNegocioException("Si se negó a recibirla, deje constancia: indique {$que}.");
            }

            $movimiento->{$campo} = trim((string) $datos[$campo]);
        }
    }

    /**
     * Correlativo + año (ej. AP-2026-0001). lockForUpdate() reduce la
     * ventana de carrera entre solicitudes concurrentes dentro del mismo
     * año; no sustituye una secuencia dedicada, pero es suficiente para el
     * volumen de este módulo — la columna sigue siendo unique a nivel BD.
     */
    /**
     * El número del contrato, con lo demás que el registro necesita [TH N7]:
     * plazo, puesto, partida y remuneración. Que no esté ya registrado lo
     * comprueba aquí, con su nombre, y no el índice único con un error de base.
     */
    private function numeroDelRegistroDeContrato(MovimientoPersonal $movimiento): string
    {
        $faltan = array_keys(array_filter([
            'el plazo del contrato' => ! $movimiento->fecha_fin_propuesta,
            'la partida presupuestaria' => ! ($movimiento->partida_presupuestaria_id
                ?? $movimiento->puestoDestino?->partida_presupuestaria_id),
        ]));

        if ($faltan !== []) {
            throw new ReglaNegocioException('Para registrar el contrato indique '.implode(' y ', $faltan).'.');
        }

        return $this->numeroDelContrato($movimiento);
    }

    /**
     * El número del contrato es el del registro, en la serie de su instrumento:
     * el del ocasional o el del contrato civil (fase 4.2). El del contrato civil
     * no pide plazo, que se deriva del año calendario.
     */
    private function numeroDelContrato(MovimientoPersonal $movimiento): string
    {
        $numero = trim((string) $movimiento->numero_contrato);

        $repetido = MovimientoPersonal::where('instrumento', $movimiento->instrumento->value)
            ->where('codigo_registro', $numero)
            ->where('id', '!=', $movimiento->id)
            ->with('servidor:id,nombre,apellido')
            ->first();

        if ($repetido) {
            throw new ReglaNegocioException(
                "El contrato N.º {$numero} ya está registrado, a nombre de "
                    .trim(($repetido->servidor?->nombre ?? '').' '.($repetido->servidor?->apellido ?? '')).'.'
            );
        }

        return $numero;
    }

    private function generarCodigoRegistro(string $prefijo = 'AP'): string
    {
        $anio = now()->year;

        // Se toma el último código del año, no cuántos hay: contar filas
        // supone que la secuencia no tiene huecos, y basta uno para que el
        // correlativo apunte a un código ya emitido. Entonces el INSERT choca
        // contra movimientos_personal_codigo_registro_unique, la transición
        // completa se deshace —corre dentro de DB::transaction— y el conteo
        // se queda donde estaba: el siguiente intento repite el mismo código
        // duplicado y Talento Humano no vuelve a registrar una acción en todo
        // el año. El usuario, además, veía «verifique que no esté duplicando
        // datos que deben ser únicos (ej. cédula)» e iba a revisar la cédula.
        //
        // Postgres no permite FOR UPDATE junto a un agregado, así que se
        // ordena y se toma la primera fila, bloqueándola.
        $ultimo = DB::table('movimientos_personal')
            ->where('codigo_registro', 'like', "{$prefijo}-{$anio}-%")
            ->orderByDesc('codigo_registro')
            ->lockForUpdate()
            ->value('codigo_registro');

        // El sufijo va relleno a cuatro cifras, así que el mayor
        // lexicográfico es también el mayor numérico.
        $correlativo = $ultimo ? (int) substr($ultimo, -4) : 0;

        return sprintf('%s-%d-%04d', $prefijo, $anio, $correlativo + 1);
    }
}
