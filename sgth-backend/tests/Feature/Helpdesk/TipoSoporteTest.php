<?php

use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/*
| El tipo de soporte (2026-12-19; docs/diseno-mantenimientos-y-proveedor-tic.md,
| §3A). Quien llama no sabe qué tiene el equipo: lo dice el técnico al
| resolver. Es obligatorio y no tiene valor por defecto. Los de mantenimiento
| dejan el mantenimiento en la ficha y piden el equipo, en cualquier categoría
| salvo la de consumibles. La categoría sugiere uno, sin marcarlo.
|
| El ticket ya no trae «Es un mantenimiento» (D14), e Incidente y Solicitud se
| quitaron (D13): los tickets de atención son `atencion`.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    Servidor::unguard();
    BienInformatico::unguard();
    $this->seed(RolPermisoSeeder::class);

    $usuario = function (string $rol, ?Servidor $s = null) {
        $u = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $s?->id]);
        $u->assignRole($rol);

        return $u;
    };
    $this->paola = Servidor::create([
        'cedula' => '0810101001', 'nombre' => 'Paola', 'apellido' => 'Cortez', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $this->coordinador = $usuario('coordinador-mesa-ayuda');
    $this->jefe = $usuario('jefe-tic');
    $this->tecnico = $usuario('tecnico-dtic');

    $this->equipo = BienInformatico::create([
        'codigo_qr' => '1774-QR', 'codigo_institucional' => '001774',
        'tipo_bien_id' => TipoBien::create(['nombre' => 'Computador'])->id, 'marca_id' => Marca::create(['nombre' => 'DELL'])->id,
        'estado_operativo' => 'en_uso', 'condicion_fisica' => 'bueno',
    ]);
    $this->categoria = fn (string $nombre) => CategoriaTicket::where('nombre', $nombre)->sole();
});

/** Un ticket que el coordinador registra a nombre de Paola, ya tomado por el técnico. */
function ticketParaElSoporte(string $categoria, ?int $equipoId = null): int
{
    $id = test()->actingAs(test()->coordinador, 'sanctum')->postJson('/api/v1/helpdesk/tickets', [
        'servidor_id' => test()->paola->id, 'categoria_id' => (test()->categoria)($categoria)->id,
        'asunto' => 'La impresora no funciona', 'descripcion' => 'Llamó para decir que no imprime nada.',
        'bien_informatico_id' => $equipoId, 'tecnico_id' => test()->tecnico->id,
    ])->assertCreated()->json('datos.id');
    test()->actingAs(test()->tecnico, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$id}/tomar")->assertOk();

    return $id;
}

function resolverConSoporte(int $id, array $datos): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->tecnico, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$id}/resolver", [
        'solucion' => 'Se revisó y quedó funcionando.', ...$datos,
    ]);
}

test('el tipo de soporte es obligatorio al resolver, sin valor por defecto', function () {
    $id = ticketParaElSoporte('Red e internet');
    expect($this->actingAs($this->tecnico, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$id}")->json('datos.tipo_soporte'))->toBeNull();

    resolverConSoporte($id, [])->assertUnprocessable()
        ->assertJsonValidationErrors(['tipo_soporte' => 'Elija el tipo de soporte que dio.'], 'errores');
    resolverConSoporte($id, ['tipo_soporte' => 'limpieza'])->assertUnprocessable()->assertJsonValidationErrors(['tipo_soporte'], 'errores');

    resolverConSoporte($id, ['tipo_soporte' => 'soporte_software'])->assertOk()
        ->assertJsonPath('datos.tipo_soporte', 'soporte_software')
        ->assertJsonPath('datos.tipo_soporte_etiqueta', 'Soporte de software');
});

test('el mouse mal conectado es soporte de hardware: no deja mantenimiento aunque el ticket tenga equipo', function () {
    $id = ticketParaElSoporte('Hardware', $this->equipo->id);

    resolverConSoporte($id, ['tipo_soporte' => 'soporte_hardware', 'solucion' => 'Se reconectó el mouse.'])->assertOk();

    expect(MantenimientoBien::count())->toBe(0)
        ->and(Ticket::findOrFail($id)->tipo_soporte->value)->toBe('soporte_hardware');
});

test('un mantenimiento pide el equipo en cualquier categoría y lo deja en su ficha con el mismo tipo', function () {
    // La llamada se registró como «Red e internet», pero era el equipo.
    $id = ticketParaElSoporte('Red e internet');

    resolverConSoporte($id, ['tipo_soporte' => 'correctivo'])->assertUnprocessable()
        ->assertJsonValidationErrors(['bien_informatico_id' => 'Indique el equipo del inventario que se atendió: el mantenimiento queda en su ficha.'], 'errores');
    // Ni con «no es del inventario»: el mantenimiento queda en una ficha.
    resolverConSoporte($id, ['tipo_soporte' => 'correctivo', 'motivo_sin_equipo' => 'Laptop personal del servidor'])->assertUnprocessable()
        ->assertJsonValidationErrors(['bien_informatico_id'], 'errores');

    resolverConSoporte($id, ['tipo_soporte' => 'correctivo', 'bien_informatico_id' => $this->equipo->id, 'estado_equipo' => 'disponible'])->assertOk();

    $mantenimiento = MantenimientoBien::sole();
    expect($mantenimiento->tipo_mantenimiento->value)->toBe('correctivo')
        ->and($mantenimiento->ticket_id)->toBe($id)
        ->and($mantenimiento->bien_informatico_id)->toBe($this->equipo->id)
        ->and(Ticket::findOrFail($id)->bien_informatico_id)->toBe($this->equipo->id)
        ->and($this->equipo->fresh()->estado_operativo->value)->toBe('disponible');

    foreach (['preventivo', 'repotenciacion'] as $tipo) {
        resolverConSoporte(ticketParaElSoporte('Hardware', $this->equipo->id), ['tipo_soporte' => $tipo])->assertOk();
    }
    expect(MantenimientoBien::orderBy('id')->pluck('tipo_mantenimiento')->map->value->all())->toBe(['correctivo', 'preventivo', 'repotenciacion']);
});

test('un pedido de consumibles no deja mantenimiento, y la entrega de consumibles es solo suya', function () {
    $consumibles = ticketParaElSoporte('Consumibles', $this->equipo->id);
    resolverConSoporte($consumibles, ['tipo_soporte' => 'correctivo'])->assertUnprocessable()
        ->assertJsonValidationErrors(['tipo_soporte' => 'Un pedido de consumibles no deja mantenimiento: elija otro tipo de soporte.'], 'errores');
    // TIC lo entregó de lo que guarda, sin pasar por Bodega.
    resolverConSoporte($consumibles, ['tipo_soporte' => 'entrega_consumibles'])->assertOk()->assertJsonPath('datos.tipo_soporte', 'entrega_consumibles');

    resolverConSoporte(ticketParaElSoporte('Hardware'), ['tipo_soporte' => 'entrega_consumibles'])->assertUnprocessable()
        ->assertJsonValidationErrors(['tipo_soporte' => 'La entrega de consumibles es solo para los pedidos de consumibles.'], 'errores');

    expect(MantenimientoBien::count())->toBe(0);
});

test('cada categoría sugiere un tipo, que el ticket trae sin marcarlo, y se cambia en Configuración', function () {
    expect(CategoriaTicket::orderBy('nombre')->pluck('tipo_soporte_sugerido', 'nombre')->map(fn ($t) => $t?->value)->all())->toBe([
        'Accesos y contraseñas'    => 'soporte_usuarios',
        'Consumibles'              => null,
        'Correo institucional'     => 'soporte_usuarios',
        'Hardware'                 => 'soporte_hardware',
        'Impresoras'               => 'soporte_hardware',
        'Red e internet'           => null,
        'Sistemas institucionales' => 'soporte_usuarios',
        'Software'                 => 'soporte_software',
    ]);

    $id = ticketParaElSoporte('Impresoras');
    $ticket = $this->actingAs($this->tecnico, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$id}")->assertOk()->json('datos');
    expect($ticket['categoria']['tipo_soporte_sugerido'])->toBe('soporte_hardware')->and($ticket['tipo_soporte'])->toBeNull();

    $red = ($this->categoria)('Red e internet');
    $this->actingAs($this->jefe, 'sanctum')->putJson("/api/v1/helpdesk/categorias/{$red->id}", ['tipo_soporte_sugerido' => 'soporte_hardware'])->assertOk();
    expect($red->fresh()->tipo_soporte_sugerido->value)->toBe('soporte_hardware');
    $this->putJson("/api/v1/helpdesk/categorias/{$red->id}", ['tipo_soporte_sugerido' => 'entrega_consumibles'])->assertUnprocessable()
        ->assertJsonValidationErrors(['tipo_soporte_sugerido'], 'errores');
    $this->putJson("/api/v1/helpdesk/categorias/{$red->id}", ['tipo_soporte_sugerido' => null])->assertOk();
    expect($red->fresh()->tipo_soporte_sugerido)->toBeNull()
        ->and(collect($this->getJson('/api/v1/helpdesk/categorias')->assertOk()->json('datos'))->firstWhere('nombre', 'Hardware')['tipo_soporte_sugerido'])
        ->toBe('soporte_hardware');
});

test('la actividad relevante ya realizada lleva su tipo de soporte; uno de mantenimiento, con su equipo', function () {
    $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(10, 0));
    $jefatura = \App\Models\Estructura\UnidadAdministrativa::create(['codigo' => 'GADPE-15', 'nombre' => 'Gestión de TIC', 'nivel' => 2]);
    $puesto = \App\Models\Estructura\Puesto::create([
        'unidad_administrativa_id' => $jefatura->id, 'plazas' => 1, 'activo' => true, 'es_jefe' => true,
        'cargo_id' => \App\Models\Estructura\Cargo::firstOrCreate(['nombre' => 'Director de TIC'])->id,
    ]);
    $mariana = Servidor::create([
        'cedula' => '0806612345', 'nombre' => 'Mariana', 'apellido' => 'Estupiñán',
        'unidad_administrativa_id' => $jefatura->id, 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    \App\Models\Expediente\ContratoServidor::create([
        'servidor_id' => $mariana->id, 'tipo_nombramiento' => 'nombramiento_permanente', 'unidad_administrativa_id' => $jefatura->id,
        'puesto_id' => $puesto->id, 'fecha_inicio' => '2023-05-15', 'estado' => 'vigente',
    ]);
    $hoy = now()->toDateString();
    $actividad = [
        'asunto' => 'Cambiar el disco del servidor de archivos', 'descripcion' => 'El jefe pidió pasar el servidor de archivos a SSD.',
        'pedido_en' => $hoy, 'realizada' => true, 'realizada_en' => $hoy, 'solucion' => 'Se cambió el disco por un SSD de 1 TB.',
    ];
    $registrar = fn (array $datos) => $this->actingAs($this->tecnico, 'sanctum')->postJson('/api/v1/helpdesk/tickets/actividades-relevantes', $datos);

    $registrar($actividad)->assertUnprocessable()->assertJsonValidationErrors(['tipo_soporte'], 'errores');
    $registrar([...$actividad, 'tipo_soporte' => 'repotenciacion'])->assertUnprocessable()
        ->assertJsonValidationErrors(['bien_informatico_id' => 'Indique el equipo: un mantenimiento queda en su ficha.'], 'errores');

    $datos = $registrar([...$actividad, 'tipo_soporte' => 'repotenciacion', 'bien_informatico_id' => $this->equipo->id])
        ->assertCreated()->assertJsonPath('datos.estado', 'cerrado')->assertJsonPath('datos.tipo_soporte', 'repotenciacion')->json('datos');
    $mantenimiento = MantenimientoBien::sole();
    expect($mantenimiento->ticket_id)->toBe($datos['id'])
        ->and($mantenimiento->tipo_mantenimiento->value)->toBe('repotenciacion')
        ->and($mantenimiento->fecha_mantenimiento->toDateString())->toBe($hoy);
});

test('el ticket ya no trae «Es un mantenimiento» ni Incidente o Solicitud', function () {
    $id = $this->actingAs($this->coordinador, 'sanctum')->postJson('/api/v1/helpdesk/tickets', [
        'servidor_id' => $this->paola->id, 'categoria_id' => ($this->categoria)('Hardware')->id,
        'asunto' => 'Repotenciación del computador', 'descripcion' => 'Cambio del disco a SSD.',
        'bien_informatico_id' => $this->equipo->id, 'tipo_mantenimiento' => 'repotenciacion', 'tipo_ticket' => 'solicitud',
    ])->assertCreated()->assertJsonMissingPath('datos.tipo_mantenimiento')->json('datos.id');

    expect(Ticket::findOrFail($id)->tipo_ticket)->toBe(Ticket::ATENCION)
        ->and(Schema::hasColumns('tickets', ['tipo_mantenimiento']))->toBeFalse()
        ->and(Schema::hasColumns('tickets', ['cierra_al_resolver']))->toBeFalse()
        ->and(fn () => DB::table('tickets')->where('id', $id)->update(['tipo_ticket' => 'incidente']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('tickets')->where('id', $id)->update(['tipo_soporte' => 'limpieza']))->toThrow(QueryException::class);
});

test('el reporte de tickets los cuenta por tipo de soporte, y el informe de actividades lo dice en cada fila', function () {
    resolverConSoporte(ticketParaElSoporte('Hardware', $this->equipo->id), ['tipo_soporte' => 'correctivo'])->assertOk();
    resolverConSoporte(ticketParaElSoporte('Hardware'), ['tipo_soporte' => 'soporte_hardware', 'motivo_sin_equipo' => 'Mouse personal del servidor'])->assertOk();
    resolverConSoporte(ticketParaElSoporte('Software'), ['tipo_soporte' => 'soporte_software'])->assertOk();

    $hoy = now()->toDateString();
    $reporte = $this->actingAs($this->jefe, 'sanctum')->getJson("/api/v1/tic/reportes/tickets?desde={$hoy}&hasta={$hoy}")->assertOk()->json('datos');
    $porTipo = collect($reporte['por_tipo_soporte'])->pluck('resueltos', 'tipo_soporte')->all();
    expect($porTipo)->toBe([
        'Soporte a usuarios' => 0, 'Soporte de software' => 1, 'Soporte de hardware' => 1, 'Mantenimiento correctivo' => 1,
        'Mantenimiento preventivo' => 0, 'Repotenciación' => 0, 'Entrega de consumibles' => 0,
    ]);

    $informe = $this->actingAs($this->tecnico, 'sanctum')->getJson("/api/v1/tic/actividades-soporte?desde={$hoy}&hasta={$hoy}")->assertOk()->json('datos');
    $detalles = collect($informe['actividades'])->where('tipo', 'ticket')->pluck('detalle');
    expect($detalles->filter(fn (string $d) => str_contains($d, 'Mantenimiento correctivo'))->count())->toBe(1)
        ->and($detalles->filter(fn (string $d) => str_contains($d, 'Soporte de hardware'))->count())->toBe(1)
        ->and($detalles->filter(fn (string $d) => str_contains($d, 'Soporte de software'))->count())->toBe(1);
});
