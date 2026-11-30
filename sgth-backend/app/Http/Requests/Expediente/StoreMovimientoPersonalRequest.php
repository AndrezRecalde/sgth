<?php

namespace App\Http\Requests\Expediente;

use App\Enums\ClaseAccionPersonal;
use App\Enums\Permiso;
use App\Enums\TipoActoDeOrigen;
use App\Enums\TipoNombramiento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreMovimientoPersonalRequest extends FormRequest
{
    /**
     * Un acto de una autoridad electa pide `registrar-acto-autoridad` además
     * del permiso de la ruta (D3, 2026-11-27).
     *
     * La ruta no puede decirlo: el inicio del período, la licencia del Consejo
     * y la cesación de una autoridad entran por el mismo endpoint que las
     * acciones de personal de todos —la pestaña manda `clase` igual que el
     * formulario—, así que quién puede depende de qué clase viene.
     */
    public function authorize(): bool
    {
        $clase = ClaseAccionPersonal::tryFrom((string) $this->input('clase'));

        return ! $clase?->esDeAutoridadElecta()
            || (bool) $this->user()?->can(Permiso::REGISTRAR_ACTO_AUTORIDAD->value);
    }

    /**
     * `causal` ya tiene nombre en `lang/es/validation.php`, pero es el del visto
     * bueno («causal del Art. 172 del Código del Trabajo»): aquí sería falso.
     */
    public function attributes(): array
    {
        return [
            'clase'  => 'tipo de acción de personal',
            'causal' => 'causal de la acción',
            'institucion_destino' => 'institución de destino',
            'causa_judicial_numero' => 'número de la causa judicial',
            'unidad_judicial'       => 'unidad judicial',
            'fecha_sentencia'       => 'fecha de la sentencia',
            'fecha_ejecutoria'      => 'fecha de ejecutoría',
            'fecha_providencia'     => 'fecha de la providencia',
            'remuneraciones_dejadas_de_percibir' => 'remuneraciones dejadas de percibir',
            'fecha_consentimiento'  => 'fecha del consentimiento',
            'fecha_presentacion_renuncia' => 'fecha en que presentó la renuncia',
            'fecha_fin_propuesta'   => 'fecha de término del contrato',
        ];
    }

    /** Por qué falta, no solo que falta (hallazgos H8 y H11). */
    public function messages(): array
    {
        return [
            'fecha_fin_propuesta.required' => 'Indique hasta cuándo va el contrato: '
                .'el de servicios ocasionales se pacta con plazo y no puede quedar indefinido.',
        ];
    }

    public function rules(): array
    {
        return [
            // La acción se pide por su clase legal. Solo las que se crean desde
            // este formulario: la subrogación y el encargo nacen en su pantalla,
            // y la bitácora del expediente no es un acto. Antes la API aceptaba
            // los dieciocho tipos del enum, así que se podía crear por aquí una
            // subrogación sin su fila en `subrogaciones` o una «novedad de
            // contrato» que nacía registrada y sin efecto.
            'clase' => ['required', Rule::in(array_map(
                fn (ClaseAccionPersonal $c) => $c->value,
                array_filter(ClaseAccionPersonal::cases(), fn (ClaseAccionPersonal $c) => $c->seCreaDesdeElFormulario())
            ))],
            // Que la causal sea obligatoria, que pertenezca a la clase y que
            // aplique al nombramiento lo decide
            // MovimientoPersonalService::registrarPorClase(), con un mensaje que
            // nombra las causales válidas.
            'causal' => ['nullable', 'string', 'max:40'],
            // Editable por Talento Humano; si no viene, el servicio aplica el
            // default del tipo/subtipo.
            'requiere_dictamen_medico' => ['nullable', 'boolean'],
            'descripcion'       => 'required|string|max:1000',
            'fecha_efectiva'    => 'required|date',
            'fecha_inicio'      => 'nullable|date',
            'fecha_fin'         => 'nullable|date|after_or_equal:fecha_inicio', // una licencia de un día empieza y termina el mismo día
            'unidad_origen_id'  => 'nullable|exists:unidades_administrativas,id',
            'unidad_destino_id' => 'nullable|exists:unidades_administrativas,id',
            // Comisiones e intercambio: la entidad del Estado a la que va (fase 2.3).
            'institucion_destino' => 'nullable|string|max:255',
            'para_estudios_o_eventos' => 'nullable|boolean',
            // La licencia del Consejo (fase 4.1b).
            'con_remuneracion'      => 'nullable|boolean',
            'prorroga_causa'        => 'nullable|string|in:enfermedad_catastrofica,calamidad_domestica',
            // La sentencia de una restitución (fase 2.6). Que sean obligatorios
            // en ella lo decide RestitucionService.
            'informe_uath_numero'   => 'nullable|string|max:100',
            // El supuesto del provisional y el acta del concurso (fase 3.2).
            'supuesto_provisional_propuesto' => 'nullable|string|in:suspendido_o_destituido,puesto_vacante,nivel_jerarquico_superior,de_prueba',
            'acta_concurso_numero'  => 'nullable|string|max:100',
            'acta_concurso_fecha'   => 'nullable|date|before_or_equal:today',
            // El inicio del período de una autoridad electa (fase 4.1).
            'credencial_cne_numero' => 'nullable|string|max:100',
            'credencial_cne_fecha'  => 'nullable|date|before_or_equal:today',
            'acta_posesion_numero'  => 'nullable|string|max:100',
            // El término para presentarse del ingreso (Reglamento a la LOSEP,
            // Art. 20; fase 6.4): más de 3 días pide la razón, y lo mira el servicio.
            'dias_para_presentarse'  => 'nullable|integer|between:3,5',
            'razon_dias_adicionales' => 'nullable|string|max:255',
            'causa_judicial_numero' => 'nullable|string|max:100',
            'unidad_judicial'       => 'nullable|string|max:255',
            'fecha_sentencia'       => 'nullable|date',
            'fecha_ejecutoria'      => 'nullable|date|after_or_equal:fecha_sentencia',
            // La providencia que ordena el reintegro del obrero (CT 195.2; fase 4.5b).
            'fecha_providencia'     => 'nullable|date|before_or_equal:today',
            'remuneraciones_dejadas_de_percibir' => 'nullable|numeric|min:0|max:9999999999',
            'puesto_origen_id'  => 'nullable|exists:puestos,id',
            'puesto_destino_id' => 'nullable|exists:puestos,id',
            // "Datos propuestos" de MovimientoPersonal (ver migración
            // agregar_datos_propuestos_a_movimientos): solo obligatorios para
            // 'ingreso' (creaVinculo()), que es el único tipo con formulario
            // hoy. MovimientoPersonalStateService::validarDatosPropuestos()
            // los exige igual al transicionar a 'registrada'.
            'tipo_nombramiento_propuesto' => ['nullable', 'required_if:clase,ingreso', new Enum(TipoNombramiento::class)],
            // La remuneración ya no se exige al crear: en Código del Trabajo y
            // Servicios Profesionales se negocia en el contrato y no se deriva
            // del puesto. Se pide al aprobar, junto al resto de datos del
            // vínculo (ver MovimientoPersonalStateService::aplicarRegistro()).
            'remuneracion_propuesta'      => ['nullable', 'numeric', 'min:0'],
            // El plazo del ocasional se pide aquí, no al final (hallazgo H11):
            // es lo pactado y no hay de dónde deducirlo. Servicios
            // Profesionales queda opcional, porque toma el 31 de diciembre de
            // su año si se deja vacío.
            'fecha_fin_propuesta'         => ['nullable', 'date', Rule::requiredIf(
                fn () => $this->input('clase') === ClaseAccionPersonal::INGRESO->value
                    && TipoNombramiento::tryFrom((string) $this->input('tipo_nombramiento_propuesto'))
                        ?->exigePlazoAlProponer(),
            )],
            'partida_presupuestaria_id'   => ['nullable', 'integer', 'exists:partidas_presupuestarias,id'],
            // Datos de la contratación. Solo tienen sentido en el ingreso, pero
            // se aceptan aquí porque es el formulario el que decide mostrarlos:
            // el servicio no los usa cuando el tipo no crea vínculo.
            'numero_contrato'             => ['nullable', 'string', 'max:100'],
            'puede_marcar'                => ['nullable', 'boolean'],
            // Encadena un Ingreso y Vinculación con la Cesación de Funciones
            // que lo habilitó. La coherencia (mismo servidor, que sea cesación
            // y que esté registrada) la valida el servicio.
            'movimiento_previo_id' => 'nullable|integer|exists:movimientos_personal,id',
            // Enlace de reemplazo: la comisión o licencia cuyo hueco cubre este
            // ingreso. Las reglas (que sea ausencia, que esté registrada, que no
            // esté ya cubierta y que el plazo no la exceda) las valida el
            // servicio en validarReemplazo().
            'cubre_movimiento_id' => 'nullable|integer|exists:movimientos_personal,id',
            'resolucion_numero' => 'nullable|string|max:100',
            // El documento con el formato del Ministerio (fase 6.1): la base
            // legal que imprime —se congela al suscribir— y el decreto,
            // acuerdo o resolución que la origina, que van juntos.
            'base_legal'         => 'nullable|string|max:1000',
            'acto_origen_tipo'   => ['nullable', 'required_with:acto_origen_numero', new Enum(TipoActoDeOrigen::class)],
            'acto_origen_numero' => 'nullable|required_with:acto_origen_tipo|string|max:100',
            'acto_origen_fecha'  => 'nullable|date|before_or_equal:today',
            'observacion'       => 'nullable|string|max:1000',
            'codigo'            => 'nullable|string|max:30',
            'lugar_trabajo'     => 'nullable|string|max:255',
            // El consentimiento escrito del cambio de ocupación de un obrero
            // (CT 192; fase 4.3). Que sea obligatorio ahí lo decide
            // ContratoDeTrabajoService.
            'fecha_consentimiento' => 'nullable|date|before_or_equal:today',
            // Cuándo presentó el obrero su renuncia (CT 184; fase 4.5).
            'fecha_presentacion_renuncia' => 'nullable|date|before_or_equal:today',
            'caucionado'        => 'nullable|boolean',
            'caucion_numero'    => 'nullable|string|max:100',
            'caucion_fecha'     => 'nullable|date',
        ];
    }
}
