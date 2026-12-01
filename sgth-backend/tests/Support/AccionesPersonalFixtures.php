<?php

/**
 * Da a los roles de Talento Humano los permisos del trámite de una acción de
 * personal, con la misma migración que los reparte en producción.
 *
 * RefreshDatabase corre las migraciones antes de que la prueba cree sus roles,
 * así que la migración encuentra los permisos pero ningún rol al que dárselos.
 * Las pruebas que crean `admin-uath` o `asistente-uath` y usan las rutas de
 * acciones de personal la vuelven a correr después de crearlos.
 */
function permisosDeAccionesPersonal(): void
{
    (require database_path('migrations/2026_10_09_120000_crear_permisos_acciones_personal.php'))->up();
    // Y el de los actos del Prefecto y del Viceprefecto, que desde D3
    // (2026-11-27) va aparte y lo tienen los mismos dos roles.
    (require database_path('migrations/2027_01_04_000000_crear_permiso_registrar_acto_autoridad.php'))->up();
}

/**
 * Una misma escala para los puestos de un traslado de prueba. El traslado
 * exige igual remuneración (LOSEP Art. 35; fase 3.1), y sin grupo ocupacional
 * no hay cómo comprobarla. Es para las pruebas que usan un traslado como
 * vehículo de otra cosa —anular, la bitácora, la actividad laboral—; el
 * traslado en sí lo prueba TrasladoTest.
 *
 * El vínculo que se traslada tiene que cobrar lo mismo, o no tener
 * remuneración guardada: entonces cuenta la de su puesto.
 */
function escalaComunParaTraslados(float $rmu, \App\Models\Estructura\Puesto ...$puestos): void
{
    $grupo = \App\Models\Estructura\GrupoOcupacional::firstOrCreate(
        ['grado_codigo' => 'SP-TRASLADO-'.$rmu],
        [
            'grado_numerico'        => 1,
            'grupo'                 => 'SP-TRASLADO',
            'denominacion_generica' => 'Servidor público',
            'rmu'                   => $rmu,
            'regimen'               => 'losep',
            'activo'                => true,
        ],
    );

    foreach ($puestos as $puesto) {
        $puesto->update(['grupo_ocupacional_id' => $grupo->id]);
    }
}

/**
 * Un grupo ocupacional del nivel jerárquico superior. Desde la fase 5.2 la
 * subrogación solo procede sobre esos puestos (LOSEP, Art. 126), y las pruebas
 * que la usan como vehículo de otra cosa le dan uno a su puesto.
 */
function grupoNjsDePrueba(float $rmu = 3000.00): \App\Models\Estructura\GrupoOcupacional
{
    return \App\Models\Estructura\GrupoOcupacional::firstOrCreate(
        ['grado_codigo' => 'NJS-PRUEBA'],
        [
            'grado_numerico'        => 5,
            'grupo'                 => 'Nivel Jerárquico Superior',
            'denominacion_generica' => 'Directivo',
            'rmu'                   => $rmu,
            'regimen'               => 'losep',
            'activo'                => true,
        ]
    );
}

/**
 * La ausencia del titular que motiva una subrogación de prueba: una que no
 * está en el SGTH, respaldada con su resolución (fase 5.2).
 *
 * @return array{ausencia_tipo: string, resolucion_numero: string}
 */
function ausenciaOtraDePrueba(): array
{
    return ['ausencia_tipo' => 'otra', 'resolucion_numero' => 'RES-PRUEBA-001'];
}

/**
 * Le da al servidor un vínculo LOSEP vigente en un puesto propio de analista de
 * esa unidad. Quien subroga o queda encargado es un servidor en funciones del
 * régimen LOSEP (hallazgo T1 de la tercera prueba): las pruebas que creaban al
 * subrogante sin contrato tienen que decir de dónde viene.
 */
function vinculoLosepDePrueba(
    \App\Models\Expediente\Servidor $servidor,
    \App\Models\Estructura\UnidadAdministrativa $unidad,
): \App\Models\Expediente\ContratoServidor {
    $puesto = puestoDePrueba($unidad, 'Analista de Prueba');

    return \App\Models\Expediente\ContratoServidor::create([
        'servidor_id'              => $servidor->id,
        'tipo_nombramiento'        => 'nombramiento_permanente',
        'unidad_administrativa_id' => $unidad->id,
        'puesto_id'                => $puesto->id,
        'fecha_inicio'             => '2018-01-01',
        'estado'                   => 'vigente',
    ]);
}

/**
 * El organigrama que hace falta para suscribir: la unidad de máxima autoridad
 * y la de Talento Humano, cada una con su puesto de jefatura ocupado.
 *
 * Desde el arreglo de N14 no se suscribe una acción de personal sin quien la
 * firme: con el puesto del firmante vacante el acto quedaba sellado a nombre
 * de nadie, y eso no se repara después. En producción esas dos unidades están
 * ancladas y ocupadas siempre; en las pruebas había que decirlo.
 *
 * Es idempotente y no pisa nada: si la prueba ya ancló una de las dos, se
 * respeta y solo se le pone titular si le falta.
 *
 * @return array{autoridad: \App\Models\Expediente\Servidor, talento_humano: \App\Models\Expediente\Servidor}
 */
function organigramaDeFirmantesDePrueba(): array
{
    return [
        'autoridad'      => unidadAncladaConJefeDePrueba('es_maxima_autoridad', 'Prefectura', 'Prefecto/a Provincial'),
        'talento_humano' => unidadAncladaConJefeDePrueba('es_unidad_talento_humano', 'Talento Humano', 'Director/a de Talento Humano'),
    ];
}

/**
 * La unidad marcada con esa bandera, con su jefatura ocupada; se crea si no
 * existe. La máxima autoridad se vincula por elección popular, que es lo que
 * es, con su período: así la reconocen también `AutoridadElectaService` y las
 * reglas que dependen de que haya Prefecto en funciones.
 */
function unidadAncladaConJefeDePrueba(string $bandera, string $nombreUnidad, string $nombreCargo): \App\Models\Expediente\Servidor
{
    $electa = $bandera === 'es_maxima_autoridad';

    $unidad = \App\Models\Estructura\UnidadAdministrativa::where($bandera, true)->first();

    if (! $unidad) {
        $unidad = \App\Models\Estructura\UnidadAdministrativa::create([
            'codigo' => 'FIRMA-'.substr(md5($bandera), 0, 6),
            'nombre' => $nombreUnidad,
            'nivel'  => 1,
        ]);
        $unidad->update([$bandera => true]);
    }

    $puesto = \App\Models\Estructura\Puesto::firstOrCreate(
        ['unidad_administrativa_id' => $unidad->id, 'es_jefe' => true],
        [
            'cargo_id'        => \App\Models\Estructura\Cargo::firstOrCreate(['nombre' => $nombreCargo])->id,
            'plazas'          => 1,
            'regimen_laboral' => 'losep',
        ],
    );

    $vigente = \App\Models\Expediente\ContratoServidor::where('puesto_id', $puesto->id)
        ->where('estado', 'vigente')
        ->first();

    if ($vigente) {
        return \App\Models\Expediente\Servidor::findOrFail($vigente->servidor_id);
    }

    $cedula = str_pad((string) (9900000000 + crc32($bandera) % 10000), 10, '0', STR_PAD_LEFT);

    $titular = \App\Models\Expediente\Servidor::create([
        'cedula'                   => $cedula,
        'nombre'                   => 'Firmante',
        'apellido'                 => $nombreCargo,
        'regimen_laboral'          => 'losep',
        'puesto_id'                => $puesto->id,
        'unidad_administrativa_id' => $unidad->id,
    ]);

    \App\Models\Expediente\ContratoServidor::create([
        'servidor_id'              => $titular->id,
        'tipo_nombramiento'        => $electa
            ? \App\Enums\TipoNombramiento::ELECCION_POPULAR->value
            : \App\Enums\TipoNombramiento::PERMANENTE->value,
        'unidad_administrativa_id' => $unidad->id,
        'puesto_id'                => $puesto->id,
        'fecha_inicio'             => '2023-05-15',
        // El vínculo de elección popular no existe sin fin del período.
        'fecha_fin'                => $electa ? '2027-05-14' : null,
        'estado'                   => 'vigente',
    ]);

    return $titular;
}
