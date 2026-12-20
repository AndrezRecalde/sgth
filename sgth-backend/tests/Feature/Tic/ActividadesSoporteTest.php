<?php

use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\InventarioTi\Ubicacion;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
| Las actividades de soporte técnico de cada persona de TIC en un rango de
| fechas (pedido del 2026-12-11): lo que el sistema ya registró al hacer el
| trabajo. Cada técnico ve las suyas; las de otro, el jefe de TIC y el
| coordinador de la mesa de ayuda.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

const URL_ACTIVIDADES_SOPORTE = '/api/v1/tic/actividades-soporte';

beforeEach(function () {
    $this->seed(RolPermisoSeeder::class);
    Servidor::unguard();

    $this->servidorTecnico = Servidor::create(['cedula' => '0807070701', 'nombre' => 'Luis', 'apellido' => 'Quiñónez', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);
    $this->tecnico = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $this->servidorTecnico->id]);
    $this->tecnico->assignRole('tecnico-dtic');
    $this->otroTecnico = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->otroTecnico->assignRole('tecnico-dtic');
    $this->jefe = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->jefe->assignRole('jefe-tic');
    $this->coordinador = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->coordinador->assignRole('coordinador-mesa-ayuda');

    $this->solicitante = Servidor::create(['cedula' => '0807070702', 'nombre' => 'Rosa', 'apellido' => 'Cortez', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);
    $tipo = DB::table('tipos_bien')->insertGetId(['nombre' => 'Computador']);
    $marca = DB::table('marcas')->insertGetId(['nombre' => 'Dell']);
    $this->equipo = DB::table('bienes_informaticos')->insertGetId([
        'codigo_qr' => '904001-QR', 'codigo_institucional' => '904001', 'tipo_bien_id' => $tipo, 'marca_id' => $marca,
        'modelo' => 'OptiPlex 3000', 'estado_operativo' => 'en_uso', 'condicion_fisica' => 'bueno',
    ]);
});

function ticketResueltoPor(User $tecnico, string $cuando, string $asunto): void
{
    static $n = 900;
    $n++;
    DB::table('tickets')->insert([
        'codigo_ticket' => "TIC-2026-{$n}", 'solicitante_id' => test()->solicitante->id, 'tipo_ticket' => 'atencion',
        'asunto' => $asunto, 'descripcion' => 'No enciende.', 'estado' => 'cerrado',
        'tecnico_id' => $tecnico->id, 'resuelto_por' => $tecnico->id, 'resuelto_en' => $cuando, 'solucion' => 'Se cambió la fuente.',
        'created_at' => $cuando, 'updated_at' => $cuando,
    ]);
}

/** Un poco de todo para el técnico en diciembre, y lo que no debe contarse. */
function trabajoDeDiciembre(): void
{
    $t = test();
    ticketResueltoPor($t->tecnico, '2026-12-03 10:15:00', 'El equipo no enciende');
    ticketResueltoPor($t->tecnico, '2026-11-28 09:00:00', 'Fuera del rango');
    ticketResueltoPor($t->otroTecnico, '2026-12-04 11:00:00', 'De otro técnico');

    DB::table('mantenimientos_bien')->insert([
        ['bien_informatico_id' => $t->equipo, 'tipo_mantenimiento' => 'preventivo', 'descripcion' => 'Limpieza interna',
         'fecha_mantenimiento' => '2026-12-05', 'tecnico_id' => $t->tecnico->id, 'anulado_en' => null],
        ['bien_informatico_id' => $t->equipo, 'tipo_mantenimiento' => 'correctivo', 'descripcion' => 'Anulado por error',
         'fecha_mantenimiento' => '2026-12-05', 'tecnico_id' => $t->tecnico->id, 'anulado_en' => '2026-12-06 08:00:00'],
    ]);

    $prestamo = DB::table('prestamos_equipo')->insertGetId([
        'folio' => 'PRE-2026-00777', 'servidor_id' => $t->solicitante->id, 'motivo' => 'Reunión', 'lugar_uso' => 'Sala 3',
        'estado' => 'devuelto', 'inicio_previsto' => '2026-12-07 09:00:00', 'fin_previsto' => '2026-12-07 12:00:00',
        'entregado_por' => $t->tecnico->id, 'entregado_en' => '2026-12-07 09:05:00',
        'recibido_por' => $t->tecnico->id, 'devuelto_en' => '2026-12-07 11:50:00',
    ]);
    DB::table('prestamo_items')->insert([
        'prestamo_equipo_id' => $prestamo, 'bien_informatico_id' => $t->equipo, 'inicio' => '2026-12-07 09:00:00', 'fin' => '2026-12-07 12:00:00',
    ]);

    $toner = DB::table('consumibles')->insertGetId(['descripcion' => 'Tóner HP 85A', 'tipo' => 'toner', 'presentacion' => 'unidad', 'created_by' => $t->tecnico->id]);
    // La entrega se guarda en negativo: resta del saldo.
    $mov = fn (string $tipo, ?string $anulado) => [
        'consumible_id' => $toner, 'tipo' => $tipo, 'cantidad' => $tipo === 'entrega' ? -1 : 1, 'afecta_saldo' => true, 'fecha' => '2026-12-08',
        'registrado_por' => $t->tecnico->id, 'anulado_en' => $anulado, 'bien_informatico_id' => $t->equipo,
    ];
    DB::table('movimientos_consumible')->insert([$mov('entrega', null), $mov('entrega', '2026-12-08 10:00:00'), $mov('ingreso', null)]);

    DB::table('bajas_bien')->insert([
        'bien_informatico_id' => $t->equipo, 'estado' => 'propuesta', 'motivo' => 'obsolescencia',
        'diagnostico' => 'La placa ya no se consigue.', 'fecha_informe' => '2026-12-09', 'informado_por' => $t->tecnico->id,
    ]);

    $constatacion = DB::table('constataciones')->insertGetId([
        'nombre' => 'Piso 2, diciembre', 'ubicacion_id' => Ubicacion::value('id'), 'iniciada_por' => $t->jefe->id, 'estado' => 'en_curso',
    ]);
    foreach (range(1, 3) as $i) {
        $bien = DB::table('bienes_informaticos')->insertGetId([
            'codigo_qr' => "90500{$i}-QR", 'codigo_institucional' => "90500{$i}", 'tipo_bien_id' => DB::table('tipos_bien')->value('id'),
            'marca_id' => DB::table('marcas')->value('id'), 'estado_operativo' => 'disponible', 'condicion_fisica' => 'bueno',
        ]);
        DB::table('constatacion_items')->insert([
            'constatacion_id' => $constatacion, 'bien_informatico_id' => $bien, 'resultado' => 'en_su_lugar',
            'escaneado_por' => $t->tecnico->id, 'escaneado_en' => "2026-12-10 0{$i}:30:00",
        ]);
    }
}

test('el técnico ve lo que hizo en el rango, sin lo anulado ni lo de otros', function () {
    trabajoDeDiciembre();

    $datos = $this->actingAs($this->tecnico, 'sanctum')
        ->getJson(URL_ACTIVIDADES_SOPORTE . '?desde=2026-12-01&hasta=2026-12-31')->assertOk()->json('datos');

    // Las actividades relevantes las cubre ActividadesRelevantesTest (2026-12-14).
    expect($datos['resumen'])->toBe([
        'ticket' => 1, 'actividad' => 0, 'mantenimiento' => 1, 'entrega' => 1, 'recepcion' => 1, 'consumible' => 1, 'baja' => 1, 'constatacion' => 1,
        // Lo del proveedor lo cubre DocumentosDelProveedorTest (2026-12-20).
        'escalamiento' => 0, 'gestion_proveedor' => 0,
    ])
        ->and(collect($datos['actividades'])->pluck('tipo')->all())
        ->toBe(['ticket', 'mantenimiento', 'entrega', 'recepcion', 'consumible', 'baja', 'constatacion'])
        ->and($datos['actividades'][0])->toMatchArray(['fecha' => '2026-12-03', 'descripcion' => 'El equipo no enciende'])
        // La hora solo ordena: el informe no la muestra.
        ->and($datos['actividades'][0])->not->toHaveKey('hora')
        ->and($datos['actividades'][0]['detalle'])->toContain('Solicitante: Cortez Rosa')
        ->and($datos['actividades'][2])->toMatchArray(['referencia' => 'PRE-2026-00777', 'descripcion' => 'Entregó en préstamo a Cortez Rosa'])
        ->and($datos['actividades'][4]['descripcion'])->toBe('Entregó 1 × Tóner HP 85A')
        ->and($datos['actividades'][5]['descripcion'])->toBe('Propuso la baja por Obsolescencia')
        // Las constataciones van por recorrido y día, no equipo por equipo.
        ->and($datos['actividades'][6])->toMatchArray(['referencia' => 'Piso 2, diciembre', 'descripcion' => 'Escaneó 3 equipos en la constatación física']);
});

test('la baja que se propuso al resolver un ticket dice cuál (2026-12-16)', function () {
    trabajoDeDiciembre();
    $ticket = DB::table('tickets')->where('asunto', 'El equipo no enciende')->first();
    DB::table('bajas_bien')->update(['ticket_id' => $ticket->id]);

    $baja = collect($this->actingAs($this->tecnico, 'sanctum')
        ->getJson(URL_ACTIVIDADES_SOPORTE . '?desde=2026-12-01&hasta=2026-12-31')->assertOk()->json('datos.actividades'))
        ->firstWhere('tipo', 'baja');

    expect($baja['descripcion'])->toBe("Propuso la baja por Obsolescencia (del ticket {$ticket->codigo_ticket})");
});

test('el mantenimiento que dejó un ticket no sale dos veces: lo lleva el ticket (2026-12-14)', function () {
    $ticket = fn (User $quien, string $folio, string $asunto) => DB::table('tickets')->insertGetId([
        'codigo_ticket' => $folio, 'solicitante_id' => $this->solicitante->id, 'tipo_ticket' => 'atencion',
        'asunto' => $asunto, 'descripcion' => 'No enciende.', 'estado' => 'cerrado', 'bien_informatico_id' => $this->equipo,
        'tecnico_id' => $quien->id, 'resuelto_por' => $quien->id, 'resuelto_en' => '2026-12-03 10:15:00', 'solucion' => 'Se cambió la fuente.',
        'created_at' => '2026-12-03 09:00:00', 'updated_at' => '2026-12-03 10:15:00',
    ]);
    $propio = $ticket($this->tecnico, 'TIC-2026-00950', 'El equipo no enciende');
    // Lo cerró otro: ese ticket no está en su informe, así que el mantenimiento sí.
    $ajeno = $ticket($this->otroTecnico, 'TIC-2026-00951', 'Lo resolvió otro técnico');
    $mantenimiento = fn (?int $ticketId, string $tipo, string $descripcion, ?string $anulado = null) => [
        'bien_informatico_id' => $this->equipo, 'ticket_id' => $ticketId, 'tipo_mantenimiento' => $tipo, 'descripcion' => $descripcion,
        'fecha_mantenimiento' => '2026-12-03', 'tecnico_id' => $this->tecnico->id, 'anulado_en' => $anulado,
    ];
    DB::table('mantenimientos_bien')->insert([
        $mantenimiento($propio, 'correctivo', 'Del ticket'),
        // Reabierto y vuelto a resolver: dos mantenimientos, uno anulado.
        $mantenimiento($propio, 'preventivo', 'Del ticket, la segunda vez'),
        $mantenimiento($propio, 'repotenciacion', 'Anulado', '2026-12-04 08:00:00'),
        $mantenimiento($ajeno, 'correctivo', 'Del ticket de otro'),
        $mantenimiento(null, 'preventivo', 'Suelto'),
    ]);

    $datos = $this->actingAs($this->tecnico, 'sanctum')
        ->getJson(URL_ACTIVIDADES_SOPORTE . '?desde=2026-12-01&hasta=2026-12-31')->assertOk()->json('datos');
    $filas = collect($datos['actividades']);

    expect($datos['resumen']['ticket'])->toBe(1)
        ->and($datos['resumen']['mantenimiento'])->toBe(2)
        ->and($filas->where('tipo', 'mantenimiento')->pluck('descripcion')->all())
        ->toEqualCanonicalizing(['Correctivo: Del ticket de otro', 'Preventivo: Suelto'])
        ->and($filas->firstWhere('tipo', 'ticket')['detalle'])
        ->toContain('Equipo 904001 · Mantenimiento correctivo y preventivo · Solución: Se cambió la fuente.');
});

test('los indicadores de calidad son de los tickets que resolvió en el rango', function () {
    // Jueves y viernes, dentro de la jornada de 08:00 a 17:00.
    $ticket = fn (string $creado, string $resuelto, string $vence, int $reabierto) => DB::table('tickets')->insertGetId([
        'codigo_ticket' => 'TIC-2026-' . random_int(10000, 99999), 'solicitante_id' => $this->solicitante->id, 'tipo_ticket' => 'atencion',
        'asunto' => 'Prueba', 'descripcion' => 'Prueba.', 'estado' => 'cerrado', 'tecnico_id' => $this->tecnico->id,
        'resuelto_por' => $this->tecnico->id, 'resuelto_en' => $resuelto, 'fecha_vencimiento_sla' => $vence,
        'reabierto_veces' => $reabierto, 'created_at' => $creado, 'updated_at' => $resuelto,
    ]);
    $enPlazo = $ticket('2026-12-03 08:00:00', '2026-12-03 10:00:00', '2026-12-03 12:00:00', 0);
    $ticket('2026-12-04 08:00:00', '2026-12-04 12:00:00', '2026-12-04 10:00:00', 1);
    DB::table('encuestas_satisfaccion')->insert(['ticket_id' => $enPlazo, 'calificacion' => 4, 'created_at' => '2026-12-05 09:00:00']);
    // Resuelto por otro: no cuenta.
    ticketResueltoPor($this->otroTecnico, '2026-12-03 11:00:00', 'De otro técnico');

    $this->actingAs($this->tecnico, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . '?desde=2026-12-01&hasta=2026-12-31')
        ->assertOk()
        ->assertJsonPath('datos.indicadores', [
            'resueltos' => 2, 'cumplimiento_sla' => 50, 'horas_resolucion' => 3, 'satisfaccion' => 4, 'encuestas' => 1, 'reabiertos' => 1,
        ]);

    // Sin tickets resueltos: los indicadores vacíos y el PDF lo dice en una línea.
    $this->actingAs($this->tecnico, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . '?desde=2026-11-01&hasta=2026-11-30')
        ->assertOk()->assertJsonPath('datos.indicadores.resueltos', 0)->assertJsonPath('datos.indicadores.cumplimiento_sla', null);
    $this->actingAs($this->tecnico, 'sanctum')->get(URL_ACTIVIDADES_SOPORTE . '?desde=2026-11-01&hasta=2026-11-30&formato=pdf')->assertOk();
});

test('cada técnico ve solo lo suyo; el jefe y el coordinador eligen a cualquiera', function () {
    trabajoDeDiciembre();
    $rango = '?desde=2026-12-01&hasta=2026-12-31&tecnico_id=';

    $this->actingAs($this->otroTecnico, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . $rango . $this->tecnico->id)->assertForbidden();
    $this->actingAs($this->otroTecnico, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . '/tecnicos')->assertForbidden();
    // El suyo, aunque lo pida por id.
    $this->actingAs($this->otroTecnico, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . $rango . $this->otroTecnico->id)
        ->assertOk()->assertJsonPath('datos.resumen.ticket', 1);

    foreach ([$this->jefe, $this->coordinador] as $quien) {
        $this->actingAs($quien, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . $rango . $this->tecnico->id)
            ->assertOk()->assertJsonPath('datos.tecnico.id', $this->tecnico->id)->assertJsonPath('datos.resumen.mantenimiento', 1);
    }
    $lista = collect($this->actingAs($this->jefe, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . '/tecnicos')->assertOk()->json('datos'))->pluck('id');
    expect($lista)->toContain($this->tecnico->id)->toContain($this->otroTecnico->id);

    // Sin ningún permiso de soporte, ni las propias.
    $servidor = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $servidor->assignRole('servidor');
    $this->actingAs($servidor, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . '?desde=2026-12-01&hasta=2026-12-31')->assertForbidden();
});

test('se descarga en Excel y en PDF firmado; el PDF pide la cuenta vinculada a un servidor', function () {
    trabajoDeDiciembre();
    $rango = URL_ACTIVIDADES_SOPORTE . '?desde=2026-12-01&hasta=2026-12-31';

    $excel = $this->actingAs($this->tecnico, 'sanctum')->get("{$rango}&formato=excel")->assertOk();
    expect($excel->headers->get('content-disposition'))->toContain('.xlsx');
    // La referencia es un código: va como texto, o Excel se come los ceros de
    // adelante. Las cantidades del resumen siguen siendo números.
    $libro = PhpOffice\PhpSpreadsheet\IOFactory::load($excel->getFile()->getPathname());
    $detalle = $libro->getSheetByName('Detalle');
    expect($detalle->getCell('B3')->getValue())->toBe('Mantenimiento')
        ->and($detalle->getCell('C3')->getValue())->toBe('904001')
        ->and($detalle->getCell('C3')->getDataType())->toBe(PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING)
        ->and($libro->getSheetByName('Resumen')->getCell('B2')->getDataType())->toBe(PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);

    $pdf = $this->actingAs($this->tecnico, 'sanctum')->get("{$rango}&formato=pdf")->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and(substr($pdf->getContent(), 0, 4))->toBe('%PDF');

    // El otro técnico no tiene servidor: su informe firmado no tendría nombre ni cargo.
    $this->actingAs($this->otroTecnico, 'sanctum')->getJson("{$rango}&formato=pdf")->assertStatus(422);
    $this->actingAs($this->otroTecnico, 'sanctum')->get("{$rango}&formato=excel")->assertOk();
});

test('el encabezado del PDF: PARA, DE y ASUNTO; la fecha bajo el título y el período solo en el texto', function () {
    // Pedido de TIC del 2026-12-12. Se guardan los datos con que se dibujó y
    // se vuelve a armar el HTML, que dompdf no deja leer en el PDF.
    trabajoDeDiciembre();
    $datos = null;
    View::composer('pdf.tic.actividades-soporte', function ($vista) use (&$datos) {
        $datos = $vista->getData();
    });

    $this->actingAs($this->tecnico, 'sanctum')->get(URL_ACTIVIDADES_SOPORTE . '?desde=2026-12-01&hasta=2026-12-31&formato=pdf')->assertOk();
    $html = view('pdf.tic.actividades-soporte', $datos)->render();

    $para = strpos($html, '<td class="et">PARA</td>');
    $de = strpos($html, '<td class="et">DE</td>');
    $asunto = strpos($html, '<td class="et">ASUNTO</td>');
    expect($para)->toBeInt()
        ->and($de)->toBeGreaterThan($para)
        ->and($asunto)->toBeGreaterThan($de)
        ->and($html)->not->toContain('>PERÍODO<')
        ->and($html)->not->toContain('>FECHA<')
        ->and($html)->toMatch('#<div class="doc">INFORME DE ACTIVIDADES DE SOPORTE TÉCNICO</div>\s*<div class="fecha">ESMERALDAS, \d{2} DE \S+ DE \d{4}</div>#u')
        ->and(preg_replace('/\s+/', ' ', strip_tags($html)))->toContain('DEL 01 DE DICIEMBRE DE 2026 AL 31 DE DICIEMBRE DE 2026');
});

test('el rango va en orden y cubre hasta un año', function () {
    $this->actingAs($this->tecnico, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . '?desde=2026-12-31&hasta=2026-12-01')
        ->assertStatus(422)->assertJsonValidationErrors(['hasta'], 'errores');
    $this->actingAs($this->tecnico, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . '?desde=2025-01-01&hasta=2026-12-31')
        ->assertStatus(422)->assertJsonValidationErrors(['hasta'], 'errores');
    $this->actingAs($this->tecnico, 'sanctum')->getJson(URL_ACTIVIDADES_SOPORTE . '?desde=2026-12-01&hasta=2026-12-31')
        ->assertOk()->assertJsonPath('datos.actividades', []);
});

test('la migración da el permiso al jefe, a admin-ti y al coordinador, no al técnico, y se puede repetir', function () {
    $migracion = require database_path('migrations/2027_01_18_000000_permiso_de_actividades_de_soporte.php');
    foreach (['jefe-tic', 'admin-ti', 'coordinador-mesa-ayuda'] as $rol) {
        Role::findByName($rol, 'sanctum')->revokePermissionTo('ver-actividades-soporte-todos');
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $migracion->up();
    $migracion->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach (['jefe-tic', 'admin-ti', 'coordinador-mesa-ayuda'] as $rol) {
        expect(Role::findByName($rol, 'sanctum')->hasPermissionTo('ver-actividades-soporte-todos'))->toBeTrue("{$rol} debería tenerlo");
    }
    expect(Role::findByName('tecnico-dtic', 'sanctum')->hasPermissionTo('ver-actividades-soporte-todos'))->toBeFalse();
});
