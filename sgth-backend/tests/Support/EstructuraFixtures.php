<?php

use App\Models\Estructura\Cargo;
use App\Models\Estructura\GrupoOcupacional;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;

/*
|--------------------------------------------------------------------------
| Fixtures de estructura organizacional para los tests
|--------------------------------------------------------------------------
|
| La tabla `puestos` se reestructuró: lo que antes eran columnas planas
| (`denominacion`, `grupo_ocupacional`, `grado_rmu`, `rmu`, `codigo`,
| `nivel`, `estado`) pasó a ser relaciones — `cargo_id` para la
| denominación y `grupo_ocupacional_id` para el grado y la R.M.U.
|
| Siete archivos de tests de otros módulos seguían creando puestos con el
| esquema viejo, y para forzarlos llamaban a Model::unguard(). Estas
| funciones existen para que ninguno tenga que volver a saber cómo está
| armada la estructura: piden lo que el test de verdad necesita —un puesto
| de jefe, uno de analista— y el resto se resuelve aquí.
|
*/

/**
 * Unidad administrativa con código único, para que dos tests del mismo
 * archivo no choquen contra el índice.
 *
 * El código va corto a propósito: CodigoViaticoService lo usa como prefijo de
 * `viaticos.codigo_viatico`, que es varchar(20). Un uniqid() completo lo
 * desbordaba.
 */
function unidadDePrueba(array $atributos = []): UnidadAdministrativa
{
    return UnidadAdministrativa::create(array_merge([
        'codigo' => 'U'.strtoupper(substr(uniqid(), -4)),
        'nombre' => 'Dirección de Prueba',
        'nivel'  => 1,
        'estado' => true,
    ], $atributos));
}

/**
 * Puesto armado sobre el esquema vigente.
 *
 * `cargo` es la denominación (antes `puestos.denominacion`) y `rmu` viaja
 * al grupo ocupacional (antes `puestos.rmu`), que es donde vive hoy: el
 * accesor `Puesto::rmu` la lee de ahí.
 */
function puestoDePrueba(
    UnidadAdministrativa $unidad,
    string $cargo = 'Analista',
    array $atributos = [],
): Puesto {
    $esJefe = $atributos['es_jefe'] ?? false;
    $rmu    = $atributos['rmu'] ?? ($esJefe ? 2000.00 : 1000.00);

    unset($atributos['rmu']);

    $grupo = GrupoOcupacional::firstOrCreate(
        ['grado_codigo' => $esJefe ? 'SP15' : 'SP10'],
        [
            'grado_numerico'        => $esJefe ? 15 : 10,
            'grupo'                 => $esJefe ? 'Directivo' : 'Profesional',
            'denominacion_generica' => $esJefe ? 'Directivo' : 'Profesional',
            'rmu'                   => $rmu,
            'regimen'               => 'losep',
            'activo'                => true,
        ],
    );

    return Puesto::create(array_merge([
        'unidad_administrativa_id' => $unidad->id,
        'cargo_id'                 => Cargo::firstOrCreate(['nombre' => $cargo])->id,
        'grupo_ocupacional_id'     => $grupo->id,
        'plazas'                   => 1,
        'es_jefe'                  => $esJefe,
        'activo'                   => true,
    ], $atributos));
}

/** Atajo para el caso más repetido: el jefe de una unidad. */
function puestoJefeDePrueba(
    UnidadAdministrativa $unidad,
    string $cargo = 'Director',
): Puesto {
    return puestoDePrueba($unidad, $cargo, ['es_jefe' => true]);
}

/**
 * Puesto de contrato: el de los servicios ocasionales y profesionales (P9 del
 * diseño del Manual de Puestos). No tiene plazas: lo que lo ocupa no consume
 * ninguna. Fuera del reemplazo de un servidor ausente, un ocasional o un
 * profesional ya no entra a un puesto de plantilla.
 */
function puestoDeContratoDePrueba(
    UnidadAdministrativa $unidad,
    string $cargo = 'Consultor',
    array $atributos = [],
): Puesto {
    return Puesto::create(array_merge([
        'tipo'                     => 'contrato',
        'plazas'                   => null,
        'unidad_administrativa_id' => $unidad->id,
        'cargo_id'                 => Cargo::firstOrCreate(['nombre' => $cargo])->id,
        'regimen_laboral'          => 'losep',
        'activo'                   => true,
    ], $atributos));
}

/**
 * Puesto del catálogo de obreros: el único en que cabe un vínculo del Código
 * del Trabajo (`TipoNombramiento::regimenDePuesto()`; hallazgo H13). Es de
 * plantilla, como el resto del distributivo.
 */
function puestoDeObreroDePrueba(
    UnidadAdministrativa $unidad,
    string $cargo = 'Chofer',
    array $atributos = [],
): Puesto {
    return puestoDePrueba($unidad, $cargo, array_merge(['regimen_laboral' => 'codigo_trabajo'], $atributos));
}

/**
 * El puesto que le corresponde a una modalidad, para las pruebas que crean
 * vínculos de varias sobre la misma unidad: el de obreros si es del Código del
 * Trabajo (`regimenDePuesto()`), el de plantilla si admite plantilla, si no el
 * de contrato (`admitePuesto()`).
 *
 * El de obreros se crea al vuelo sobre la unidad del de plantilla cuando la
 * prueba no pasa uno: así los llamantes de antes siguen valiendo.
 */
function puestoParaLaModalidad(
    \App\Enums\TipoNombramiento|string $modalidad,
    Puesto $plantilla,
    Puesto $contrato,
    ?Puesto $obrero = null,
): Puesto {
    $modalidad = $modalidad instanceof \App\Enums\TipoNombramiento ? $modalidad : \App\Enums\TipoNombramiento::from($modalidad);

    if ($modalidad === \App\Enums\TipoNombramiento::CODIGO_TRABAJO) {
        return $obrero ?? puestoDeObreroDePrueba(
            UnidadAdministrativa::findOrFail($plantilla->unidad_administrativa_id),
            'Obrero de Prueba',
        );
    }

    return $modalidad->admitePuesto(\App\Enums\TipoPuesto::PLANTILLA) ? $plantilla : $contrato;
}

/**
 * El servidor ocupa el puesto con un contrato vigente. Si el puesto es de
 * jefatura, así dirige su unidad (`JefaturaService`): desde el 2026-11-13 la
 * jefatura sale del puesto y no del rol `jefe-unidad`, que se retiró.
 */
function ocupaPuestoDePrueba(\App\Models\Expediente\Servidor $servidor, ?Puesto $puesto = null): void
{
    $puesto ??= Puesto::findOrFail($servidor->puesto_id);

    \App\Models\Expediente\ContratoServidor::create([
        'servidor_id'              => $servidor->id,
        'tipo_nombramiento'        => 'nombramiento_permanente',
        'unidad_administrativa_id' => $puesto->unidad_administrativa_id,
        'puesto_id'                => $puesto->id,
        'fecha_inicio'             => '2020-01-02',
        'estado'                   => 'vigente',
    ]);
}
