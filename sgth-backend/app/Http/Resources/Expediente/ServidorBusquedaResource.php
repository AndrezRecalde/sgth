<?php

namespace App\Http\Resources\Expediente;

use App\Enums\TipoNombramiento;
use App\Models\Expediente\Servidor;
use App\Services\Expediente\RestitucionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * El servidor que devuelve el buscador de los formularios
 * (docs/plan-roles-y-accesos.md, PR 2).
 *
 * Lo pide quien tiene que elegir a una persona —TIC para un ticket o una
 * custodia, el auditor para un filtro—, que no tiene por qué ver su
 * expediente. Por eso no es ServidorResource: nada de contacto, salud ni
 * documentos.
 *
 * Lo del vínculo —nombramiento, remuneración, el RMU del puesto— solo va a
 * quien puede ver el Expediente (`ServidorPolicy::verAny`, Talento Humano), que
 * lo necesita en Acciones de Personal, Subrogaciones y el sumario. Al resto no
 * le llega ni la clave.
 *
 * @mixin \App\Models\Expediente\Servidor
 */
class ServidorBusquedaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $veVinculo = (bool) $request->user()?->can('verAny', Servidor::class);

        return [
            'id'               => $this->id,
            'cedula'           => $this->cedula,
            'nombre'           => $this->nombre,
            'segundo_nombre'   => $this->segundo_nombre,
            'apellido'         => $this->apellido,
            'segundo_apellido' => $this->segundo_apellido,
            'regimen_laboral'  => $this->regimen_laboral,
            // Estado propio del servidor (activo/inactivo). Marcaciones enseña
            // el historial de quien ya no está.
            'estado'           => $this->estado,
            'puede_marcar'     => $this->puede_marcar,
            // Permisos y vacaciones ofrecen como firmante solo a los jefes.
            'es_jefe'          => (bool) $this->puesto?->es_jefe,
            // Vacaciones no se la ofrece a una autoridad electa: las suyas las
            // concede el Consejo (fase 4.1d). Va fuera del bloque de Talento
            // Humano —que es el que trae el nombramiento— porque el técnico de
            // Asistencia registra a nombre de otro sin ver expedientes, y sin
            // esto el selector se la seguiría ofreciendo. Quién es el Prefecto
            // no es dato reservado.
            'es_autoridad_electa' => $this->contratoVigente?->tipo_nombramiento === TipoNombramiento::ELECCION_POPULAR,

            'unidad_administrativa' => $this->whenLoaded('unidadAdministrativa', fn () => $this->unidadAdministrativa ? [
                'id'     => $this->unidadAdministrativa->id,
                'nombre' => $this->unidadAdministrativa->nombre,
            ] : null),

            // ── Solo para Talento Humano ────────────────────────────
            'contrato_vigente' => $this->when($veVinculo, fn () => $this->contratoVigente ? [
                'tipo_nombramiento' => $this->contratoVigente->tipo_nombramiento,
                'remuneracion'      => $this->contratoVigente->remuneracion,
                // Para qué se dio el provisional: decide qué causales se le
                // ofrecen —al ascendido, ni remoción ni prueba no superada (T8)—.
                'supuesto_provisional' => $this->contratoVigente->supuesto_provisional,
            ] : null),
            // `rmu` es un accesor: sale del grupo ocupacional del puesto.
            'puesto' => $this->when($veVinculo, fn () => $this->puesto ? [
                'rmu' => $this->puesto->rmu,
            ] : null),
            // Sin contrato vigente: el formulario de acciones ofrece el ingreso.
            'pendiente_vinculacion' => $this->when($veVinculo, fn () => is_null($this->contratoVigente)),
            // Si cabe la restitución: las mismas reglas con que se rechaza. El
            // formulario la ofrecía a cualquiera sin vínculo, también a quien
            // nunca lo tuvo (hallazgo T8). Solo se calcula sin vínculo vigente.
            'admite_restitucion' => $this->when($veVinculo, fn () => $this->admiteRestitucion()),
            // El de su último vínculo, vigente o no: decide si cabe la
            // restitución o el reintegro (fase 4.5b).
            'ultimo_nombramiento' => $this->when(
                $veVinculo,
                fn () => $this->ultimoContrato?->tipo_nombramiento?->value,
            ),
        ];
    }

    /** Sin vínculo vigente y con una cesación que la sentencia pueda dejar sin efecto. */
    private function admiteRestitucion(): bool
    {
        return is_null($this->contratoVigente)
            && app(RestitucionService::class)->admiteRestitucion($this->resource);
    }
}
