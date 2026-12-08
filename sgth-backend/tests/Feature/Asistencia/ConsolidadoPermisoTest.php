<?php

/*
| El consolidado, ahora agregado por PostgreSQL.
|
| La suma se hacía en PHP recorriendo todos los permisos del rango; pasó a un
| GROUP BY. Estos tests fijan los números para que el cambio de motor no los
| mueva, y cubren el filtro de estados, que estaba mal en las tres copias que
| tenía el controlador.
*/

use App\Enums\EstadoPermiso;
use App\Enums\RegimenLaboral;
use App\Enums\TipoPermiso;
use App\Models\Asistencia\PermisoServidor;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\Servidor;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    User::unguard();
    UnidadAdministrativa::unguard();
    Puesto::unguard();
    Servidor::unguard();
    PermisoServidor::unguard();

    $this->seed(\Database\Seeders\RolPermisoSeeder::class);

    $this->unidad = unidadDePrueba(['nombre' => 'Dirección Financiera']);

    $this->ana = Servidor::create([
        'cedula' => '0808888881', 'nombre' => 'Ana', 'segundo_nombre' => 'María',
        'apellido' => 'Alfa', 'segundo_apellido' => 'Beta',
        'puesto_id' => puestoDePrueba($this->unidad)->id,
        'unidad_administrativa_id' => $this->unidad->id,
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);

    $this->beto = Servidor::create([
        'cedula' => '0808888882', 'nombre' => 'Beto', 'apellido' => 'Zeta',
        'puesto_id' => puestoDePrueba($this->unidad)->id,
        'unidad_administrativa_id' => $this->unidad->id,
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);

    $this->uath = User::create([
        'email' => 'uath@example.com', 'usuario_ti' => 'uath_u',
        'password' => bcrypt('123456'), 'primer_login' => false,
    ]);
    $this->uath->assignRole('admin-uath');
});

function permisoConcedido(
    Servidor $servidor,
    string $folio,
    string $horaInicio,
    string $horaFin,
    EstadoPermiso $estado = EstadoPermiso::ACTIVO,
    TipoPermiso $tipo = TipoPermiso::PERSONAL,
): PermisoServidor {
    return PermisoServidor::create([
        'servidor_id' => $servidor->id,
        'tipo'        => $tipo->value,
        'fecha'       => Carbon::today()->toDateString(),
        'hora_inicio' => $horaInicio,
        'hora_fin'    => $horaFin,
        'estado'      => $estado->value,
        'vence_en'    => now()->addDays(3),
        'folio'       => $folio,
    ]);
}

function consultarConsolidado(array $extra = []): \Illuminate\Testing\TestResponse
{
    $params = array_merge([
        'fecha_inicio' => Carbon::today()->subDays(5)->toDateString(),
        'fecha_fin'    => Carbon::today()->addDays(5)->toDateString(),
    ], $extra);

    return test()->actingAs(test()->uath, 'sanctum')
        ->getJson('/api/v1/asistencia/consolidado-permisos?' . http_build_query($params));
}

test('varios permisos de un servidor se suman en una sola fila', function () {
    permisoConcedido($this->ana, 'PER-2026-C0001', '08:00', '10:00'); // 120 min
    permisoConcedido($this->ana, 'PER-2026-C0002', '14:00', '15:30'); //  90 min

    $filas = consultarConsolidado()->assertStatus(200)->json('datos.consolidado');

    expect($filas)->toHaveCount(1);

    $fila = $filas[0];

    expect($fila['total_permisos'])->toBe(2)
        ->and($fila['total_minutos'])->toBe(210)
        ->and($fila['tiempo_total'])->toBe('03:30')
        ->and($fila['total_dias'])->toBe(0.44)   // 210 / 480
        ->and($fila['cedula'])->toBe('0808888881')
        ->and($fila['unidad'])->toBe('Dirección Financiera');
});

test('el nombre sale completo y en mayúsculas, con los dos apellidos primero', function () {
    permisoConcedido($this->ana, 'PER-2026-C0003', '08:00', '09:00');

    $filas = consultarConsolidado()->assertStatus(200)->json('datos.consolidado');

    expect($filas[0]['servidor_nombre'])->toBe('ALFA BETA ANA MARÍA');
});

test('cada servidor es una fila y los totales generales cuadran', function () {
    permisoConcedido($this->ana,  'PER-2026-C0004', '08:00', '12:00'); // 240
    permisoConcedido($this->beto, 'PER-2026-C0005', '08:00', '10:00'); // 120
    permisoConcedido($this->beto, 'PER-2026-C0006', '15:00', '16:00'); //  60

    $respuesta = consultarConsolidado()->assertStatus(200);

    $filas   = collect($respuesta->json('datos.consolidado'));
    $totales = $respuesta->json('datos.totales');

    expect($filas)->toHaveCount(2)
        ->and($totales['total_permisos'])->toBe(3)
        ->and($totales['total_minutos'])->toBe(420)
        // 0.50 + 0.38: el total de días es la suma de los días ya redondeados
        // de cada fila, así que puede separarse un céntimo de dividir el total
        // de minutos. Es como se ha calculado siempre y así cuadra con lo que
        // muestra cada línea del informe.
        ->and($totales['total_dias'])->toBe(0.88);

    // Ordenado por apellido: Alfa antes que Zeta.
    expect($filas->pluck('cedula')->all())->toBe(['0808888881', '0808888882']);
});

test('solo cuentan los permisos concedidos', function () {
    permisoConcedido($this->ana, 'PER-2026-C0010', '08:00', '09:00'); // activo, sí
    permisoConcedido($this->ana, 'PER-2026-C0011', '09:00', '10:00',
        EstadoPermiso::VALIDADO_TRABAJO_SOCIAL); // sí

    foreach ([
        ['PER-2026-C0012', EstadoPermiso::PENDIENTE],
        ['PER-2026-C0013', EstadoPermiso::ANULADO],
        ['PER-2026-C0014', EstadoPermiso::RECHAZADO],
        ['PER-2026-C0015', EstadoPermiso::FALTA_INJUSTIFICADA],
    ] as [$folio, $estado]) {
        permisoConcedido($this->ana, $folio, '11:00', '13:00', $estado);
    }

    $filas = consultarConsolidado()->assertStatus(200)->json('datos.consolidado');

    expect($filas[0]['total_permisos'])->toBe(2)
        ->and($filas[0]['total_minutos'])->toBe(120);
});

test('el consolidado es por tipo, y no mezcla', function () {
    permisoConcedido($this->ana, 'PER-2026-C0020', '08:00', '10:00');
    permisoConcedido($this->ana, 'PER-2026-C0021', '14:00', '17:00',
        EstadoPermiso::ACTIVO, TipoPermiso::OFICIAL);

    expect(consultarConsolidado(['tipo' => 'personal'])->json('datos.totales.total_minutos'))
        ->toBe(120);

    expect(consultarConsolidado(['tipo' => 'oficial'])->json('datos.totales.total_minutos'))
        ->toBe(180);
});

test('un permiso fuera del rango no entra', function () {
    $viejo = permisoConcedido($this->ana, 'PER-2026-C0030', '08:00', '10:00');
    $viejo->update(['fecha' => Carbon::today()->subMonths(2)->toDateString()]);

    expect(consultarConsolidado()->json('datos.consolidado'))->toBe([]);
});

test('un rango sin permisos devuelve totales en cero, no un error', function () {
    $respuesta = consultarConsolidado()->assertStatus(200);

    expect($respuesta->json('datos.consolidado'))->toBe([])
        ->and($respuesta->json('datos.totales.total_permisos'))->toBe(0)
        ->and($respuesta->json('datos.totales.total_minutos'))->toBe(0);
});

test('un tipo inventado se rechaza en vez de devolver un informe vacío', function () {
    // Antes cualquier cadena pasaba y el informe salía en blanco: un error de
    // escritura en el filtro parecía «este mes nadie pidió permiso».
    consultarConsolidado(['tipo' => 'personl'])
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['tipo']]);
});

test('el Excel lleva título, período, encabezados, una fila por servidor y totales', function () {
    permisoConcedido($this->ana,  'PER-2026-C0040', '08:00', '10:00');
    permisoConcedido($this->beto, 'PER-2026-C0041', '08:00', '09:00');

    $respuesta = $this->actingAs($this->uath, 'sanctum')
        ->get('/api/v1/asistencia/consolidado-permisos/exportar-excel?' . http_build_query([
            'fecha_inicio' => Carbon::today()->subDays(5)->toDateString(),
            'fecha_fin'    => Carbon::today()->addDays(5)->toDateString(),
        ]))
        ->assertStatus(200);

    expect($respuesta->headers->get('content-type'))->toContain('spreadsheetml');

    $hoja = hojaDelExcelDelConsolidado($respuesta);

    expect($hoja->getTitle())->toBe('Consolidado')
        ->and($hoja->getCell('A1')->getValue())->toBe('Consolidado de permisos — Personal')
        ->and($hoja->getCell('A2')->getValue())->toStartWith('Del ')->toContain('Toda la institución')
        ->and($hoja->rangeToArray('A4:H4')[0])->toBe(['N.º', 'Cédula', 'Servidor', 'Unidad administrativa', 'Permisos', 'Minutos', 'Horas', 'Días'])
        // La cédula como texto: como número, Excel se comía el cero.
        ->and($hoja->getCell('B5')->getValue())->toBe('0808888881')
        ->and($hoja->getCell('B5')->getDataType())->toBe(PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING)
        ->and($hoja->getCell('C5')->getValue())->toBe('ALFA BETA ANA MARÍA')
        ->and($hoja->getCell('F5')->getValue())->toBe(120)
        // Horas y días salen de los minutos, y los totales se suman en Excel.
        ->and($hoja->getStyle('G5')->getNumberFormat()->getFormatCode())->toBe('[h]:mm')
        ->and($hoja->getCell('H5')->getCalculatedValue())->toEqual(0.25)
        ->and($hoja->getCell('A7')->getValue())->toBe('Total')
        ->and($hoja->getCell('F7')->getValue())->toBe('=SUM(F5:F6)')
        ->and($hoja->getCell('F7')->getCalculatedValue())->toEqual(180);
});

test('en enfermedad la cuenta del Excel se llama «Ausencias»', function () {
    permisoConcedido($this->ana, 'PER-2026-C0042', '08:00', '10:00', tipo: TipoPermiso::ENFERMEDAD);

    $hoja = hojaDelExcelDelConsolidado($this->actingAs($this->uath, 'sanctum')
        ->get('/api/v1/asistencia/consolidado-permisos/exportar-excel?' . http_build_query([
            'fecha_inicio' => Carbon::today()->subDays(5)->toDateString(),
            'fecha_fin'    => Carbon::today()->addDays(5)->toDateString(),
            'tipo'         => 'enfermedad',
        ]))->assertStatus(200));

    expect($hoja->getCell('E4')->getValue())->toBe('Ausencias');
});

test('el PDF sale a nombre de Talento Humano, sin «Asistencia», con minutos y sin firmas', function () {
    // El nombre de la unidad marcada en Estructura, tal cual; lo llevaba
    // escrito a mano (revisión de los PDF, 2026-12-08).
    unidadDePrueba(['nombre' => 'Gestión de Talento Humano y Riesgos Laborales', 'es_unidad_talento_humano' => true]);
    permisoConcedido($this->ana, 'PER-2026-C0043', '08:00', '10:00');

    $html = htmlDelPdfDelConsolidado($this->uath, '/api/v1/asistencia/consolidado-permisos/exportar-pdf', [
        'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-30',
    ]);

    expect($html)->toContain('Gestión de Talento Humano y Riesgos Laborales')
        ->not->toContain('Dirección de Talento Humano')
        ->toContain('<h1>Consolidado de permisos</h1>')
        ->toContain('Personal · Del 1 al 30 de noviembre de 2026')
        ->toContain('Toda la institución')
        ->toContain('>Minutos</th>')
        ->not->toContain('Asistencia')
        // Sin firmas (decidido con el usuario). El CSS de casa trae las
        // clases, así que se busca el bloque.
        ->not->toContain('<div class="firmas">');
});

test('la exportación a PDF se genera', function () {
    permisoConcedido($this->ana, 'PER-2026-C0050', '08:00', '10:00');

    $params = http_build_query([
        'fecha_inicio' => Carbon::today()->subDays(5)->toDateString(),
        'fecha_fin'    => Carbon::today()->addDays(5)->toDateString(),
    ]);

    $respuesta = $this->actingAs($this->uath, 'sanctum')
        ->get("/api/v1/asistencia/consolidado-permisos/exportar-pdf?{$params}")
        ->assertStatus(200);

    expect($respuesta->headers->get('content-type'))->toContain('application/pdf');
});

// ── Quién puede pedirlo ──────────────────────────────────────────

/*
| El informe dice, de toda la institución, quién se ausenta y cuánto. Estuvo
| abierto a cualquier usuario autenticado —un servidor raso podía descargarlo
| en Excel— hasta que se cerró con `ver-permisos-todos`.
|
| Aquel arreglo no dejó ninguna prueba detrás, así que hoy quitar el middleware
| no rompe nada visible. Esto no destapa un fallo: lo sostiene.
*/
test('sin el permiso no se consulta ni se exporta', function () {
    $raso = User::create([
        'email' => 'raso@example.com', 'usuario_ti' => 'raso_u',
        'password' => bcrypt('123456'), 'primer_login' => false,
    ]);
    $raso->assignRole('servidor');

    $params = http_build_query([
        'fecha_inicio' => Carbon::today()->subDays(5)->toDateString(),
        'fecha_fin'    => Carbon::today()->addDays(5)->toDateString(),
    ]);

    foreach ([
        '/api/v1/asistencia/consolidado-permisos',
        '/api/v1/asistencia/consolidado-permisos/exportar-excel',
        '/api/v1/asistencia/consolidado-permisos/exportar-pdf',
    ] as $ruta) {
        $this->actingAs($raso, 'sanctum')
            ->getJson("{$ruta}?{$params}")
            ->assertStatus(403);
    }
});

test('con el permiso sí', function () {
    permisoConcedido($this->ana, 'PER-2026-C0060', '08:00', '10:00');

    consultarConsolidado()->assertStatus(200);
});

// ── El orden y el rango ──────────────────────────────────────────

/*
| Dos servidores que se llaman igual quedaban en un orden que Postgres no
| promete: `ORDER BY apellido, nombre` sin desempate. Dos exportaciones del
| mismo período podían traer las filas cambiadas de sitio en un informe que se
| firma. El id las ordena.
|
| Es una prueba de guarda, no una reproducción: con dos filas el motor devuelve
| el mismo orden con desempate y sin él, y no se puede forzar de forma fiable a
| que no lo haga. Lo que fija es la intención —el orden lo decide el id— para
| que quitar ese `orderBy` se note aquí y no en un informe firmado.
*/
test('dos servidores homónimos salen siempre en el mismo orden', function () {
    $unidad = $this->unidad;

    $gemelos = collect(range(1, 2))->map(fn ($i) => Servidor::create([
        'cedula' => '08077777'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'nombre' => 'Juan', 'apellido' => 'Perez',
        'puesto_id' => puestoDePrueba($unidad)->id,
        'unidad_administrativa_id' => $unidad->id,
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]));

    foreach ($gemelos as $i => $servidor) {
        permisoConcedido($servidor, 'PER-2026-C007'.$i, '08:00', '09:00');
    }

    $esperado = $gemelos->sortBy('id')->pluck('cedula')->values()->all();

    foreach (range(1, 3) as $_) {
        $filas = collect(consultarConsolidado()->json('datos.consolidado'))
            ->whereIn('cedula', $esperado)
            ->pluck('cedula')
            ->values()
            ->all();

        expect($filas)->toBe($esperado);
    }
});

test('un rango de más de cinco años se rechaza', function () {
    consultarConsolidado([
        'fecha_inicio' => '1900-01-01',
        'fecha_fin'    => '2100-12-31',
    ])
        ->assertStatus(422)
        ->assertJsonPath('errores.fecha_fin.0', 'El consolidado abarca como máximo 5 años; el rango pedido es mayor.');
});

test('un rango largo pero razonable pasa', function () {
    permisoConcedido($this->ana, 'PER-2026-C0080', '08:00', '10:00');

    consultarConsolidado([
        'fecha_inicio' => Carbon::today()->subYears(2)->toDateString(),
        'fecha_fin'    => Carbon::today()->addDays(5)->toDateString(),
    ])->assertStatus(200);
});

// ── El filtro por servidor ───────────────────────────────────────

/*
| Sin `servidor_id` el informe es de toda la institución; con él, de una sola
| persona: la tabla, los totales y las dos exportaciones. Que el archivo diga
| lo mismo que la pantalla es el punto del filtro.
*/
test('con servidor_id el informe es de esa persona y de nadie más', function () {
    permisoConcedido($this->ana,  'PER-2026-C0090', '08:00', '12:00'); // 240
    permisoConcedido($this->beto, 'PER-2026-C0091', '08:00', '10:00'); // 120

    $respuesta = consultarConsolidado(['servidor_id' => $this->ana->id])->assertStatus(200);

    $filas   = $respuesta->json('datos.consolidado');
    $totales = $respuesta->json('datos.totales');

    expect($filas)->toHaveCount(1)
        ->and($filas[0]['cedula'])->toBe('0808888881')
        ->and($totales['total_minutos'])->toBe(240)
        ->and($totales['total_permisos'])->toBe(1)
        ->and($totales['tiempo_total'])->toBe('04:00');
});

test('sin servidor_id siguen saliendo todos', function () {
    permisoConcedido($this->ana,  'PER-2026-C0092', '08:00', '12:00');
    permisoConcedido($this->beto, 'PER-2026-C0093', '08:00', '10:00');

    expect(consultarConsolidado()->json('datos.consolidado'))->toHaveCount(2);
});

test('un servidor sin permisos en el rango devuelve vacío, no un error', function () {
    permisoConcedido($this->beto, 'PER-2026-C0094', '08:00', '10:00');

    $respuesta = consultarConsolidado(['servidor_id' => $this->ana->id])->assertStatus(200);

    expect($respuesta->json('datos.consolidado'))->toBe([])
        ->and($respuesta->json('datos.totales.total_minutos'))->toBe(0);
});

test('un servidor que no existe se rechaza', function () {
    consultarConsolidado(['servidor_id' => 999999])
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['servidor_id']]);
});

test('la exportación respeta el filtro, para que el archivo diga lo que la pantalla', function () {
    permisoConcedido($this->ana,  'PER-2026-C0095', '08:00', '12:00');
    permisoConcedido($this->beto, 'PER-2026-C0096', '08:00', '10:00');

    $params = http_build_query([
        'fecha_inicio' => Carbon::today()->subDays(5)->toDateString(),
        'fecha_fin'    => Carbon::today()->addDays(5)->toDateString(),
        'servidor_id'  => $this->ana->id,
    ]);

    $excel = textoDelExcelDelConsolidado($this->actingAs($this->uath, 'sanctum')
        ->get("/api/v1/asistencia/consolidado-permisos/exportar-excel?{$params}")
        ->assertStatus(200));

    expect($excel)->toContain('0808888881')
        ->and($excel)->not->toContain('0808888882');
});

test('el PDF filtrado se genera', function () {
    permisoConcedido($this->ana, 'PER-2026-C0097', '08:00', '10:00');

    $params = http_build_query([
        'fecha_inicio' => Carbon::today()->subDays(5)->toDateString(),
        'fecha_fin'    => Carbon::today()->addDays(5)->toDateString(),
        'servidor_id'  => $this->ana->id,
    ]);

    $respuesta = $this->actingAs($this->uath, 'sanctum')
        ->get("/api/v1/asistencia/consolidado-permisos/exportar-pdf?{$params}")
        ->assertStatus(200);

    expect($respuesta->headers->get('content-type'))->toContain('application/pdf');
});

// ── El filtro por unidad ─────────────────────────────────────────

/*
| La unidad incluye lo que cuelga de ella.
|
| El consolidado muestra el NOMBRE de la unidad, que sale de un join, así que
| un filtro hecho en el navegador solo podría comparar esa cadena y dejaría
| fuera a los servidores de las unidades hijas. Filtrar por una dirección tiene
| que traer a sus jefaturas y subprocesos, que es lo que Talento Humano pide
| para cerrar el mes, y eso solo lo sabe el backend.
*/
test('filtrar por una dirección incluye a las unidades que cuelgan de ella', function () {
    $hija = unidadDePrueba([
        'nombre' => 'Jefatura de Tesorería',
        'nivel' => 2,
        'unidad_padre_id' => $this->unidad->id,
    ]);

    $deLaHija = Servidor::create([
        'cedula' => '0808888883', 'nombre' => 'Carla', 'apellido' => 'Hija',
        'puesto_id' => puestoDePrueba($hija)->id,
        'unidad_administrativa_id' => $hija->id,
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);

    // Ana está en la dirección; Carla, en la jefatura que cuelga de ella.
    permisoConcedido($this->ana, 'PER-2026-C0100', '08:00', '10:00'); // 120
    permisoConcedido($deLaHija,  'PER-2026-C0101', '08:00', '09:00'); //  60

    $respuesta = consultarConsolidado([
        'unidad_administrativa_id' => $this->unidad->id,
    ])->assertStatus(200);

    $cedulas = collect($respuesta->json('datos.consolidado'))->pluck('cedula')->all();

    expect($cedulas)->toContain('0808888881')   // la de la dirección
        ->and($cedulas)->toContain('0808888883') // la de la jefatura hija
        ->and($respuesta->json('datos.totales.total_minutos'))->toBe(180);
});

test('filtrar por la unidad hija no arrastra a la madre', function () {
    $hija = unidadDePrueba([
        'nombre' => 'Jefatura de Tesorería',
        'nivel' => 2,
        'unidad_padre_id' => $this->unidad->id,
    ]);

    $deLaHija = Servidor::create([
        'cedula' => '0808888884', 'nombre' => 'Diego', 'apellido' => 'Hijo',
        'puesto_id' => puestoDePrueba($hija)->id,
        'unidad_administrativa_id' => $hija->id,
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);

    permisoConcedido($this->ana, 'PER-2026-C0102', '08:00', '10:00');
    permisoConcedido($deLaHija,  'PER-2026-C0103', '08:00', '09:00');

    $cedulas = collect(
        consultarConsolidado(['unidad_administrativa_id' => $hija->id])
            ->assertStatus(200)
            ->json('datos.consolidado')
    )->pluck('cedula')->all();

    expect($cedulas)->toBe(['0808888884']);
});

test('una unidad que no existe se rechaza', function () {
    consultarConsolidado(['unidad_administrativa_id' => 999999])
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['unidad_administrativa_id']]);
});

test('el servidor manda sobre la unidad', function () {
    $otra = unidadDePrueba(['nombre' => 'Dirección Ajena', 'nivel' => 1]);

    permisoConcedido($this->ana, 'PER-2026-C0104', '08:00', '10:00');

    // Ana no está en «Dirección Ajena». Si los dos filtros se combinaran, el
    // informe saldría vacío; el servidor manda y la unidad se ignora.
    $filas = consultarConsolidado([
        'servidor_id' => $this->ana->id,
        'unidad_administrativa_id' => $otra->id,
    ])->assertStatus(200)->json('datos.consolidado');

    expect($filas)->toHaveCount(1)
        ->and($filas[0]['cedula'])->toBe('0808888881');
});

test('la exportación respeta el filtro por unidad', function () {
    $otra = unidadDePrueba(['nombre' => 'Dirección Ajena', 'nivel' => 1]);

    $ajeno = Servidor::create([
        'cedula' => '0808888885', 'nombre' => 'Elena', 'apellido' => 'Ajena',
        'puesto_id' => puestoDePrueba($otra)->id,
        'unidad_administrativa_id' => $otra->id,
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);

    permisoConcedido($this->ana, 'PER-2026-C0105', '08:00', '10:00');
    permisoConcedido($ajeno,     'PER-2026-C0106', '08:00', '09:00');

    $params = http_build_query([
        'fecha_inicio' => Carbon::today()->subDays(5)->toDateString(),
        'fecha_fin'    => Carbon::today()->addDays(5)->toDateString(),
        'unidad_administrativa_id' => $this->unidad->id,
    ]);

    $excel = textoDelExcelDelConsolidado($this->actingAs($this->uath, 'sanctum')
        ->get("/api/v1/asistencia/consolidado-permisos/exportar-excel?{$params}")
        ->assertStatus(200));

    expect($excel)->toContain('0808888881')
        ->and($excel)->not->toContain('0808888885');
});

// ── El filtro por marcación ──────────────────────────────────────

/*
| Solo entran los servidores con la marcación habilitada... salvo en enfermedad.
|
| Regla de Talento Humano: el consolidado lo componen los servidores —LOSEP y
| Código del Trabajo— de cualquier nombramiento que marque, excepto Libre
| Nombramiento y Remoción y Elección Popular. Esa excepción no hace falta
| programarla: `TipoNombramiento::admiteMarcacion()` ya se la niega a los dos y
| el backend fuerza `puede_marcar` a falso, así que queda una sola condición.
|
| Enfermedad va exenta porque su consolidado alimenta el indicador de
| Ausentismo por Enfermedad de Riesgos Laborales: dejar fuera a un enfermo por
| no marcar subestimaría el ausentismo institucional.
*/
test('sin marcación habilitada no sale en el consolidado', function () {
    $this->ana->update(['puede_marcar' => false]);
    $this->beto->update(['puede_marcar' => true]);

    permisoConcedido($this->ana,  'PER-2026-C0110', '08:00', '10:00');
    permisoConcedido($this->beto, 'PER-2026-C0111', '08:00', '09:00');

    $cedulas = collect(consultarConsolidado()->assertStatus(200)->json('datos.consolidado'))
        ->pluck('cedula')->all();

    expect($cedulas)->toBe(['0808888882']);
});

test('con marcación habilitada sí', function () {
    $this->ana->update(['puede_marcar' => true]);

    permisoConcedido($this->ana, 'PER-2026-C0112', '08:00', '10:00');

    $cedulas = collect(consultarConsolidado()->assertStatus(200)->json('datos.consolidado'))
        ->pluck('cedula')->all();

    expect($cedulas)->toBe(['0808888881']);
});

test('los totales tampoco cuentan a quien no marca', function () {
    $this->ana->update(['puede_marcar' => false]);
    $this->beto->update(['puede_marcar' => true]);

    permisoConcedido($this->ana,  'PER-2026-C0113', '08:00', '12:00'); // 240, fuera
    permisoConcedido($this->beto, 'PER-2026-C0114', '08:00', '10:00'); // 120, dentro

    expect(consultarConsolidado()->json('datos.totales.total_minutos'))->toBe(120);
});

test('en ENFERMEDAD el filtro no aplica: el enfermo cuenta aunque no marque', function () {
    $this->ana->update(['puede_marcar' => false]);

    permisoConcedido($this->ana, 'PER-2026-C0115', '08:00', '10:00',
        EstadoPermiso::ACTIVO, TipoPermiso::ENFERMEDAD);

    $filas = consultarConsolidado(['tipo' => 'enfermedad'])
        ->assertStatus(200)
        ->json('datos.consolidado');

    expect(collect($filas)->pluck('cedula')->all())->toBe(['0808888881'])
        ->and(collect($filas)->first()['total_minutos'])->toBe(120);
});

test('y la exportación respeta el filtro de marcación', function () {
    $this->ana->update(['puede_marcar' => false]);
    $this->beto->update(['puede_marcar' => true]);

    permisoConcedido($this->ana,  'PER-2026-C0116', '08:00', '10:00');
    permisoConcedido($this->beto, 'PER-2026-C0117', '08:00', '09:00');

    $params = http_build_query([
        'fecha_inicio' => Carbon::today()->subDays(5)->toDateString(),
        'fecha_fin'    => Carbon::today()->addDays(5)->toDateString(),
    ]);

    $excel = textoDelExcelDelConsolidado($this->actingAs($this->uath, 'sanctum')
        ->get("/api/v1/asistencia/consolidado-permisos/exportar-excel?{$params}")
        ->assertStatus(200));

    expect($excel)->toContain('0808888882')
        ->and($excel)->not->toContain('0808888881');
});

// ── Los filtros por régimen laboral y por lugar de trabajo ───────

/*
| El régimen es el de la ficha del servidor, hoy; el lugar de trabajo, el del
| contrato vigente. Los dos se suman a la unidad, y el servidor manda sobre
| todos: elegida una persona, ninguno puede recortar nada útil.
*/

/** Un contrato vigente con su lugar de trabajo. */
function contratoConLugar(Servidor $servidor, ?string $lugar, string $estado = 'vigente'): \App\Models\Expediente\ContratoServidor
{
    return \App\Models\Expediente\ContratoServidor::create([
        'servidor_id'              => $servidor->id,
        'tipo_nombramiento'        => \App\Enums\TipoNombramiento::PERMANENTE->value,
        'unidad_administrativa_id' => $servidor->unidad_administrativa_id,
        'puesto_id'                => $servidor->puesto_id,
        'fecha_inicio'             => '2020-01-01',
        'estado'                   => $estado,
        'lugar_trabajo'            => $lugar,
    ]);
}

test('filtrar por régimen deja solo a los de ese régimen', function () {
    $this->beto->update(['regimen_laboral' => RegimenLaboral::CODIGO_TRABAJO]);

    permisoConcedido($this->ana,  'PER-2026-C0200', '08:00', '10:00'); // LOSEP
    permisoConcedido($this->beto, 'PER-2026-C0201', '08:00', '09:00'); // CT

    $respuesta = consultarConsolidado(['regimen_laboral' => 'codigo_trabajo'])->assertStatus(200);

    expect(collect($respuesta->json('datos.consolidado'))->pluck('cedula')->all())->toBe(['0808888882'])
        ->and($respuesta->json('datos.totales.total_minutos'))->toBe(60)
        ->and($respuesta->json('datos.filtros.regimen_laboral'))->toBe('codigo_trabajo');
});

test('un régimen inventado se rechaza', function () {
    consultarConsolidado(['regimen_laboral' => 'nombramiento_magico'])
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['regimen_laboral']]);
});

test('filtrar por lugar de trabajo mira el contrato vigente', function () {
    contratoConLugar($this->ana, 'San Mateo');
    contratoConLugar($this->beto, 'Edificio Central');

    permisoConcedido($this->ana,  'PER-2026-C0210', '08:00', '10:00');
    permisoConcedido($this->beto, 'PER-2026-C0211', '08:00', '09:00');

    $respuesta = consultarConsolidado(['lugar_trabajo' => 'San Mateo'])->assertStatus(200);

    expect(collect($respuesta->json('datos.consolidado'))->pluck('cedula')->all())->toBe(['0808888881'])
        ->and($respuesta->json('datos.filtros.lugar_trabajo'))->toBe('San Mateo');
});

test('el lugar de un contrato que ya terminó no cuenta, ni quien no tiene lugar', function () {
    // Ana estuvo en San Mateo, pero ese contrato terminó; Beto no tiene lugar.
    contratoConLugar($this->ana, 'San Mateo', 'terminado');
    contratoConLugar($this->beto, null);

    permisoConcedido($this->ana,  'PER-2026-C0212', '08:00', '10:00');
    permisoConcedido($this->beto, 'PER-2026-C0213', '08:00', '09:00');

    $respuesta = consultarConsolidado(['lugar_trabajo' => 'San Mateo'])->assertStatus(200);

    // No salen, pero el informe dice que faltan.
    expect($respuesta->json('datos.consolidado'))->toBe([])
        ->and($respuesta->json('datos.sin_lugar'))->toBe(2);
});

test('un contrato nuevo mueve al servidor de lugar', function () {
    // Un servidor no tiene dos contratos vigentes: `ContratoServidorObserver`
    // termina el anterior al crear el nuevo. Cuenta solo el lugar del nuevo.
    $anterior = contratoConLugar($this->ana, 'San Mateo');
    contratoConLugar($this->ana, 'Edificio Central');

    permisoConcedido($this->ana, 'PER-2026-C0214', '08:00', '10:00');

    $enElCentral = consultarConsolidado(['lugar_trabajo' => 'Edificio Central'])->assertStatus(200);

    expect($anterior->fresh()->estado)->toBe(\App\Enums\EstadoContrato::TERMINADO)
        ->and(consultarConsolidado(['lugar_trabajo' => 'San Mateo'])->json('datos.consolidado'))->toBe([])
        ->and($enElCentral->json('datos.consolidado'))->toHaveCount(1)
        ->and($enElCentral->json('datos.totales.total_minutos'))->toBe(120);
});

test('el lugar se compara sin mayúsculas, tildes ni espacios de más', function () {
    // Escrito a mano antes de la lista, sin tilde y con espacios.
    contratoConLugar($this->ana, '  edificio   del dispensario medico ');

    permisoConcedido($this->ana, 'PER-2026-C0215', '08:00', '10:00');

    $respuesta = consultarConsolidado(['lugar_trabajo' => 'Edificio del Dispensario Médico'])->assertStatus(200);

    expect(collect($respuesta->json('datos.consolidado'))->pluck('cedula')->all())->toBe(['0808888881'])
        ->and($respuesta->json('datos.sin_lugar'))->toBe(0);
});

/** Otro servidor LOSEP de la unidad de prueba. */
function servidorDelConsolidado(string $cedula, string $nombre, array $extra = []): Servidor
{
    return Servidor::create(array_merge([
        'cedula' => $cedula, 'nombre' => $nombre, 'apellido' => 'Prueba',
        'puesto_id' => puestoDePrueba(test()->unidad)->id,
        'unidad_administrativa_id' => test()->unidad->id,
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ], $extra));
}

test('sin_lugar cuenta a quien el filtro por lugar deja fuera, y a nadie más', function () {
    $carla = servidorDelConsolidado('0808888883', 'Carla');
    $dario = servidorDelConsolidado('0808888884', 'Dario');
    $elena = servidorDelConsolidado('0808888885', 'Elena');
    servidorDelConsolidado('0808888887', 'Gina'); // sin contrato, pero sin permisos

    // Ana no tiene contrato vigente.
    contratoConLugar($this->beto, null);           // sin lugar
    contratoConLugar($carla, 'Esmeraldas');        // de antes de la lista, fuera de ella
    contratoConLugar($dario, 'Edificio Central');  // en otro de los tres
    contratoConLugar($elena, 'San Mateo');         // el lugar pedido

    foreach ([$this->ana, $this->beto, $carla, $dario, $elena] as $i => $servidor) {
        permisoConcedido($servidor, "PER-2026-C030{$i}", '08:00', '09:00');
    }

    $respuesta = consultarConsolidado(['lugar_trabajo' => 'San Mateo'])->assertStatus(200);

    // Ana, Beto y Carla. Dario tiene lugar, solo que es otro; Gina no pidió nada.
    expect(collect($respuesta->json('datos.consolidado'))->pluck('cedula')->all())->toBe(['0808888885'])
        ->and($respuesta->json('datos.sin_lugar'))->toBe(3);
});

test('sin_lugar respeta la unidad y el régimen', function () {
    $otra = unidadDePrueba(['nombre' => 'Dirección Ajena', 'nivel' => 1]);
    $ajeno = Servidor::create([
        'cedula' => '0808888886', 'nombre' => 'Fabio', 'apellido' => 'Ajeno',
        'puesto_id' => puestoDePrueba($otra)->id,
        'unidad_administrativa_id' => $otra->id,
        'regimen_laboral' => RegimenLaboral::CODIGO_TRABAJO, 'estado' => true,
    ]);
    $this->beto->update(['regimen_laboral' => RegimenLaboral::CODIGO_TRABAJO]);

    // Ninguno de los tres tiene contrato vigente.
    permisoConcedido($this->ana,  'PER-2026-C0310', '08:00', '09:00'); // LOSEP, la unidad
    permisoConcedido($this->beto, 'PER-2026-C0311', '08:00', '09:00'); // CT, la unidad
    permisoConcedido($ajeno,      'PER-2026-C0312', '08:00', '09:00'); // CT, otra unidad

    $respuesta = consultarConsolidado([
        'unidad_administrativa_id' => $this->unidad->id,
        'regimen_laboral'          => 'codigo_trabajo',
        'lugar_trabajo'            => 'San Mateo',
    ])->assertStatus(200);

    expect($respuesta->json('datos.sin_lugar'))->toBe(1);
});

test('sin filtro de lugar, sin_lugar es null', function () {
    permisoConcedido($this->ana, 'PER-2026-C0320', '08:00', '09:00');

    $datos = consultarConsolidado()->assertStatus(200)->json('datos');

    expect($datos)->toHaveKey('sin_lugar')
        ->and($datos['sin_lugar'])->toBeNull();
});

test('el régimen y el lugar se combinan con la unidad', function () {
    $otra = unidadDePrueba(['nombre' => 'Dirección Ajena', 'nivel' => 1]);
    $ajeno = Servidor::create([
        'cedula' => '0808888886', 'nombre' => 'Fabio', 'apellido' => 'Ajeno',
        'puesto_id' => puestoDePrueba($otra)->id,
        'unidad_administrativa_id' => $otra->id,
        'regimen_laboral' => RegimenLaboral::CODIGO_TRABAJO, 'estado' => true,
    ]);
    $this->beto->update(['regimen_laboral' => RegimenLaboral::CODIGO_TRABAJO]);

    contratoConLugar($this->ana, 'San Mateo');
    contratoConLugar($this->beto, 'San Mateo');
    contratoConLugar($ajeno, 'San Mateo');

    permisoConcedido($this->ana,  'PER-2026-C0220', '08:00', '10:00'); // LOSEP, la unidad
    permisoConcedido($this->beto, 'PER-2026-C0221', '08:00', '09:00'); // CT, la unidad
    permisoConcedido($ajeno,      'PER-2026-C0222', '08:00', '09:00'); // CT, otra unidad

    $cedulas = collect(consultarConsolidado([
        'unidad_administrativa_id' => $this->unidad->id,
        'regimen_laboral'          => 'codigo_trabajo',
        'lugar_trabajo'            => 'San Mateo',
    ])->assertStatus(200)->json('datos.consolidado'))->pluck('cedula')->all();

    expect($cedulas)->toBe(['0808888882']);
});

test('el servidor manda también sobre el régimen y el lugar', function () {
    permisoConcedido($this->ana, 'PER-2026-C0230', '08:00', '10:00');

    // Ana es LOSEP y no tiene lugar registrado: combinados, saldría vacío.
    $respuesta = consultarConsolidado([
        'servidor_id'     => $this->ana->id,
        'regimen_laboral' => 'codigo_trabajo',
        'lugar_trabajo'   => 'San Mateo',
    ])->assertStatus(200);

    expect($respuesta->json('datos.consolidado'))->toHaveCount(1)
        ->and($respuesta->json('datos.filtros.regimen_laboral'))->toBeNull()
        ->and($respuesta->json('datos.filtros.lugar_trabajo'))->toBeNull();
});

test('la exportación respeta el régimen y el lugar, y lo dice en el alcance', function () {
    $this->beto->update(['regimen_laboral' => RegimenLaboral::CODIGO_TRABAJO]);
    contratoConLugar($this->ana, 'San Mateo');
    contratoConLugar($this->beto, 'San Mateo');

    permisoConcedido($this->ana,  'PER-2026-C0240', '08:00', '10:00');
    permisoConcedido($this->beto, 'PER-2026-C0241', '08:00', '09:00');

    $params = [
        'fecha_inicio'    => Carbon::today()->subDays(5)->toDateString(),
        'fecha_fin'       => Carbon::today()->addDays(5)->toDateString(),
        'regimen_laboral' => 'codigo_trabajo',
        'lugar_trabajo'   => 'San Mateo',
    ];

    $excel = textoDelExcelDelConsolidado($this->actingAs($this->uath, 'sanctum')
        ->get('/api/v1/asistencia/consolidado-permisos/exportar-excel?' . http_build_query($params))
        ->assertStatus(200));

    expect($excel)->toContain('0808888882')
        ->and($excel)->not->toContain('0808888881')
        ->and($excel)->toContain('Toda la institución · Régimen: Código del Trabajo · Lugar de trabajo: San Mateo');

    $html = htmlDelPdfDelConsolidado($this->uath, '/api/v1/asistencia/consolidado-permisos/exportar-pdf', $params);

    expect($html)->toContain('Régimen: Código del Trabajo · Lugar de trabajo: San Mateo')
        ->and($html)->toContain('0808888882')
        ->and($html)->not->toContain('0808888881');
});

test('el PDF y el Excel dicen a cuántos deja fuera el lugar, solo si falta alguien', function () {
    contratoConLugar($this->beto, 'San Mateo');

    permisoConcedido($this->ana,  'PER-2026-C0250', '08:00', '10:00'); // sin contrato
    permisoConcedido($this->beto, 'PER-2026-C0251', '08:00', '09:00');

    $params = [
        'fecha_inicio'  => Carbon::today()->subDays(5)->toDateString(),
        'fecha_fin'     => Carbon::today()->addDays(5)->toDateString(),
        'lugar_trabajo' => 'San Mateo',
    ];
    $nota = 'No incluye a 1 servidor con permisos en el período que no tiene en su contrato vigente uno de los tres lugares de trabajo.';
    $excel = fn () => textoDelExcelDelConsolidado($this->actingAs($this->uath, 'sanctum')
        ->get('/api/v1/asistencia/consolidado-permisos/exportar-excel?' . http_build_query($params))
        ->assertStatus(200));
    $pdf = fn () => htmlDelPdfDelConsolidado($this->uath, '/api/v1/asistencia/consolidado-permisos/exportar-pdf', $params);

    expect($excel())->toContain($nota)
        ->and($pdf())->toContain($nota);

    // Con Ana también en San Mateo ya no falta nadie.
    contratoConLugar($this->ana, 'San Mateo');

    expect($excel())->not->toContain('No incluye')
        ->and($pdf())->not->toContain('No incluye');
});

/** La hoja del Excel descargado, abierta del archivo y no del arreglo. */
function hojaDelExcelDelConsolidado(\Illuminate\Testing\TestResponse $respuesta): PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
{
    return PhpOffice\PhpSpreadsheet\IOFactory::load($respuesta->getFile()->getPathname())->getActiveSheet();
}

/** Todo el texto de la hoja, para buscar quién sale y quién no. */
function textoDelExcelDelConsolidado(\Illuminate\Testing\TestResponse $respuesta): string
{
    return collect(hojaDelExcelDelConsolidado($respuesta)->toArray(null, false, false))
        ->flatten()->filter()->implode("\n");
}

/**
 * El HTML del PDF con los mismos datos que le pasa el controlador: se capturan
 * al generarlo. Así la prueba falla también si el controlador deja de mandar
 * algo que la vista usa.
 */
function htmlDelPdfDelConsolidado(\App\Models\User $quien, string $ruta, array $params): string
{
    $datos = null;
    \Illuminate\Support\Facades\View::composer('permisos.consolidado-pdf', function ($vista) use (&$datos) {
        $datos = $vista->getData();
    });

    test()->actingAs($quien, 'sanctum')->get($ruta . '?' . http_build_query($params))->assertStatus(200);

    return view('permisos.consolidado-pdf', $datos)->render();
}
