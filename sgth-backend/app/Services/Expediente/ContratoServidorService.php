<?php

namespace App\Services\Expediente;

use App\Contracts\Comunicacion\CredencialServiceInterface;
use App\Enums\CategoriaEventoVinculo;
use App\Enums\EstadoAccionPersonal;
use App\Enums\EstadoContrato;
use App\Enums\RegimenLaboral;
use App\Enums\SubtipoMovimientoPersonal;
use App\Enums\TipoEventoVinculo;
use App\Enums\TipoMovimientoPersonal;
use App\Enums\SupuestoProvisional;
use App\Enums\TipoNombramiento;
use App\Enums\TipoPuesto;
use App\Exceptions\ReglaNegocioException;
use App\Models\Estructura\Puesto;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\EventoVinculo;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\Expediente\LoteAccion;
use App\Models\User;
use App\Observers\PuestoObserver;
use App\Support\MensajeDeFechas;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Spatie\Activitylog\Models\Activity;

class ContratoServidorService
{
    public function __construct(private readonly CredencialServiceInterface $credenciales) {}

    /**
     * Actividad laboral del servidor: cada contrato con las acciones de
     * personal que ocurrieron sobre él.
     *
     * El contrato es el instrumento legal; las acciones son hechos sobre ese
     * instrumento. Un traspaso o una sanción no crean un vínculo nuevo, así
     * que se muestran anidados bajo el contrato al que pertenecen en vez de
     * como filas sueltas.
     *
     * Ingreso y cesación quedan fuera del anidado: son el inicio y el fin del
     * propio contrato, ya visibles en la fila padre.
     */
    public function actividadLaboral(int $servidorId, ?string $fecha = null): array
    {
        $fecha = $fecha ?? now()->toDateString();

        $contratos = ContratoServidor::where('servidor_id', $servidorId)
            ->with([
                'unidadAdministrativa:id,nombre',
                'puesto.cargo:id,nombre',
                // La partida que paga es la del contrato; la del puesto solo
                // respalda a los vínculos anteriores a esa columna.
                'partidaPresupuestaria:id,codigo',
                'puesto.partidaPresupuestaria:id,codigo',
                'cubreMovimiento:id,servidor_id,tipo_movimiento,subtipo_movimiento,fecha_fin',
                'cubreMovimiento.servidor:id,nombre,apellido',
            ])
            ->orderByDesc('fecha_inicio')
            ->get();

        $acciones = MovimientoPersonal::where('servidor_id', $servidorId)
            ->whereIn('estado', [
                EstadoAccionPersonal::REGISTRADA->value,
                EstadoAccionPersonal::NOTIFICADA->value,
            ])
            ->whereNotIn('tipo_movimiento', [
                TipoMovimientoPersonal::INGRESO->value,
                TipoMovimientoPersonal::CESACION_FUNCIONES->value,
            ])
            ->with(['unidadOrigen:id,nombre', 'unidadDestino:id,nombre', 'puestoOrigen.cargo:id,nombre', 'puestoDestino.cargo:id,nombre', 'reintegro'])
            // Ascendente aquí: es la secuencia de lo que le fue pasando al
            // vínculo. El id desempata las del mismo día para que el relato no
            // cambie de orden entre recargas.
            ->orderBy('fecha_efectiva')
            ->orderBy('id')
            ->get();

        $eventos = EventoVinculo::where('servidor_id', $servidorId)
            ->with('registradoPor:id,email,servidor_id', 'registradoPor.servidor:id,nombre,apellido')
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        $cambios = $this->cambiosAuditados($contratos->pluck('id')->all());

        return $contratos->map(function (ContratoServidor $contrato) use ($acciones, $eventos, $cambios, $fecha) {
            $delContrato = $acciones->filter(
                fn (MovimientoPersonal $m) => $this->ocurreDurante($m->fecha_efectiva?->toDateString(), $contrato)
            )->values();

            // El evento que nombra su contrato va con ese; el que no —la
            // constancia de una subrogación, que es del subrogante y no de un
            // contrato— va con el que estaba vigente ese día.
            $novedades = $eventos->filter(
                fn (EventoVinculo $e) => $e->contrato_servidor_id !== null
                    ? $e->contrato_servidor_id === $contrato->id
                    : $this->ocurreDurante($e->fecha?->toDateString(), $contrato)
            )->values();

            $ausencia = $delContrato->first(
                fn (MovimientoPersonal $m) => $m->esAusenciaTemporal() && $this->vigenteEn($m, $fecha)
            );

            return [
                'contrato'  => $contrato,
                'acciones'  => $delContrato->map(fn (MovimientoPersonal $m) => [
                    'id'                 => $m->id,
                    'tipo_movimiento'    => $m->tipo_movimiento?->value,
                    'subtipo_movimiento' => $m->subtipo_movimiento?->value,
                    'clase'              => $m->clase?->value,
                    // La causal cuando la hay, y si no, el nombre de la clase:
                    // el mismo que se ve en la bandeja y en el documento.
                    'etiqueta'           => $m->causal()?->etiqueta() ?? $m->etiqueta(),
                    'codigo_registro'    => $m->codigo_registro,
                    'fecha_efectiva'     => $m->fecha_efectiva?->toDateString(),
                    'fecha_inicio'       => $m->fecha_inicio?->toDateString(),
                    'fecha_fin'          => $m->fecha_fin?->toDateString(),
                    'descripcion'        => $m->descripcion,
                    'unidad_origen'      => $m->unidadOrigen?->nombre,
                    'unidad_destino'     => $m->unidadDestino?->nombre,
                    'puesto_origen'      => $m->puestoOrigen?->cargo?->nombre,
                    'puesto_destino'     => $m->puestoDestino?->cargo?->nombre,
                ])->all(),
                // La bitácora: lo que le pasó al vínculo sin ser un acto. Va
                // aparte de las acciones para que nadie la tome por una.
                'novedades' => $novedades->map(fn (EventoVinculo $e) => [
                    'id'                     => $e->id,
                    'tipo'                   => $e->tipo->value,
                    'etiqueta'               => $e->tipo->etiqueta(),
                    'fecha'                  => $e->fecha?->toDateString(),
                    'descripcion'            => $e->descripcion,
                    'movimiento_personal_id' => $e->movimiento_personal_id,
                    'registrado_por'         => $e->registradoPor ? $this->nombreDelUsuario($e->registradoPor) : null,
                ])->all(),
                // Situación derivada, no almacenada: se calcula de las acciones
                // vigentes hoy. Así nunca queda desincronizada cuando el
                // período vence — no hace falta una tarea que la apague.
                'situacion' => $ausencia ? [
                    'etiqueta' => $ausencia->etiquetaAusencia(),
                    'desde'    => $ausencia->fecha_inicio?->toDateString(),
                    'hasta'    => $ausencia->fecha_fin?->toDateString(),
                ] : null,
                // Por qué existe este contrato, cuando existe para cubrir a
                // alguien: sin esto, el expediente del suplente no explica de
                // dónde salió su vínculo sobre una plaza ya ocupada.
                'reemplaza_a' => $contrato->cubreMovimiento ? [
                    'movimiento_id' => $contrato->cubreMovimiento->id,
                    'servidor'      => trim(
                        ($contrato->cubreMovimiento->servidor?->apellido ?? '').' '
                            .($contrato->cubreMovimiento->servidor?->nombre ?? '')
                    ),
                    'etiqueta'      => $contrato->cubreMovimiento->etiquetaAusencia(),
                    'hasta'         => $contrato->cubreMovimiento->fecha_fin?->toDateString(),
                ] : null,
                'cambios' => $cambios->get($contrato->id, collect())->all(),
            ];
        })->all();
    }

    /**
     * Lo que le pasó al contrato fuera de las acciones de personal.
     *
     * Reprogramar el plazo exige un motivo escrito, se guarda con la fecha
     * anterior, la nueva y quién lo hizo — y hasta ahora nadie podía leerlo:
     * no hay pantalla ni endpoint que exponga el registro de auditoría. El
     * motivo obligatorio era una formalidad que se cobraba y no se usaba.
     *
     * Va acotado a ContratoServidor a propósito. Las acciones de personal ya
     * se ven en su propio drawer, y la sincronización de datos laborales del
     * servidor es un efecto colateral interno: incluirlos convertiría esto en
     * ruido que entierra lo único que trae una explicación humana.
     *
     * @param  list<int>  $contratoIds
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, array>>
     */
    private function cambiosAuditados(array $contratoIds): Collection
    {
        if ($contratoIds === []) {
            return collect();
        }

        return Activity::where('subject_type', ContratoServidor::class)
            ->whereIn('subject_id', $contratoIds)
            ->with('causer:id,email,servidor_id', 'causer.servidor:id,nombre,apellido')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Activity $a) => [
                'id'          => $a->id,
                'descripcion' => $a->description,
                'fecha'       => $a->created_at?->toDateTimeString(),
                'por'         => $this->nombreDelCausante($a),
                'contrato_id' => $a->subject_id,
                // Solo las reprogramaciones traen estos tres; el resto los deja
                // en null y la UI muestra únicamente la línea de la acción.
                'fecha_fin_anterior' => $a->properties['fecha_fin_anterior'] ?? null,
                'fecha_fin_nueva'    => $a->properties['fecha_fin_nueva'] ?? null,
                'motivo'             => $a->properties['motivo'] ?? null,
            ])
            ->groupBy('contrato_id');
    }

    /** El nombre del servidor detrás del usuario; su correo si no lo tiene. */
    private function nombreDelCausante(Activity $actividad): ?string
    {
        $usuario = $actividad->causer;

        return $usuario instanceof User ? $this->nombreDelUsuario($usuario) : null;
    }

    private function nombreDelUsuario(User $usuario): string
    {
        $servidor = $usuario->servidor ?? null;

        if ($servidor) {
            return trim(($servidor->apellido ?? '').' '.($servidor->nombre ?? '')) ?: $usuario->email;
        }

        return $usuario->email;
    }

    /** Una acción pertenece al contrato cuyo período contiene su fecha efectiva. */
    private function ocurreDurante(?string $fecha, ContratoServidor $contrato): bool
    {
        if (! $fecha || ! $contrato->fecha_inicio) {
            return false;
        }

        if ($fecha < $contrato->fecha_inicio->toDateString()) {
            return false;
        }

        return ! $contrato->fecha_fin || $fecha <= $contrato->fecha_fin->toDateString();
    }

    private function vigenteEn(MovimientoPersonal $movimiento, string $fecha): bool
    {
        $inicio = $movimiento->fecha_inicio?->toDateString();

        if (! $inicio || $inicio > $fecha) {
            return false;
        }

        // La que cerró un reintegro termina el día anterior al regreso.
        $fin = $movimiento->finEfectivo()?->toDateString();

        return ! $fin || $fin >= $fecha;
    }

    /**
     * @param  ?MovimientoPersonal  $movimientoOrigen  Cuando este contrato
     *   materializa un MovimientoPersonal ya formal (ingreso vía
     *   creaVinculo(), traslado/ascenso/etc. vía modificaVinculo()), se
     *   pasa aquí para que sincronizarRegimenServidor() no anote nada más —
     *   ese movimiento ya es la constancia legal de mayor jerarquía. Si es
     *   null (alta de contrato "suelta", sin acto formal previo), se anota
     *   en la bitácora del vínculo que el contrato nació sin acción.
     */
    public function crear(int $servidorId, array $data, ?MovimientoPersonal $movimientoOrigen = null)
    {
        $data['servidor_id'] = $servidorId;

        $estadoNuevo = $data['estado'] ?? 'vigente';
        $estadoNuevoVal = $estadoNuevo instanceof \App\Enums\EstadoContrato ? $estadoNuevo->value : (string)$estadoNuevo;
        if ($estadoNuevoVal === 'vigente' && !empty($data['puesto_id']) && !empty($data['tipo_nombramiento'])) {
            $this->validarVacante(
                (int) $data['puesto_id'],
                $this->valorTipoNombramiento($data['tipo_nombramiento']),
                null,
                isset($data['cubre_movimiento_id']) ? (int) $data['cubre_movimiento_id'] : null,
                // El ingreso que se está materializando ya contaba como plaza
                // reservada mientras esperaba su fecha: no compite consigo.
                $movimientoOrigen?->id,
            );
        }

        $data['fecha_fin'] = $this->resolverFechaFin($data);
        $this->validarPlazo($data);
        $data['puede_marcar'] = $this->resolverPuedeMarcar($data);

        // De qué acción nació este vínculo. Sin esto, anular el ingreso que lo
        // creó no tendría forma de saber qué contrato deshacer.
        if ($movimientoOrigen !== null) {
            $data['movimiento_origen_id'] ??= $movimientoOrigen->id;
        }

        if (isset($data['archivo_contrato'])
            && $data['archivo_contrato'] instanceof UploadedFile) {
            $data['documento_ruta'] = $data['archivo_contrato']
                ->store('expediente/contratos', 'local');
            unset($data['archivo_contrato']);
        }

        $contrato = ContratoServidor::create($data);

        // Sincronizar régimen laboral en el servidor si es vigente
        $estado = $data['estado'] ?? $contrato->estado;
        $estadoVal = $estado instanceof \App\Enums\EstadoContrato ? $estado->value : (string)$estado;
        if ($estadoVal === 'vigente') {
            $this->sincronizarRegimenServidor($servidorId, $data, $movimientoOrigen, $contrato);
        }

        return $contrato->load(['puesto.cargo', 'unidadAdministrativa']);
    }

    /**
     * Cierra un contrato vigente. Un vínculo nunca se edita para cambiar de
     * modalidad: se cierra este (fecha_fin + motivo_fin obligatorio) y se
     * crea uno nuevo con crear(). No permite reabrir ni volver a cerrar un
     * contrato que ya no está vigente.
     */
    public function cerrar(ContratoServidor $contrato, array $data): ContratoServidor
    {
        $estadoActual = $contrato->estado instanceof EstadoContrato
            ? $contrato->estado->value
            : (string) $contrato->estado;

        if ($estadoActual !== EstadoContrato::VIGENTE->value) {
            throw new ReglaNegocioException('Solo se puede cerrar un contrato vigente.');
        }

        $fechaFin = $data['fecha_fin'] ?? now()->toDateString();

        if (strtotime($fechaFin) < strtotime((string) $contrato->fecha_inicio)) {
            throw new ReglaNegocioException(MensajeDeFechas::finAntesDelInicio(
                'el contrato',
                Carbon::parse($contrato->fecha_inicio),
                Carbon::parse($fechaFin),
            ));
        }

        $contrato->update([
            'estado'     => EstadoContrato::TERMINADO,
            'fecha_fin'  => $fechaFin,
            'motivo_fin' => $data['motivo_fin'],
            // Qué acción lo cerró, para poder reabrirlo si se anula. Va aquí y
            // no solo dentro del texto de `motivo_fin` —«Renuncia — Acción de
            // Personal #47.»—, que no es algo contra lo que consultar.
            'movimiento_cierre_id' => $data['movimiento_cierre_id'] ?? null,
        ]);

        // Sin esto el cesado conservaba puesto, unidad y `estado = true`: el
        // contrato decía una cosa y la ficha otra.
        $this->sincronizarPuestoDesdeVinculo($contrato->servidor_id);

        return $contrato->fresh(['puesto.cargo', 'unidadAdministrativa']);
    }

    /**
     * Deshace un cierre: el contrato vuelve a estar vigente, sin fecha de fin
     * ni motivo.
     *
     * La única razón legítima para esto es que se anule la acción de personal
     * que lo cerró — el acto que la respaldaba dejó de existir, así que su
     * efecto tampoco puede quedar en pie. No es «reabrir un vínculo»: el
     * vínculo nunca se interrumpió, se había anotado un cierre que no debía
     * estar. Por eso no es una operación que la UI ofrezca por su cuenta y
     * solo la llama MovimientoPersonalStateService al anular.
     */
    /**
     * El plazo que tenía el contrato justo antes de que lo cerraran.
     *
     * `cerrar()` sobreescribe `fecha_fin` con la fecha de la cesación, así que
     * el plazo ya no está en la fila. Hasta el 2026-10-03 se recuperaba de la
     * acción de ingreso, y eso perdía cualquier prórroga posterior: un
     * contrato prorrogado al 30/06/2027 volvía al 31/12/2026 al anular su
     * cesación, sin que nadie lo notara.
     *
     * Por orden:
     * 1. lo que el cierre dejó anotado en la bitácora (`fecha_fin_previa`,
     *    desde el 2026-10-03; `null` es un plazo indefinido, no un vacío);
     * 2. para cierres anteriores, la última reprogramación registrada;
     * 3. el plazo pactado en el ingreso;
     * 4. si es de carga inicial y no tiene acción, se deriva como al darlo de
     *    alta: null para los indefinidos, fin de año para Servicios
     *    Profesionales.
     */
    private function plazoAntesDelCierre(ContratoServidor $contrato): ?string
    {
        $bitacora = Activity::where('subject_type', ContratoServidor::class)
            ->where('subject_id', $contrato->id)
            ->orderByDesc('id');

        $cierre = (clone $bitacora)->where('description', 'Contrato cerrado')->first();
        if ($cierre && $cierre->properties->has('fecha_fin_previa')) {
            return $cierre->properties->get('fecha_fin_previa');
        }

        $reprogramacion = (clone $bitacora)
            ->where('description', 'Plazo del contrato reprogramado')
            ->first();
        if ($reprogramacion) {
            return $reprogramacion->properties->get('fecha_fin_nueva');
        }

        return $contrato->movimientoOrigen?->fecha_fin_propuesta?->toDateString()
            ?? $this->resolverFechaFin([
                'tipo_nombramiento' => $contrato->tipo_nombramiento,
                'fecha_inicio'      => $contrato->fecha_inicio?->toDateString(),
            ]);
    }

    public function reabrirPorAnulacion(ContratoServidor $contrato): ContratoServidor
    {
        $contrato->update([
            'estado'               => EstadoContrato::VIGENTE,
            'fecha_fin'            => $this->plazoAntesDelCierre($contrato),
            'motivo_fin'           => null,
            'movimiento_cierre_id' => null,
        ]);

        $this->sincronizarPuestoDesdeVinculo($contrato->servidor_id);

        return $contrato->fresh(['puesto.cargo', 'unidadAdministrativa']);
    }

    /**
     * Los contratos de Servicios Profesionales duran un año calendario, o lo
     * que reste de él si se contrata a mitad de año: contratado en julio,
     * termina igualmente el 31 de diciembre (regla de Talento Humano). Se
     * deriva aquí para que el vencimiento exista desde el alta y la tarea que
     * detecta contratos vencidos tenga contra qué comparar.
     *
     * Una fecha_fin explícita gana: si Talento Humano la fija, se respeta.
     */
    private function resolverFechaFin(array $data): ?string
    {
        if (!empty($data['fecha_fin'])) {
            return $data['fecha_fin'] instanceof \DateTimeInterface
                ? $data['fecha_fin']->format('Y-m-d')
                : (string) $data['fecha_fin'];
        }

        $tipo = isset($data['tipo_nombramiento'])
            ? $this->valorTipoNombramiento($data['tipo_nombramiento'])
            : null;

        if ($tipo !== TipoNombramiento::SERVICIOS_PROFESIONALES->value || empty($data['fecha_inicio'])) {
            return $data['fecha_fin'] ?? null;
        }

        $inicio = $data['fecha_inicio'] instanceof \DateTimeInterface
            ? $data['fecha_inicio']
            : new \DateTimeImmutable((string) $data['fecha_inicio']);

        return $inicio->format('Y').'-12-31';
    }

    /**
     * Reprograma el plazo de un vínculo vigente: una prórroga, o la corrección
     * de una fecha mal digitada al darlo de alta.
     *
     * Es lo único editable de un contrato ya creado. No cambia la modalidad ni
     * el puesto —eso exige cerrar el vínculo y crear otro bajo una acción de
     * personal— y no toca contratos terminados, cuya fecha de fin ya es un
     * hecho histórico.
     */
    public function reprogramarPlazo(ContratoServidor $contrato, array $datos): ContratoServidor
    {
        $estado = $contrato->estado instanceof EstadoContrato
            ? $contrato->estado->value
            : (string) $contrato->estado;

        if ($estado !== EstadoContrato::VIGENTE->value) {
            throw new ReglaNegocioException(
                'Solo se puede reprogramar el plazo de un contrato vigente.'
            );
        }

        // El del contrato civil lo cambia una adenda firmada por las partes, que
        // se registra con su número (fase 4.2).
        if ($contrato->tipo_nombramiento === TipoNombramiento::SERVICIOS_PROFESIONALES) {
            throw new ReglaNegocioException(
                'El plazo de un contrato de Servicios Profesionales se cambia con una adenda firmada por las partes: '
                    .'regístrela desde «Nueva acción de personal».'
            );
        }

        $nuevaFechaFin = $datos['fecha_fin'] ?? null;

        $this->validarPlazo([
            'tipo_nombramiento'   => $contrato->tipo_nombramiento,
            'fecha_inicio'        => $contrato->fecha_inicio?->toDateString(),
            'fecha_fin'           => $nuevaFechaFin,
            'cubre_movimiento_id' => $contrato->cubre_movimiento_id,
        ]);

        $this->assertSinCesacionPendiente($contrato);

        $anterior = optional($contrato->fecha_fin)->toDateString();

        $contrato->update(['fecha_fin' => $nuevaFechaFin]);

        // La credencial vence con el contrato: se prorroga con él.
        $this->credenciales->sincronizar($contrato->servidor_id);

        activity()
            ->performedOn($contrato)
            ->withProperties([
                'fecha_fin_anterior' => $anterior,
                'fecha_fin_nueva'    => $nuevaFechaFin,
                'motivo'             => $datos['motivo'],
            ])
            ->event('updated')
            ->log('Plazo del contrato reprogramado');

        return $contrato->fresh(['puesto.cargo', 'unidadAdministrativa']);
    }

    /**
     * Las reglas del plazo de un vínculo, en un solo sitio: al crearlo y al
     * reprogramarlo. Hasta el 2026-10-03 cada camino tenía las suyas y por
     * los huecos pasaba:
     *
     * - un término anterior al inicio, al aprobar el ingreso;
     * - un ocasional sin término, al ingresar o al reprogramar;
     * - un reemplazo prorrogado más allá de la ausencia que cubre —o dejado
     *   sin plazo—, con el titular ya de vuelta sobre la misma plaza.
     *
     * @param  array<string, mixed>  $datos  tipo_nombramiento, fecha_inicio,
     *   fecha_fin y, si cubre a alguien, cubre_movimiento_id.
     */
    private function validarPlazo(array $datos): void
    {
        $fin    = $datos['fecha_fin'] ?? null;
        $inicio = $datos['fecha_inicio'] ?? null;

        if ($fin && $inicio && $fin < $inicio) {
            throw new ReglaNegocioException(MensajeDeFechas::finAntesDelInicio(
                'el contrato',
                Carbon::parse($inicio),
                Carbon::parse($fin),
            ));
        }

        $nombramiento = TipoNombramiento::tryFrom($this->valorTipoNombramiento($datos['tipo_nombramiento'] ?? ''));
        if (! $fin && $nombramiento?->exigePlazo()) {
            throw new ReglaNegocioException(
                "Un vínculo «{$nombramiento->etiqueta()}» no puede quedarse sin fecha de vencimiento."
            );
        }

        $ausencia = ! empty($datos['cubre_movimiento_id'])
            ? MovimientoPersonal::find($datos['cubre_movimiento_id'])
            : null;

        if ($ausencia?->esAusenciaDeJefatura()) {
            throw new ReglaNegocioException(
                'La ausencia de una jefatura se cubre con subrogación o encargo, no con un reemplazo '
                    .'contratado (TH 19).'
            );
        }
        $finAusencia = $ausencia?->finEfectivo()?->toDateString();
        if ($finAusencia && (! $fin || $fin > $finAusencia)) {
            throw new ReglaNegocioException(
                "El reemplazo no puede extenderse más allá del {$finAusencia}, "
                    .'que es cuando termina la ausencia que cubre.'
            );
        }
    }

    /**
     * Si el vencimiento anterior ya generó una cesación que sigue en pie,
     * moverlo la dejaría apuntando a una fecha que ya no existe. Talento
     * Humano debe decidir primero qué hacer con esa acción.
     *
     * La del ocasional es el fin del plazo (fase 2.1), y hasta la fase 4.2 no
     * se miraba: su plazo se movía con la cesación del vencimiento en trámite.
     */
    private function assertSinCesacionPendiente(ContratoServidor $contrato, string $para = 'reprogramar el plazo'): void
    {
        if (!$contrato->fecha_fin) {
            return;
        }

        $pendiente = MovimientoPersonal::where('servidor_id', $contrato->servidor_id)
            ->where('tipo_movimiento', TipoMovimientoPersonal::CESACION_FUNCIONES->value)
            ->whereIn('subtipo_movimiento', [
                SubtipoMovimientoPersonal::CONTRATO_FINALIZADO->value,
                SubtipoMovimientoPersonal::FIN_DEL_PLAZO->value,
            ])
            ->where('estado', '!=', EstadoAccionPersonal::ANULADA->value)
            ->whereDate('fecha_efectiva', $contrato->fecha_fin->toDateString())
            ->exists();

        if ($pendiente) {
            throw new ReglaNegocioException(
                'Ya existe una Cesación de Funciones generada para el vencimiento actual. '
                    ."Anúlela antes de {$para}."
            );
        }
    }

    /**
     * Decide si el contrato habilita la marcación biométrica.
     *
     * Esta es la segunda puerta al mismo dato: la acción de personal ya lo
     * resuelve en `MovimientoPersonalService::resolverPuedeMarcar()`, pero
     * `POST servidores/{id}/contratos` llega aquí sin pasar por ahí. Como
     * `contratos_servidor.puede_marcar` tiene `DEFAULT true`, omitir el campo
     * activaba la marcación de un contrato de servicios profesionales — que no
     * tiene jornada — y el observer la copiaba al servidor.
     *
     * Para las modalidades que no marcan nunca se fuerza a falso aunque el
     * cliente mande lo contrario: es una restricción, no un valor sugerido.
     * Los obreros del Código del Trabajo siguen siendo editables, que entre
     * ellos unos marcan y otros no.
     */
    private function resolverPuedeMarcar(array $data): bool
    {
        $nombramiento = TipoNombramiento::tryFrom(
            $this->valorTipoNombramiento($data['tipo_nombramiento'] ?? '')
        );

        if ($nombramiento !== null && ! $nombramiento->admiteMarcacion()) {
            return false;
        }

        if (array_key_exists('puede_marcar', $data) && $data['puede_marcar'] !== null) {
            return (bool) $data['puede_marcar'];
        }

        // Sin valor explícito manda la modalidad, no el DEFAULT de la columna.
        return $nombramiento?->puedeMarcarPorDefecto() ?? true;
    }

    private function valorTipoNombramiento(mixed $tipoNombramiento): string
    {
        return $tipoNombramiento instanceof \UnitEnum
            ? $tipoNombramiento->value
            : (string) $tipoNombramiento;
    }

    /**
     * Impide asignar un servidor a un puesto sin plazas disponibles.
     *
     * Qué modalidades consumen plaza lo decide `TipoNombramiento::ocupaPlaza()`:
     * servicios profesionales y ocasionales quedan fuera tanto de esta
     * validación como del conteo de ocupadas. Se asignan al puesto igual —para
     * funciones, EPP y ficha médica—, pero el puesto sigue vacante.
     *
     * Los reemplazos tampoco consumen plaza, en ninguno de los dos sentidos:
     * ni el que se está creando ($cubreMovimientoId) ni los ya existentes,
     * que se descuentan del conteo. La plaza sigue siendo del titular en
     * comisión o licencia — su contrato continúa vigente y es el que la
     * ocupa. Contarlas dos veces dejaría el puesto bloqueado justo cuando
     * Talento Humano necesita cubrir el hueco.
     *
     * Antes que nada, que la modalidad quepa en el tipo de puesto (P9): este
     * es el paso común del contrato directo, de las acciones de personal —
     * también las que rigen después—, de los obreros y de las restituciones.
     */
    public function validarVacante(
        int $puestoId,
        string $tipoNombramiento,
        ?int $exceptoContratoId = null,
        ?int $cubreMovimientoId = null,
        ?int $exceptoMovimientoId = null
    ): void {
        $puesto = Puesto::with('cargo:id,nombre')->findOrFail($puestoId);
        $modalidad = TipoNombramiento::from($tipoNombramiento);

        $this->validarTipoDePuesto($puesto, $modalidad, $cubreMovimientoId !== null);

        if (! $modalidad->ocupaPlaza()) {
            return;
        }

        if ($cubreMovimientoId !== null) {
            return;
        }

        // Con el ascendido en prueba que lo dejó: se le reserva (fase 3.3).
        $ocupadas = ContratoServidor::queOcupanPlazaDe($puestoId)
            ->when($exceptoContratoId, fn ($q) => $q->where('id', '!=', $exceptoContratoId))
            ->count();

        // Un ingreso registrado que rige más tarde todavía no tiene contrato,
        // pero la plaza ya es suya (fase 1.6): sin contarlo, otro ingreso podía
        // ocuparla mientras tanto, y el primero fallaba el día en que regía.
        $ocupadas += MovimientoPersonal::pendientesDeVigencia()
            ->where('puesto_destino_id', $puestoId)
            ->whereNull('cubre_movimiento_id')
            ->when($exceptoMovimientoId, fn ($q) => $q->where('id', '!=', $exceptoMovimientoId))
            ->get(['id', 'tipo_movimiento', 'tipo_nombramiento_propuesto'])
            ->filter(fn (MovimientoPersonal $m) => ($m->tipo_movimiento->creaVinculo()
                && (bool) $m->tipo_nombramiento_propuesto?->ocupaPlaza())
                // El ascenso que espera su fecha también tiene ya su plaza.
                || $m->tipo_movimiento->asciende())
            ->count();

        if ($ocupadas >= $puesto->plazas) {
            throw new ReglaNegocioException(
                'El puesto seleccionado no tiene plazas disponibles.'
            );
        }
    }

    /**
     * La modalidad tiene que caber en el tipo de puesto (P9 del diseño del
     * Manual de Puestos; `TipoNombramiento::admitePuesto()`). El reemplazo de
     * un servidor ausente entra al puesto del titular aunque sea de plantilla
     * [TH D13].
     */
    public function validarTipoDePuesto(Puesto $puesto, TipoNombramiento $modalidad, bool $esReemplazo = false): void
    {
        $tipo = $puesto->tipo ?? TipoPuesto::PLANTILLA;
        $cual = $puesto->cargo?->nombre ? "«{$puesto->cargo->nombre}»" : 'elegido';

        if (! $modalidad->admitePuesto($tipo, $esReemplazo)) {
            throw new ReglaNegocioException($tipo === TipoPuesto::CONTRATO
                ? "El puesto {$cual} es de contrato: no tiene plazas, y un vínculo «{$modalidad->etiqueta()}» ocupa una. "
                    .'Elija un puesto de plantilla.'
                : "El puesto {$cual} es de plantilla, y un vínculo «{$modalidad->etiqueta()}» va en un puesto de contrato. "
                    .'Solo entra a uno de plantilla si reemplaza a un servidor ausente.');
        }

        $this->validarRegimenDelPuesto($puesto, $modalidad, $esReemplazo, $cual);
    }

    /**
     * Y que caiga en el régimen que le toca.
     *
     * El puesto dice bajo qué marco legal existe en el distributivo, y el
     * nombramiento bajo cuál se vincula la persona. No se comparaban en ningún
     * punto del flujo: un servidor LOSEP podía quedar guardado en un puesto de
     * obreros y un obrero en uno de la LOSEP, al crear el vínculo y al moverlo
     * (hallazgo H13). La regla existía escrita en una sola pantalla —el cambio
     * de ocupación del obrero, que filtra «del catálogo de obreros»— y en
     * ninguna otra.
     */
    private function validarRegimenDelPuesto(
        Puesto $puesto,
        TipoNombramiento $modalidad,
        bool $esReemplazo,
        string $cual,
    ): void {
        $regimen = RegimenLaboral::tryFrom((string) $puesto->regimen_laboral) ?? RegimenLaboral::LOSEP;

        if ($modalidad->admiteRegimenDePuesto($regimen, $esReemplazo)) {
            return;
        }

        throw new ReglaNegocioException($regimen === RegimenLaboral::CODIGO_TRABAJO
            ? "El puesto {$cual} es del catálogo de obreros (Código del Trabajo), y un vínculo "
                ."«{$modalidad->etiqueta()}» se rige por la LOSEP. Elija un puesto de la LOSEP."
            : "El puesto {$cual} se rige por la LOSEP, y un vínculo «{$modalidad->etiqueta()}» va en un puesto "
                .'del catálogo de obreros. Elija uno del Código del Trabajo.');
    }

    /**
     * Sincroniza los campos derivados de la carrera del servidor a partir
     * del contrato vigente (tipo_nombramiento, regimen_laboral, fechas de
     * ingreso/nombramiento). puesto_id/unidad_administrativa_id ya NO se
     * escriben aquí — esa es responsabilidad exclusiva de
     * sincronizarPuestoDesdeVinculo().
     *
     * Si $movimientoOrigen es null (alta de contrato sin acto formal
     * previo), lo anota en la bitácora del vínculo, para que el expediente
     * diga de dónde salió ese contrato. Si no es null, ese movimiento (ya
     * registrado o en camino a registrarse) es la constancia — no se duplica.
     *
     * Hasta la fase 1.2 del rediseño esa anotación era un MovimientoPersonal
     * de tipo 'novedad_contrato', que salía en el historial de acciones como
     * si fuera un acto.
     */
    private function sincronizarRegimenServidor(
        int $servidorId,
        array $data,
        ?MovimientoPersonal $movimientoOrigen = null,
        ?ContratoServidor $contrato = null
    ): void {
        $tipoNombramiento = $data['tipo_nombramiento'] ?? null;
        if (!$tipoNombramiento) return;

        $tipoNombramientoEnum = $tipoNombramiento instanceof TipoNombramiento
            ? $tipoNombramiento
            : TipoNombramiento::from((string) $tipoNombramiento);

        $regimen = match ($tipoNombramientoEnum) {
            // Hasta el 2026-08-29 los servicios profesionales caían aquí, en el
            // cajón de «lo que no es LOSEP». Ahora tienen su propio régimen:
            // es un contrato civil, no una relación laboral.
            TipoNombramiento::SERVICIOS_PROFESIONALES => 'servicios_profesionales',
            TipoNombramiento::CODIGO_TRABAJO => 'codigo_trabajo',
            default => 'losep',
        };

        $update = [
            'regimen_laboral'   => $regimen,
            'tipo_nombramiento' => $tipoNombramientoEnum->value,
        ];

        // Fecha de nombramiento oficial solo aplica a Nombramiento Permanente.
        $update['fecha_nombramiento'] =
            $tipoNombramientoEnum === TipoNombramiento::PERMANENTE
                ? ($data['fecha_inicio'] ?? null)
                : null;

        DB::transaction(function () use ($servidorId, $data, $update, $tipoNombramientoEnum, $movimientoOrigen, $contrato) {
            if ($movimientoOrigen === null) {
                $servidorActual = Servidor::findOrFail($servidorId);

                // Bitácora de un hecho ya consumado —el contrato existe—, no un
                // acto que alguien deba aprobar.
                EventoVinculo::create([
                    'servidor_id'          => $servidorId,
                    'contrato_servidor_id' => $contrato?->id,
                    'tipo'                 => TipoEventoVinculo::CONTRATO_REGISTRADO,
                    'fecha'                => $data['fecha_inicio'] ?? now()->toDateString(),
                    'descripcion'          => "Contrato registrado sin acción de personal: {$tipoNombramientoEnum->etiqueta()}.",
                    'datos'                => [
                        'categoria'         => CategoriaEventoVinculo::paraTipoNombramiento($tipoNombramientoEnum)->value,
                        'unidad_origen_id'  => $servidorActual->unidad_administrativa_id,
                        'unidad_destino_id' => $data['unidad_administrativa_id'] ?? $servidorActual->unidad_administrativa_id,
                        'puesto_origen_id'  => $servidorActual->puesto_id,
                        'puesto_destino_id' => $data['puesto_id'] ?? $servidorActual->puesto_id,
                    ],
                    'registrado_por'       => auth()->id(),
                ]);
            }

            // Update de instancia, no mass-update: para que dispare los
            // eventos de modelo (ServidorObserver) de los que depende la
            // auditoría de este método — el hallazgo crítico original.
            $servidor = Servidor::findOrFail($servidorId);

            // La antigüedad sale de la historia de vínculos, con este ya dentro
            // (diseño, 8.3). Hasta la fase 1.5 cada contrato nuevo la pisaba con
            // su fecha de inicio, y una cesación seguida de un ingreso la
            // reiniciaba.
            $update['fecha_ingreso_institucion'] = $servidor->inicioDelServicioContinuo()
                ?? ($data['fecha_inicio'] ?? null);

            $servidor->update($update);

            // También devuelve `estado = true` a quien reingresa: lo deriva del
            // vínculo, como el puesto. Antes era un caso aparte aquí.

            $this->sincronizarPuestoDesdeVinculo($servidorId);
        });
    }

    /**
     * Única vía permitida para escribir Servidor.puesto_id,
     * Servidor.unidad_administrativa_id y Servidor.estado. Deriva los tres
     * siempre del ContratoServidor vigente — nunca de un payload suelto. Si no
     * hay vínculo vigente, deja puesto y unidad en null y al servidor inactivo.
     *
     * `estado` entró aquí en la fase 1.5 (diseño, 8.3): significa «tiene un
     * vínculo vigente». Hasta entonces nadie lo ponía en false, y un cesado
     * seguía en la nómina y en la generación de vacaciones, que lo consultan.
     */
    public function sincronizarPuestoDesdeVinculo(int $servidorId): void
    {
        $servidor = Servidor::with('contratoVigente')->findOrFail($servidorId);
        $vigente = $servidor->contratoVigente;

        $servidor->update([
            'puesto_id'                => $vigente?->puesto_id,
            'unidad_administrativa_id' => $vigente?->unidad_administrativa_id,
            'estado'                   => $vigente !== null,
        ]);

        // La credencial sigue al vínculo (Comunicación Social, 6.3): se anula
        // cuando termina y toma la fecha de fin del que quede vigente.
        $this->credenciales->sincronizar($servidorId);
    }

    /**
     * Reubica al servidor dentro del mismo vínculo: un traspaso o una
     * prestación de servicios cambian puesto y unidad, pero NO terminan la
     * relación laboral ni generan un instrumento nuevo.
     *
     * Por eso se actualiza el contrato en vez de cerrarlo y crear otro: el
     * número de contrato, la resolución y la fecha de inicio son los del
     * documento que el servidor firmó al ingresar, y siguen siendo válidos.
     * La versión anterior cerraba y creaba, lo que fabricaba un contrato sin
     * número —porque no existe tal documento— y partía en dos una relación
     * laboral que nunca se interrumpió.
     *
     * La remuneración tampoco cambia: confirmado con Talento Humano que el
     * traspaso se hace dentro del mismo grupo ocupacional, sin incremento ni
     * decremento. La partida presupuestaria sí acompaña al puesto, porque
     * cuelga de él y no del contrato.
     *
     * En la prestación de servicios tampoco, y ya no es un supuesto: se quedó
     * pendiente al implementarla —TH la había descrito como «prácticamente
     * como un traspaso» sin pronunciarse sobre la remuneración— y el
     * 2026-09-29 confirmaron que no cambia.
     */
    public function reestructurarDesdeMovimiento(MovimientoPersonal $movimiento): void
    {
        $servidor = Servidor::with('contratoVigente')->findOrFail($movimiento->servidor_id);
        $vigente = $servidor->contratoVigente;

        if (!$vigente) {
            throw new ReglaNegocioException(
                'El servidor no tiene un vínculo vigente para reubicar.'
            );
        }

        $puestoDestino = (int) $movimiento->puesto_destino_id;

        // El puesto destino debe tener plaza libre; se excluye el contrato
        // que se está moviendo para no competir consigo mismo cuando el
        // traslado es dentro del mismo puesto.
        $this->validarVacante(
            $puestoDestino,
            $this->valorTipoNombramiento($vigente->tipo_nombramiento),
            $vigente->id
        );

        $vigente->update([
            'puesto_id' => $puestoDestino,
            'unidad_administrativa_id' => $movimiento->unidad_destino_id
                ?? $vigente->unidad_administrativa_id,
            // La partida que eligió la acción, si eligió una (fase 3.1). Hasta
            // aquí se quedaba en la acción y el vínculo seguía con la de antes.
            'partida_presupuestaria_id' => $movimiento->partida_presupuestaria_id
                ?? $vigente->partida_presupuestaria_id,
            // Y la sede, por lo mismo: el traslado la pedía, la guardaba en la
            // acción y el vínculo se quedaba sin ella. Si la acción no la trae
            // —una comisión, una licencia—, no se toca.
            'lugar_trabajo' => filled($movimiento->lugar_trabajo)
                ? $movimiento->lugar_trabajo
                : $vigente->lugar_trabajo,
        ]);

        $this->sincronizarPuestoDesdeVinculo($movimiento->servidor_id);
    }

    /**
     * El traspaso de puesto (LOSEP Art. 37; fase 7.1a): el ocupante sigue en
     * su puesto, que pasa con su partida a la unidad nueva. El primer acto del
     * lote que surte efecto mueve el puesto; cada uno, el vínculo de su
     * ocupante, y con él la copia del servidor —de la que salen su jefe, el
     * distributivo, Permisos y Vacaciones—.
     */
    public function traspasarConElPuesto(MovimientoPersonal $traspaso): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($traspaso->servidor_id)->contratoVigente;

        if (! $vigente || (int) $vigente->puesto_id !== (int) $traspaso->puesto_destino_id) {
            throw new ReglaNegocioException(
                'El servidor ya no ocupa el puesto que se traspasa: revise su vínculo antes de registrar el traspaso.'
            );
        }

        $puesto = Puesto::findOrFail($traspaso->puesto_destino_id);

        if ((int) $puesto->unidad_administrativa_id !== (int) $traspaso->unidad_destino_id) {
            PuestoObserver::conCausa(
                'Traspaso de puesto '.($traspaso->codigo_registro ?? "#{$traspaso->id}")
                    .($traspaso->lote_id ? ", lote #{$traspaso->lote_id}" : ''),
                fn () => $puesto->update(['unidad_administrativa_id' => $traspaso->unidad_destino_id]),
            );
        }

        $vigente->update(['unidad_administrativa_id' => $traspaso->unidad_destino_id]);

        $this->sincronizarPuestoDesdeVinculo($traspaso->servidor_id);
    }

    /**
     * Anular un acto del traspaso: su ocupante vuelve a la unidad de origen, y
     * el puesto, cuando ya no queda ningún acto del lote con efecto. Se anula
     * desde el lote, todos a la vez.
     */
    public function deshacerTraspasoConElPuesto(MovimientoPersonal $traspaso): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($traspaso->servidor_id)->contratoVigente;

        if ($vigente && (int) $vigente->puesto_id === (int) $traspaso->puesto_destino_id && $traspaso->unidad_origen_id) {
            $vigente->update(['unidad_administrativa_id' => $traspaso->unidad_origen_id]);
            $this->sincronizarPuestoDesdeVinculo($traspaso->servidor_id);
        }

        $quedan = MovimientoPersonal::query()
            ->where('lote_id', $traspaso->lote_id)
            ->where('id', '!=', $traspaso->id)
            ->whereIn('estado', [EstadoAccionPersonal::REGISTRADA->value, EstadoAccionPersonal::NOTIFICADA->value])
            ->whereNotNull('efecto_aplicado_en')
            ->exists();

        if ($quedan) {
            return;
        }

        // La unidad que tenía el puesto al prepararse el lote.
        $origen = $traspaso->lote_id
            ? (LoteAccion::find($traspaso->lote_id)?->parametros['unidad_origen_id'] ?? null)
            : null;
        $origen ??= $traspaso->unidad_origen_id;
        $puesto = Puesto::find($traspaso->puesto_destino_id);

        if ($puesto && $origen && (int) $puesto->unidad_administrativa_id !== (int) $origen) {
            PuestoObserver::conCausa(
                'Anulación del traspaso '.($traspaso->codigo_registro ?? "#{$traspaso->id}")
                    .($traspaso->lote_id ? ", lote #{$traspaso->lote_id}" : ''),
                fn () => $puesto->update(['unidad_administrativa_id' => $origen]),
            );
        }
    }

    /**
     * La revisión de la clasificación (LOSEP Arts. 61 y 62; fase 7.1b): el
     * puesto cambia de grado o de denominación, y su ocupante cobra la
     * remuneración que el acto fijó —la del grado nuevo, o la suya si era
     * mayor: nunca baja—. El primer acto del puesto que surte efecto lo
     * cambia; cada uno, la remuneración de su ocupante.
     */
    public function aplicarRevisionDeClasificacion(MovimientoPersonal $revision): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($revision->servidor_id)->contratoVigente;

        if (! $vigente || (int) $vigente->puesto_id !== (int) $revision->puesto_destino_id) {
            throw new ReglaNegocioException(
                'El servidor ya no ocupa el puesto que se revisa: revise su vínculo antes de registrar la revisión.'
            );
        }

        $puesto = Puesto::findOrFail($revision->puesto_destino_id);
        $cambios = array_filter([
            'grupo_ocupacional_id' => $revision->grupo_ocupacional_destino_id,
            'cargo_id'             => $revision->cargo_destino_id,
        ], fn ($valor, $campo) => $valor !== null && (int) $puesto->{$campo} !== (int) $valor, ARRAY_FILTER_USE_BOTH);

        if ($cambios !== []) {
            PuestoObserver::conCausa(
                'Revisión de la clasificación '.($revision->codigo_registro ?? "#{$revision->id}")
                    .($revision->lote_id ? ", lote #{$revision->lote_id}" : ''),
                fn () => $puesto->update($cambios),
            );
        }

        if ($revision->remuneracion_propuesta !== null) {
            $vigente->update(['remuneracion' => $revision->remuneracion_propuesta]);
        }
    }

    /**
     * Anular un acto de la revisión: su ocupante vuelve a la remuneración de
     * antes, y el puesto a su grado y su denominación cuando ya no queda ningún
     * acto del lote sobre él con efecto. Se anula desde el lote.
     */
    public function deshacerRevisionDeClasificacion(MovimientoPersonal $revision): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($revision->servidor_id)->contratoVigente;

        if ($vigente && (int) $vigente->puesto_id === (int) $revision->puesto_destino_id && $revision->remuneracion_origen !== null) {
            $vigente->update(['remuneracion' => $revision->remuneracion_origen]);
        }

        $quedan = MovimientoPersonal::query()
            ->where('lote_id', $revision->lote_id)
            ->where('puesto_destino_id', $revision->puesto_destino_id)
            ->where('id', '!=', $revision->id)
            ->whereIn('estado', [EstadoAccionPersonal::REGISTRADA->value, EstadoAccionPersonal::NOTIFICADA->value])
            ->whereNotNull('efecto_aplicado_en')
            ->exists();

        $puesto = Puesto::find($revision->puesto_destino_id);

        if ($quedan || ! $puesto) {
            return;
        }

        // El grado y la denominación con que el acto lo encontró.
        $antes = array_filter([
            'grupo_ocupacional_id' => $revision->grupo_ocupacional_origen_id,
            'cargo_id'             => $revision->cargo_origen_id,
        ], fn ($valor, $campo) => $valor !== null && (int) $puesto->{$campo} !== (int) $valor, ARRAY_FILTER_USE_BOTH);

        if ($antes !== []) {
            PuestoObserver::conCausa(
                'Anulación de la revisión '.($revision->codigo_registro ?? "#{$revision->id}")
                    .($revision->lote_id ? ", lote #{$revision->lote_id}" : ''),
                fn () => $puesto->update($antes),
            );
        }
    }

    /**
     * El nombramiento definitivo (LOSEP 17 b.5; fase 3.2): el provisional de
     * prueba pasa a permanente en el mismo vínculo, que no se cierra, así que
     * la antigüedad sigue corriendo. El número, la partida y la remuneración se
     * conservan.
     *
     * El del ascendido (fase 3.3) libera además el puesto que se le reservaba.
     * Su fecha de nombramiento no cambia: ya era servidor de carrera.
     */
    public function convertirEnDefinitivo(MovimientoPersonal $movimiento): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($movimiento->servidor_id)->contratoVigente;

        if (! $vigente?->esDePrueba()) {
            throw new ReglaNegocioException(
                'El servidor ya no tiene un nombramiento provisional de prueba que convertir en definitivo.'
            );
        }

        $ascendido = $vigente->esAscensoEnPrueba();

        $vigente->update([
            'tipo_nombramiento'     => TipoNombramiento::PERMANENTE->value,
            'supuesto_provisional'  => null,
            'puesto_reservado_id'   => null,
            'movimiento_ascenso_id' => null,
        ]);

        // Quien ingresó es permanente desde hoy: es su fecha de nombramiento.
        $this->sincronizarNombramientoDelServidor($vigente, $ascendido ? [] : [
            'fecha_nombramiento' => $movimiento->fecha_efectiva?->toDateString(),
        ]);
    }

    /**
     * Anular el nombramiento definitivo devuelve el vínculo a provisional de
     * prueba: el de quien ingresó, o el del ascendido con su puesto de antes
     * reservado otra vez, si nadie lo ocupó mientras tanto.
     */
    public function devolverAPrueba(MovimientoPersonal $movimiento): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($movimiento->servidor_id)->contratoVigente;

        if (! $vigente || $vigente->tipo_nombramiento !== TipoNombramiento::PERMANENTE) {
            throw new ReglaNegocioException(
                'No se puede devolver el vínculo a provisional de prueba: ya no es el permanente que '
                    .'creó este nombramiento definitivo.'
            );
        }

        $ascenso = $movimiento->movimientoRelacionado;

        if ($ascenso?->tipo_movimiento?->asciende()) {
            $this->reservarElPuestoDeAntes($vigente, $ascenso);

            $vigente->update([
                'tipo_nombramiento'     => TipoNombramiento::PROVISIONAL->value,
                'supuesto_provisional'  => SupuestoProvisional::ASCENSO->value,
                'puesto_reservado_id'   => $ascenso->puesto_origen_id,
                'movimiento_ascenso_id' => $ascenso->id,
            ]);

            $this->sincronizarNombramientoDelServidor($vigente);

            return;
        }

        $vigente->update([
            'tipo_nombramiento'    => TipoNombramiento::PROVISIONAL->value,
            'supuesto_provisional' => SupuestoProvisional::DE_PRUEBA->value,
        ]);

        $this->sincronizarNombramientoDelServidor($vigente, ['fecha_nombramiento' => null]);
    }

    /**
     * El ascenso (LOSEP Arts. 17 b.5 y 68; fase 3.3): el servidor de carrera
     * pasa al puesto que ganó, en el mismo vínculo, así que la antigüedad sigue
     * corriendo. Cambian el puesto, la unidad, la partida y la remuneración, y
     * el nombramiento pasa a provisional de prueba por seis meses. El puesto que
     * deja queda reservado.
     */
    public function ascender(MovimientoPersonal $ascenso): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($ascenso->servidor_id)->contratoVigente;

        if (! $vigente || $vigente->tipo_nombramiento !== TipoNombramiento::PERMANENTE) {
            throw new ReglaNegocioException(
                'El ascenso es del servidor con nombramiento permanente, y el servidor ya no lo tiene.'
            );
        }

        $this->ponerEnElPuestoGanado($vigente, $ascenso);
    }

    /**
     * Anular el ascenso, o el reintegro de quien no superó la prueba: el
     * servidor vuelve al puesto que tenía, con su remuneración, su partida y su
     * nombramiento permanente (LOSEP 17 b.5), y la reserva se libera.
     */
    public function volverAlPuestoDeAntes(MovimientoPersonal $ascenso): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($ascenso->servidor_id)->contratoVigente;

        if (! $vigente || (int) $vigente->movimiento_ascenso_id !== (int) $ascenso->id) {
            throw new ReglaNegocioException(
                'El servidor ya no está en el período de prueba de este ascenso, así que no hay a qué '
                    .'puesto devolverlo.'
            );
        }

        // Es el que tiene reservado, así que la plaza la ocupa él mismo.
        $this->validarVacante((int) $ascenso->puesto_origen_id, TipoNombramiento::PERMANENTE->value, $vigente->id);

        $vigente->update([
            'tipo_nombramiento'         => TipoNombramiento::PERMANENTE->value,
            'supuesto_provisional'      => null,
            'puesto_id'                 => $ascenso->puesto_origen_id,
            // La unidad en que está hoy el puesto reservado: pudo traspasarse
            // mientras duraba la prueba (fase 7.1a).
            'unidad_administrativa_id'  => Puesto::find($ascenso->puesto_origen_id)?->unidad_administrativa_id
                ?? $ascenso->unidad_origen_id ?? $vigente->unidad_administrativa_id,
            'partida_presupuestaria_id' => $ascenso->partida_origen_id ?? $vigente->partida_presupuestaria_id,
            'remuneracion'              => $ascenso->remuneracion_origen ?? $vigente->remuneracion,
            'puesto_reservado_id'       => null,
            'movimiento_ascenso_id'     => null,
        ]);

        $this->sincronizarNombramientoDelServidor($vigente);
    }

    /**
     * Anular el reintegro de quien no superó la prueba lo devuelve al puesto
     * ganado, si sigue libre, con su prueba y su reserva.
     */
    public function volverAlPuestoGanado(MovimientoPersonal $ascenso): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($ascenso->servidor_id)->contratoVigente;

        if (! $vigente || $vigente->tipo_nombramiento !== TipoNombramiento::PERMANENTE
            || (int) $vigente->puesto_id !== (int) $ascenso->puesto_origen_id
        ) {
            throw new ReglaNegocioException(
                'No se puede devolver al servidor al puesto del ascenso: ya no está en el puesto al que se '
                    .'reintegró.'
            );
        }

        try {
            $this->ponerEnElPuestoGanado($vigente, $ascenso);
        } catch (ReglaNegocioException) {
            throw new ReglaNegocioException(
                'No se puede anular: el puesto del ascenso ya no tiene plaza libre, así que no hay a dónde '
                    .'devolver al servidor.'
            );
        }
    }

    /**
     * La asunción definitiva (COOTAD Art. 52 núm. 1; fase 4.1b): el Viceprefecto pasa
     * al puesto del Prefecto, con su remuneración, en el mismo vínculo y hasta
     * el fin del mismo período. La autoridad electa no ocupa plaza, así que no
     * hay vacante que comprobar.
     */
    public function asumirLaPrimeraAutoridad(MovimientoPersonal $asuncion): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($asuncion->servidor_id)->contratoVigente;

        if (! $vigente || $vigente->tipo_nombramiento !== TipoNombramiento::ELECCION_POPULAR) {
            throw new ReglaNegocioException('La asunción definitiva es del Viceprefecto en funciones, y el servidor ya no lo está.');
        }

        $vigente->update([
            'puesto_id'                 => $asuncion->puesto_destino_id,
            'unidad_administrativa_id'  => $asuncion->unidad_destino_id ?? $vigente->unidad_administrativa_id,
            'remuneracion'              => $asuncion->remuneracion_propuesta ?? $vigente->remuneracion,
            'partida_presupuestaria_id' => $asuncion->partida_presupuestaria_id ?? $vigente->partida_presupuestaria_id,
        ]);

        $this->sincronizarPuestoDesdeVinculo($vigente->servidor_id);
    }

    /** Anular la asunción lo devuelve a la Viceprefectura, con lo que tenía. */
    public function deshacerAsuncion(MovimientoPersonal $asuncion): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($asuncion->servidor_id)->contratoVigente;

        if (! $vigente || (int) $vigente->puesto_id !== (int) $asuncion->puesto_destino_id) {
            throw new ReglaNegocioException(
                'No se puede anular la asunción: el servidor ya no está en el puesto que asumió.'
            );
        }

        $vigente->update([
            'puesto_id'                 => $asuncion->puesto_origen_id ?? $vigente->puesto_id,
            'unidad_administrativa_id'  => $asuncion->unidad_origen_id ?? $vigente->unidad_administrativa_id,
            'remuneracion'              => $asuncion->remuneracion_origen ?? $vigente->remuneracion,
            'partida_presupuestaria_id' => $asuncion->partida_origen_id ?? $vigente->partida_presupuestaria_id,
        ]);

        $this->sincronizarPuestoDesdeVinculo($vigente->servidor_id);
    }

    /**
     * La adenda del contrato civil (fase 4.2): cambia el vínculo vigente en lo
     * que dice —la unidad y el puesto, los honorarios, el plazo— y en nada
     * más. El número y el inicio siguen siendo los del contrato. Quien tiene un
     * contrato civil no ocupa plaza, así que no hay vacante que comprobar.
     */
    public function aplicarAdenda(MovimientoPersonal $adenda): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($adenda->servidor_id)->contratoVigente;

        if (! $vigente || $vigente->tipo_nombramiento !== TipoNombramiento::SERVICIOS_PROFESIONALES) {
            throw new ReglaNegocioException(
                'La adenda es del contrato de Servicios Profesionales, y el servidor ya no lo tiene vigente.'
            );
        }

        $cambios = [];

        if ($adenda->puesto_destino_id) {
            // La adenda cambia de puesto sin pasar por `validarVacante()`,
            // porque el contrato civil no ocupa plaza; el tipo sí se mira (P9).
            $this->validarTipoDePuesto(
                Puesto::with('cargo:id,nombre')->findOrFail($adenda->puesto_destino_id),
                TipoNombramiento::SERVICIOS_PROFESIONALES,
                $vigente->cubre_movimiento_id !== null,
            );

            $cambios['puesto_id'] = $adenda->puesto_destino_id;
            $cambios['unidad_administrativa_id'] = $adenda->unidad_destino_id ?? $vigente->unidad_administrativa_id;
        }

        if ($adenda->remuneracion_propuesta !== null) {
            $cambios['remuneracion'] = $adenda->remuneracion_propuesta;
        }

        if ($adenda->fecha_fin_propuesta) {
            $plazo = $adenda->fecha_fin_propuesta->toDateString();

            $this->validarPlazo([
                'tipo_nombramiento'   => $vigente->tipo_nombramiento,
                'fecha_inicio'        => $vigente->fecha_inicio?->toDateString(),
                'fecha_fin'           => $plazo,
                'cubre_movimiento_id' => $vigente->cubre_movimiento_id,
            ]);
            $this->assertSinCesacionPendiente($vigente, 'cambiar el plazo con una adenda');

            $cambios['fecha_fin'] = $plazo;
        }

        $vigente->update($cambios);

        $this->sincronizarPuestoDesdeVinculo($vigente->servidor_id);
    }

    /**
     * Anular la adenda devuelve el contrato a como estaba en lo que ella
     * cambió. Si el plazo que fijó ya venció y tiene su cesación en trámite,
     * esa se anula antes.
     */
    public function deshacerAdenda(MovimientoPersonal $adenda): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($adenda->servidor_id)->contratoVigente;

        if (! $vigente || $vigente->tipo_nombramiento !== TipoNombramiento::SERVICIOS_PROFESIONALES) {
            throw new ReglaNegocioException('No se puede anular la adenda: el contrato que cambió ya no está vigente.');
        }

        $cambios = [];

        if ($adenda->puesto_destino_id) {
            $cambios['puesto_id'] = $adenda->puesto_origen_id ?? $vigente->puesto_id;
            $cambios['unidad_administrativa_id'] = $adenda->unidad_origen_id ?? $vigente->unidad_administrativa_id;
        }

        if ($adenda->remuneracion_propuesta !== null) {
            $cambios['remuneracion'] = $adenda->remuneracion_origen;
        }

        if ($adenda->fecha_fin_propuesta) {
            $this->assertSinCesacionPendiente($vigente, 'anular la adenda que fijó ese plazo');

            $cambios['fecha_fin'] = $adenda->fecha_fin_origen?->toDateString()
                ?? $this->resolverFechaFin([
                    'tipo_nombramiento' => $vigente->tipo_nombramiento,
                    'fecha_inicio'      => $vigente->fecha_inicio?->toDateString(),
                ]);
        }

        $vigente->update($cambios);

        $this->sincronizarPuestoDesdeVinculo($vigente->servidor_id);
    }

    /**
     * El cambio del contrato de trabajo de un obrero (fase 4.3): la ocupación
     * o el lugar —el puesto y la unidad, que ocupan plaza—, la remuneración y
     * el lugar de trabajo, en lo que diga la adenda. La remuneración nunca
     * baja, y se vuelve a mirar aquí porque el cambio puede regir más tarde.
     */
    public function aplicarCambioDelObrero(MovimientoPersonal $cambio): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($cambio->servidor_id)->contratoVigente;

        if (! $vigente || $vigente->tipo_nombramiento !== TipoNombramiento::CODIGO_TRABAJO) {
            throw new ReglaNegocioException(
                'El cambio es del contrato de trabajo de un obrero, y el servidor ya no lo tiene vigente.'
            );
        }

        $cambios = [];

        if ($cambio->puesto_destino_id) {
            $this->validarVacante((int) $cambio->puesto_destino_id, TipoNombramiento::CODIGO_TRABAJO->value, $vigente->id);

            $cambios['puesto_id'] = $cambio->puesto_destino_id;
            $cambios['unidad_administrativa_id'] = $cambio->unidad_destino_id ?? $vigente->unidad_administrativa_id;
        }

        if ($cambio->remuneracion_propuesta !== null) {
            if ($vigente->remuneracion !== null && (float) $cambio->remuneracion_propuesta < (float) $vigente->remuneracion) {
                throw new ReglaNegocioException(
                    'La remuneración de un obrero nunca baja: hoy es $ '.number_format((float) $vigente->remuneracion, 2)
                        .' y el cambio la deja en $ '.number_format((float) $cambio->remuneracion_propuesta, 2).'.'
                );
            }

            $cambios['remuneracion'] = $cambio->remuneracion_propuesta;
        }

        if ($cambio->tipo_movimiento === TipoMovimientoPersonal::CAMBIO_LUGAR && filled($cambio->lugar_trabajo)) {
            $cambios['lugar_trabajo'] = $cambio->lugar_trabajo;
        }

        $vigente->update($cambios);

        $this->sincronizarPuestoDesdeVinculo($vigente->servidor_id);
    }

    /**
     * Anular el cambio devuelve el contrato a como estaba en lo que cambió. Al
     * puesto de antes solo se vuelve si sigue habiendo plaza.
     */
    public function deshacerCambioDelObrero(MovimientoPersonal $cambio): void
    {
        $vigente = Servidor::with('contratoVigente')->findOrFail($cambio->servidor_id)->contratoVigente;

        if (! $vigente || $vigente->tipo_nombramiento !== TipoNombramiento::CODIGO_TRABAJO) {
            throw new ReglaNegocioException('No se puede anular el cambio: el contrato que cambió ya no está vigente.');
        }

        $cambios = [];

        if ($cambio->puesto_destino_id && $cambio->puesto_origen_id) {
            try {
                $this->validarVacante((int) $cambio->puesto_origen_id, TipoNombramiento::CODIGO_TRABAJO->value, $vigente->id);
            } catch (ReglaNegocioException) {
                throw new ReglaNegocioException(
                    'No se puede anular: el puesto del que venía el obrero ya no tiene plaza libre, así que no hay '
                        .'a dónde devolverlo.'
                );
            }

            $cambios['puesto_id'] = $cambio->puesto_origen_id;
            $cambios['unidad_administrativa_id'] = $cambio->unidad_origen_id ?? $vigente->unidad_administrativa_id;
        }

        if ($cambio->remuneracion_propuesta !== null) {
            $cambios['remuneracion'] = $cambio->remuneracion_origen;
        }

        if ($cambio->tipo_movimiento === TipoMovimientoPersonal::CAMBIO_LUGAR && filled($cambio->lugar_trabajo)) {
            $cambios['lugar_trabajo'] = $cambio->lugar_trabajo_origen;
        }

        $vigente->update($cambios);

        $this->sincronizarPuestoDesdeVinculo($vigente->servidor_id);
    }

    private function ponerEnElPuestoGanado(ContratoServidor $vigente, MovimientoPersonal $ascenso): void
    {
        // Sin excluirse a sí mismo, el ascenso se cuenta como ocupante de la
        // plaza que viene a ocupar: `validarVacante()` suma los pendientes de
        // vigencia que ascienden al mismo puesto, y este es uno de ellos. En
        // una jefatura —una sola plaza por diseño— eso bastaba para que un
        // ascenso con fecha futura no pudiera surtir efecto nunca: el día en
        // que regía fallaba contra sí mismo y quedaba pendiente para siempre.
        $this->validarVacante(
            (int) $ascenso->puesto_destino_id,
            TipoNombramiento::PROVISIONAL->value,
            $vigente->id,
            exceptoMovimientoId: $ascenso->id,
        );

        $vigente->update([
            'tipo_nombramiento'         => TipoNombramiento::PROVISIONAL->value,
            'supuesto_provisional'      => SupuestoProvisional::ASCENSO->value,
            'puesto_id'                 => $ascenso->puesto_destino_id,
            'unidad_administrativa_id'  => $ascenso->unidad_destino_id ?? $vigente->unidad_administrativa_id,
            'partida_presupuestaria_id' => $ascenso->partida_presupuestaria_id
                ?? $ascenso->puestoDestino?->partida_presupuestaria_id
                ?? $vigente->partida_presupuestaria_id,
            'remuneracion'              => $ascenso->remuneracion_propuesta ?? $vigente->remuneracion,
            // El que deja se le guarda hasta que termine la prueba.
            'puesto_reservado_id'       => $vigente->puesto_id,
            'movimiento_ascenso_id'     => $ascenso->id,
        ]);

        $this->sincronizarNombramientoDelServidor($vigente);
    }

    /**
     * Volver a reservarle el puesto de antes exige que siga libre: el
     * definitivo lo liberó, y otro pudo ser nombrado en él.
     */
    private function reservarElPuestoDeAntes(ContratoServidor $vigente, MovimientoPersonal $ascenso): void
    {
        try {
            $this->validarVacante((int) $ascenso->puesto_origen_id, TipoNombramiento::PROVISIONAL->value, $vigente->id);
        } catch (ReglaNegocioException) {
            throw new ReglaNegocioException(
                'No se puede anular: el puesto que el servidor dejó al ascender ya no tiene plaza libre, así '
                    .'que no se le puede volver a reservar.'
            );
        }
    }

    /**
     * El nombramiento que enseña el servidor es copia del de su vínculo, y
     * `sincronizarRegimenServidor()` solo la escribe al crear el contrato. Lo
     * que cambia el nombramiento sin crear contrato —el definitivo, el ascenso
     * y su reintegro— la pone al día aquí; sin esto, el expediente lo seguía
     * filtrando y exportando con el de antes.
     *
     * @param  array<string, mixed>  $extra
     */
    private function sincronizarNombramientoDelServidor(ContratoServidor $vigente, array $extra = []): void
    {
        Servidor::findOrFail($vigente->servidor_id)->update([
            'tipo_nombramiento' => $vigente->tipo_nombramiento->value,
            ...$extra,
        ]);

        $this->sincronizarPuestoDesdeVinculo($vigente->servidor_id);
    }
}
