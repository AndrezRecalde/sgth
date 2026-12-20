<?php

use App\Enums\RegimenLaboral;
use App\Models\Estructura\Cargo;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\EscalamientoProveedor;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\AsignacionBien;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\InventarioTi\Ubicacion;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/*
| Los dos documentos del proveedor (2026-12-19; docs/diseno-mantenimientos-y-
| proveedor-tic.md, §4.7): el requerimiento de atención técnica, que el
| administrador del contrato imprime al recibir el ticket y envía al
| proveedor, y la constancia de atención con la parte del proveedor, que
| firman su técnico, el administrador y el custodio.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    Servidor::unguard();
    BienInformatico::unguard();
    $this->seed(RolPermisoSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-14 09:00'));

    $servidor = fn (string $cedula, string $apellido, string $nombre) => Servidor::create([
        'cedula' => $cedula, 'nombre' => $nombre, 'apellido' => $apellido, 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $usuario = function (?Servidor $s, string $rol) {
        $u = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $s?->id, 'email' => Str::random(8) . '@gadpe.gob.ec']);
        $u->assignRole($rol);

        return $u;
    };

    $this->paola = $servidor('0807070901', 'Benavides', 'Paola');
    $this->usuarioPaola = $usuario($this->paola, 'servidor');
    $this->tecnico = $usuario($servidor('0807070902', 'Mina', 'Luis'), 'tecnico-dtic');
    $this->jefe = $usuario($servidor('0807070903', 'Cortez', 'Rosa'), 'jefe-tic');
    $this->coordinador = $usuario($servidor('0807070904', 'Ortiz', 'Iván'), 'coordinador-mesa-ayuda');
    $this->carlos = $servidor('0807070905', 'Quiñónez', 'Carlos');
    $this->administrador = $usuario($this->carlos, 'tecnico-dtic');
    // El cargo del administrador va en el «DE» del requerimiento.
    $tic = UnidadAdministrativa::create(['codigo' => 'DOC-TIC', 'nombre' => 'Dirección de TIC', 'nivel' => 2]);
    $puesto = Puesto::create(['unidad_administrativa_id' => $tic->id, 'plazas' => 1, 'activo' => true, 'cargo_id' => Cargo::create(['nombre' => 'Analista de Infraestructura'])->id]);
    $this->carlos->forceFill(['puesto_id' => $puesto->id])->save();

    $this->contrato = ContratoVigencia::create([
        'proceso' => 'SIE-GADPE-018-2021', 'tipo_contrato' => 'subasta_inversa_electronica', 'proveedor' => 'Compusur S.A.',
        'objeto' => 'Vigencia tecnológica de computadores', 'administrador_id' => $this->carlos->id,
        'fecha_inicio' => '2021-06-01', 'fecha_fin' => '2027-06-01',
    ]);
    $this->equipo = BienInformatico::create([
        'codigo_qr' => '1774-QR', 'codigo_institucional' => '001774', 'numero_serie' => 'JH7KQ93',
        'tipo_bien_id' => TipoBien::create(['nombre' => 'Computador'])->id, 'marca_id' => Marca::create(['nombre' => 'DELL'])->id,
        'modelo' => 'OPTIPLEX 7480', 'estado_operativo' => 'en_uso', 'condicion_fisica' => 'bueno',
        'contrato_vigencia_id' => $this->contrato->id, 'ubicacion_id' => Ubicacion::create(['sede' => 'Edificio matriz', 'piso' => 'Piso 2'])->id,
    ]);
    $this->custodia = AsignacionBien::create(['bien_informatico_id' => $this->equipo->id, 'servidor_id' => $this->paola->id, 'fecha_asignacion' => '2026-01-10', 'estado' => 'activa']);

    $this->ticketId = $this->actingAs($this->usuarioPaola, 'sanctum')->postJson('/api/v1/helpdesk/tickets', [
        'categoria_id' => CategoriaTicket::where('nombre', 'Hardware')->value('id'), 'asunto' => 'La computadora no enciende',
        'descripcion' => 'Desde ayer no prende, ni la luz del botón.', 'bien_informatico_id' => $this->equipo->id,
    ])->assertCreated()->json('datos.id');
    pasoDeDocumentos($this->jefe, 'asignar', ['tecnico_id' => $this->tecnico->id])->assertOk();
    pasoDeDocumentos($this->tecnico, 'tomar')->assertOk();
    pasoDeDocumentos($this->tecnico, 'proveedor/escalar', [
        'contrato_vigencia_id' => $this->contrato->id,
        'diagnostico' => 'La fuente de poder no enciende; el equipo está cubierto por la vigencia tecnológica.',
    ])->assertOk();
    $this->escalamiento = EscalamientoProveedor::sole();
});

function pasoDeDocumentos(User $quien, string $paso, array $datos = []): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($quien, 'sanctum')->postJson('/api/v1/helpdesk/tickets/' . test()->ticketId . "/{$paso}", $datos);
}

function requerimientoDe(User $quien, ?int $escalamientoId = null): \Illuminate\Testing\TestResponse
{
    $e = $escalamientoId ?? test()->escalamiento->id;

    return test()->actingAs($quien, 'sanctum')->get('/api/v1/helpdesk/tickets/' . test()->ticketId . "/proveedor/{$e}/requerimiento");
}

function paginasDelDocumento(\Illuminate\Testing\TestResponse $respuesta): int
{
    return preg_match_all('#/Type\s*/Page\b#', $respuesta->assertOk()->getContent());
}

/** Lo que dibujó la vista al final, y su HTML. @return array<string, mixed> */
function loQueDibujo(string $vista, callable $pedir): array
{
    $datos = null;
    View::composer($vista, function ($v) use (&$datos) {
        $datos = $v->getData();
    });
    $respuesta = $pedir();
    expect(paginasDelDocumento($respuesta))->toBe(1);

    return [...$datos, 'html' => view($vista, $datos)->render()];
}

function veredictoDeDocumentos(User $quien, array $datos = []): \Illuminate\Testing\TestResponse
{
    return pasoDeDocumentos($quien, 'proveedor/veredicto', array_merge([
        'veredicto' => 'atendido', 'resolucion_proveedor' => 'Se cambió la fuente de poder y se probó el equipo.',
        'atendido_en' => now()->toDateString(), 'tecnico_proveedor' => 'Jorge Preciado',
    ], $datos));
}

test('el requerimiento: al recibirlo, en una hoja, con el contrato, el equipo, el problema y el diagnóstico', function () {
    requerimientoDe($this->administrador)->assertStatus(422)
        ->assertJsonPath('mensaje', 'El requerimiento se imprime cuando el administrador del contrato recibe el ticket.');
    pasoDeDocumentos($this->administrador, 'proveedor/recibir')->assertOk();
    $this->travelTo(Carbon::parse('2026-10-15 10:30'));

    $r = loQueDibujo('pdf.helpdesk.requerimiento-proveedor', fn () => requerimientoDe($this->administrador)
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="requerimiento-RP-2026-0001.pdf"'));

    expect($this->escalamiento->fresh()->documento_generado_en->toDateTimeString())->toBe('2026-10-15 10:30:00');
    foreach ([
        'REQUERIMIENTO N.º RP-2026-0001', 'Esmeraldas, 15 de octubre del 2026', 'Compusur S.A.', 'Carlos Quiñónez',
        'Analista de Infraestructura · Administrador del contrato', 'Requerimiento de atención técnica, contrato SIE-GADPE-018-2021',
        'Subasta Inversa Electrónica', 'Vigencia tecnológica de computadores', '01 de junio del 2021 al 01 de junio del 2027',
        '001774', 'JH7KQ93', 'DELL OPTIPLEX 7480', 'Edificio matriz · Piso 2', 'Paola Benavides',
        'La computadora no enciende', 'Desde ayer no prende', 'La fuente de poder no enciende', 'Luis Mina, 14 de octubre del 2026',
        Ticket::find($this->ticketId)->codigo_ticket,
    ] as $texto) {
        expect($r['html'])->toContain($texto);
    }

    // Reimpreso otro día, dice lo mismo: la fecha es la de la primera vez.
    $this->travelTo(Carbon::parse('2026-10-20 08:00'));
    $otra = loQueDibujo('pdf.helpdesk.requerimiento-proveedor', fn () => requerimientoDe($this->administrador));
    expect($otra['html'])->toContain('Esmeraldas, 15 de octubre del 2026')
        ->and($this->escalamiento->fresh()->documento_generado_en->toDateTimeString())->toBe('2026-10-15 10:30:00');
});

test('el requerimiento lo imprimen el administrador o el jefe; ni el técnico ni el coordinador, ni el de otro contrato', function () {
    pasoDeDocumentos($this->administrador, 'proveedor/recibir')->assertOk();

    requerimientoDe($this->tecnico)->assertForbidden();
    requerimientoDe($this->coordinador)->assertForbidden();
    requerimientoDe($this->usuarioPaola)->assertForbidden();
    requerimientoDe($this->jefe)->assertOk();

    expect(collect($this->actingAs($this->administrador, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$this->ticketId}")
        ->json('datos.proveedor.escalamientos'))->pluck('puede_imprimir_requerimiento')->all())->toBe([true])
        ->and($this->actingAs($this->tecnico, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$this->ticketId}")
            ->json('datos.proveedor.escalamientos.0.puede_imprimir_requerimiento'))->toBeFalse();

    // Con otro administrador en el contrato, el de antes ya no.
    $nueva = Servidor::create(['cedula' => '0807070906', 'nombre' => 'Diana', 'apellido' => 'Valencia', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);
    $this->contrato->update(['administrador_id' => $nueva->id]);
    requerimientoDe($this->administrador)->assertForbidden();
});

test('el requerimiento de otro ticket no se pide por este', function () {
    $otro = $this->actingAs($this->usuarioPaola, 'sanctum')->postJson('/api/v1/helpdesk/tickets', [
        'categoria_id' => CategoriaTicket::where('nombre', 'Hardware')->value('id'), 'asunto' => 'Otra vez no enciende',
        'descripcion' => 'Se apaga al rato de encenderla.', 'bien_informatico_id' => $this->equipo->id,
    ])->assertCreated()->json('datos.id');
    $this->actingAs($this->jefe, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$otro}/asignar", ['tecnico_id' => $this->tecnico->id])->assertOk();
    $this->actingAs($this->tecnico, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$otro}/proveedor/escalar", [
        'contrato_vigencia_id' => $this->contrato->id, 'diagnostico' => 'Se apaga por temperatura; lo cubre la vigencia tecnológica.',
    ])->assertOk();
    $ajeno = EscalamientoProveedor::where('ticket_id', $otro)->sole();

    requerimientoDe($this->jefe, $ajeno->id)->assertNotFound();
});

test('atendido: la constancia del proveedor, con el diagnóstico, su resolución y las firmas de los tres', function () {
    pasoDeDocumentos($this->administrador, 'proveedor/recibir')->assertOk();
    veredictoDeDocumentos($this->administrador, ['informe' => UploadedFile::fake()->create('informe.pdf', 50, 'application/pdf')])->assertOk();
    // El custodio de hoy firma el «Recibí conforme», aunque lo haya pedido otro.
    $diego = Servidor::create(['cedula' => '0807070907', 'nombre' => 'Diego', 'apellido' => 'Luzuriaga', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);
    $this->custodia->update(['servidor_id' => $diego->id]);

    $c = loQueDibujo('pdf.helpdesk.constancia-atencion', fn () => $this->actingAs($this->administrador, 'sanctum')->get("/api/v1/helpdesk/tickets/{$this->ticketId}/constancia"));

    expect($c['proveedor'])->toMatchArray(['resolvio' => true, 'numero' => 'RP-2026-0001', 'veredicto' => 'Atendido', 'empresa' => 'Compusur S.A.', 'tecnico' => 'Jorge Preciado'])
        ->and($c['medio']['texto'])->toBe('La fuente de poder no enciende; el equipo está cubierto por la vigencia tecnológica.')
        ->and($c['solucion']['texto'])->toBe('Se cambió la fuente de poder y se probó el equipo.')
        ->and($c['recibe']['nombre'])->toBe('Diego Luzuriaga');
    // El título y el requerimiento, en los dos ejemplares (el número también va junto al folio).
    expect(substr_count($c['html'], 'class="doc">Constancia de atención del proveedor'))->toBe(2)
        ->and(substr_count($c['html'], 'RP-2026-0001'))->toBe(4);
    foreach ([
        'Diagnóstico de TIC', '— Luis Mina', 'Resolución del proveedor',
        'Compusur S.A. · Subasta Inversa Electrónica · SIE-GADPE-018-2021', 'Atendido · con informe del proveedor',
        'Jorge Preciado · 14/10/2026', 'Mantenimiento correctivo', 'Atendió por el proveedor', 'Administrador del contrato', 'Carlos Quiñónez',
    ] as $texto) {
        expect(substr_count($c['html'], $texto))->toBe(2, $texto);
    }

    // La ficha se lo dice al administrador, que no es el técnico del ticket.
    expect($this->actingAs($this->administrador, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$this->ticketId}")
        ->json('datos.proveedor.puede_imprimir_constancia'))->toBeTrue()
        ->and($this->actingAs($this->coordinador, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$this->ticketId}")
            ->json('datos.proveedor.puede_imprimir_constancia'))->toBeTrue();

    // También la imprimen el técnico del ticket y el jefe; el solicitante no.
    $this->actingAs($this->tecnico, 'sanctum')->get("/api/v1/helpdesk/tickets/{$this->ticketId}/constancia")->assertOk();
    $this->actingAs($this->jefe, 'sanctum')->get("/api/v1/helpdesk/tickets/{$this->ticketId}/constancia")->assertOk();
    $this->actingAs($this->usuarioPaola, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$this->ticketId}/constancia")->assertForbidden();
});

test('con el diagnóstico y la resolución largos, cabe en una hoja: se recorta el diagnóstico antes que la resolución', function () {
    $frase = 'El equipo no enciende y la fuente de poder no entrega voltaje en ninguna de sus salidas. ';
    $largo = fn (int $n) => trim(mb_substr(str_repeat($frase, 80), 0, $n));
    pasoDeDocumentos($this->administrador, 'proveedor/recibir')->assertOk();
    veredictoDeDocumentos($this->administrador, ['resolucion_proveedor' => $largo(600)])->assertOk();
    $this->escalamiento->refresh()->update(['diagnostico' => $largo(3000)]);

    $c = loQueDibujo('pdf.helpdesk.constancia-atencion', fn () => $this->actingAs($this->tecnico, 'sanctum')->get("/api/v1/helpdesk/tickets/{$this->ticketId}/constancia"));

    expect($c['medio']['recortado'])->toBeTrue()
        ->and(mb_strlen($c['medio']['texto']))->toBeGreaterThan(201)
        ->and($c['solucion']['recortado'])->toBeFalse();
});

test('sin arreglo y resuelto por TIC: la constancia de siempre, con lo que dijo el proveedor', function () {
    pasoDeDocumentos($this->administrador, 'proveedor/recibir')->assertOk();
    veredictoDeDocumentos($this->administrador, [
        'veredicto' => 'sin_arreglo', 'resolucion_proveedor' => 'La placa madre está quemada y ya no se fabrica.', 'tecnico_proveedor' => null,
    ])->assertOk();
    pasoDeDocumentos($this->tecnico, 'tomar')->assertOk();
    pasoDeDocumentos($this->tecnico, 'resolver', ['solucion' => 'Se entregó un equipo de reemplazo de bodega.', 'tipo_soporte' => 'soporte_hardware'])->assertOk();

    $c = loQueDibujo('pdf.helpdesk.constancia-atencion', fn () => $this->actingAs($this->tecnico, 'sanctum')->get("/api/v1/helpdesk/tickets/{$this->ticketId}/constancia"));

    expect($c['proveedor']['resolvio'])->toBeFalse()
        ->and($c['medio']['texto'])->toBe('Sin arreglo: La placa madre está quemada y ya no se fabrica.')
        ->and($c['solucion']['texto'])->toBe('Se entregó un equipo de reemplazo de bodega.')
        ->and($c['html'])->toContain('Constancia de atención técnica')->toContain('Lo que dijo el proveedor')->toContain('Solución aplicada')
        ->not->toContain('Atendió por el proveedor');

    // El administrador también la imprime, aunque no lo resolvió él.
    $this->actingAs($this->administrador, 'sanctum')->get("/api/v1/helpdesk/tickets/{$this->ticketId}/constancia")->assertOk();
});

test('atendido, reabierto y resuelto por TIC: la solución es la de TIC, y el proveedor queda como antecedente', function () {
    pasoDeDocumentos($this->administrador, 'proveedor/recibir')->assertOk();
    veredictoDeDocumentos($this->administrador)->assertOk();
    $this->travel(1)->hours();
    pasoDeDocumentos($this->usuarioPaola, 'reabrir', ['motivo' => 'Volvió a apagarse sola.'])->assertOk();
    pasoDeDocumentos($this->tecnico, 'tomar')->assertOk();
    pasoDeDocumentos($this->tecnico, 'resolver', ['solucion' => 'Se ajustó el cable de poder que quedó flojo.', 'tipo_soporte' => 'soporte_hardware'])->assertOk();

    $c = loQueDibujo('pdf.helpdesk.constancia-atencion', fn () => $this->actingAs($this->tecnico, 'sanctum')->get("/api/v1/helpdesk/tickets/{$this->ticketId}/constancia"));

    expect($c['proveedor']['resolvio'])->toBeFalse()
        ->and($c['medio']['texto'])->toBe('Atendido: Se cambió la fuente de poder y se probó el equipo.')
        ->and($c['solucion']['texto'])->toBe('Se ajustó el cable de poder que quedó flojo.');
});

/** El informe de actividades de soporte de quien lo pide, en octubre. @return array<string, mixed> */
function informeDeOctubre(User $quien): array
{
    return test()->actingAs($quien, 'sanctum')
        ->getJson('/api/v1/tic/actividades-soporte?desde=2026-10-01&hasta=2026-10-31')->assertOk()->json('datos');
}

test('el informe de actividades: el técnico escaló, el administrador gestionó; el ticket del proveedor no es de nadie de TIC', function () {
    pasoDeDocumentos($this->administrador, 'proveedor/recibir')->assertOk();
    $this->travel(2)->hours();
    veredictoDeDocumentos($this->administrador)->assertOk();
    $folio = Ticket::find($this->ticketId)->codigo_ticket;

    $tecnico = informeDeOctubre($this->tecnico);
    expect($tecnico['resumen'])->toMatchArray(['ticket' => 0, 'escalamiento' => 1, 'gestion_proveedor' => 0])
        ->and($tecnico['actividades'])->toHaveCount(1)
        ->and($tecnico['actividades'][0])->toMatchArray([
            'tipo' => 'escalamiento', 'tipo_etiqueta' => 'Escalado al proveedor', 'referencia' => $folio, 'id' => $this->ticketId,
            'descripcion' => "Escaló {$folio} al proveedor (contrato SIE-GADPE-018-2021)",
            'detalle' => 'RP-2026-0001 · Compusur S.A. · Equipo 001774 · La computadora no enciende',
        ]);

    // El administrador resolvió el ticket con el veredicto, pero la solución es
    // del proveedor: no es un ticket resuelto suyo, ni entra en sus indicadores.
    $admin = informeDeOctubre($this->administrador);
    expect($admin['resumen'])->toMatchArray(['ticket' => 0, 'escalamiento' => 0, 'gestion_proveedor' => 1])
        ->and($admin['indicadores']['resueltos'])->toBe(0)
        ->and($admin['actividades'][0])->toMatchArray([
            'tipo' => 'gestion_proveedor', 'tipo_etiqueta' => 'Gestionado con el proveedor', 'referencia' => $folio,
            'descripcion' => "Gestionó con el proveedor {$folio}",
            'detalle' => 'RP-2026-0001 · Compusur S.A. · Veredicto: Atendido · Se cambió la fuente de poder y se probó el equipo.',
        ]);
});

test('el informe: la devolución también es una gestión, y el ticket que TIC resolvió después vuelve a ser del técnico', function () {
    pasoDeDocumentos($this->administrador, 'proveedor/devolver', ['motivo' => 'El equipo no es de este contrato.'])->assertOk();
    pasoDeDocumentos($this->tecnico, 'tomar')->assertOk();
    pasoDeDocumentos($this->tecnico, 'resolver', ['solucion' => 'Se cambió la fuente con un repuesto de bodega.', 'tipo_soporte' => 'correctivo'])->assertOk();
    $folio = Ticket::find($this->ticketId)->codigo_ticket;

    $admin = informeDeOctubre($this->administrador);
    expect($admin['resumen']['gestion_proveedor'])->toBe(1)
        ->and($admin['actividades'][0])->toMatchArray([
            'descripcion' => "Devolvió {$folio} a TIC sin pasarlo al proveedor", 'detalle' => 'RP-2026-0001 · Motivo: El equipo no es de este contrato.',
        ]);

    $tecnico = informeDeOctubre($this->tecnico);
    expect($tecnico['resumen'])->toMatchArray(['ticket' => 1, 'escalamiento' => 1])
        ->and($tecnico['indicadores']['resueltos'])->toBe(1);
});
