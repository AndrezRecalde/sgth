<?php

namespace App\Http\Resources\Expediente;

use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * La identificación y el contacto de un servidor —lo que muestran las tarjetas
 * «Identificación» y «Contacto» de la pestaña Personal— y lo que pinta la
 * cabecera del expediente: la foto, el cargo, la unidad, el régimen, el
 * nombramiento y los años de servicio.
 *
 * Es para Trabajo Social, que gestiona las cargas y la condición del servidor
 * sin abrir el expediente (2026-12-16). Por eso no lleva la remuneración, la
 * RMU del puesto, las partidas, los documentos, los movimientos ni las marcas
 * de condición: lo suyo de salud lo ve en la pestaña Condición, con su propio
 * permiso. Los campos se sirven con la misma forma que en `ServidorResource`,
 * para que las mismas tarjetas y la misma cabecera del frontend lean los dos.
 *
 * @mixin \App\Models\Expediente\Servidor
 */
class DatosPersonalesServidorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'cedula'           => $this->cedula,
            'nombre'           => $this->nombre,
            'segundo_nombre'   => $this->segundo_nombre,
            'apellido'         => $this->apellido,
            'segundo_apellido' => $this->segundo_apellido,

            // Identificación
            'fecha_nacimiento'     => $this->fecha_nacimiento,
            'genero'               => $this->genero,
            'estado_civil'         => $this->estado_civil,
            'tipo_sangre'          => $this->tipo_sangre,
            'es_extranjero'        => $this->es_extranjero,
            'nacionalidad'         => $this->nacionalidad,
            'pais_origen'          => $this->pais_origen,
            'provincia_nacimiento' => $this->whenLoaded(
                'provinciaNacimiento',
                fn () => $this->resource->provinciaNacimiento?->nombre,
            ),
            'canton_nacimiento' => $this->whenLoaded(
                'cantonNacimiento',
                fn () => $this->resource->cantonNacimiento?->nombre,
            ),
            'numero_papeleta_votacion' => $this->numero_papeleta_votacion,
            'pasaporte_numero'         => $this->pasaporte_numero,
            'pasaporte_vencimiento'    => $this->pasaporte_vencimiento,
            // Solo lo tiene el personal de salud; la tarjeta lo pinta si existe.
            'codigo_medico' => $this->codigo_medico,

            // Contacto
            'telefono_celular'               => $this->telefono_celular,
            'telefono_convencional'          => $this->telefono_convencional,
            'correo_personal'                => $this->correo_personal,
            'direccion_domicilio'            => $this->direccion_domicilio,
            'contacto_emergencia_nombre'     => $this->contacto_emergencia_nombre,
            'contacto_emergencia_parentesco' => $this->contacto_emergencia_parentesco,
            'contacto_emergencia_telefono'   => $this->contacto_emergencia_telefono,

            // Lo que pinta la cabecera del expediente (`ServidorEncabezado`),
            // que el usuario pidió igual para Trabajo Social el 2026-12-16:
            // el cargo, la unidad, el régimen, el nombramiento y los años de
            // servicio. Con la misma forma que la ficha, para que la cabecera
            // lea las dos, pero sin la remuneración, la RMU ni las partidas.
            'regimen_laboral'       => $this->regimen_laboral,
            'anios_servicio'        => $this->anios_servicio,
            'unidad_administrativa' => $this->unidadDe($this->resource->unidadAdministrativa),
            'puesto'                => $this->cargoDe($this->resource->puesto),
            'contrato_vigente'      => $this->resource->contratoVigente ? [
                'tipo_nombramiento'     => $this->resource->contratoVigente->tipo_nombramiento,
                'unidad_administrativa' => $this->unidadDe($this->resource->contratoVigente->unidadAdministrativa),
                'puesto'                => $this->cargoDe($this->resource->contratoVigente->puesto),
            ] : null,
            // La foto vigente, como en la ficha: la imagen la sirve
            // FotografiaServidorPolicy, que se la deja ver a quien tiene
            // `ver-datos-personales-servidor` (2026-12-16).
            'fotografia' => $this->resource->fotografiaVigente ? [
                'id'          => $this->resource->fotografiaVigente->id,
                'activada_en' => $this->resource->fotografiaVigente->activada_en?->toIso8601String(),
            ] : null,
        ];
    }

    /** @return array{id: int, nombre: string}|null */
    private function unidadDe(?UnidadAdministrativa $unidad): ?array
    {
        return $unidad ? ['id' => $unidad->id, 'nombre' => $unidad->nombre] : null;
    }

    /** Solo el cargo del puesto: sin la RMU ni la partida. */
    private function cargoDe(?Puesto $puesto): ?array
    {
        return $puesto ? [
            'id'    => $puesto->id,
            'cargo' => $puesto->cargo ? ['id' => $puesto->cargo->id, 'nombre' => $puesto->cargo->nombre] : null,
        ] : null;
    }
}
