<?php

namespace App\Http\Resources\Expediente;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * La identificación y el contacto de un servidor: lo que muestran las tarjetas
 * «Identificación» y «Contacto» de la pestaña Personal, y nada más.
 *
 * Es para Trabajo Social, que gestiona las cargas y la condición del servidor
 * sin abrir el expediente (2026-12-16). Por eso no lleva el vínculo, el puesto
 * ni su RMU, los documentos, los movimientos ni las marcas de condición: lo
 * suyo de salud lo ve en la pestaña Condición, con su propio permiso. Los
 * campos se sirven igual que en `ServidorResource`, para que la misma tarjeta
 * del frontend lea los dos.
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
        ];
    }
}
