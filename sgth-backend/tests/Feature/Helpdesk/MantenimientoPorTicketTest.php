<?php

use App\Enums\RegimenLaboral;
use App\Mail\Helpdesk\TicketAvisoMail;
use App\Models\Estructura\Cargo;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\AsignacionBien;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\User;
use App\Services\Helpdesk\TicketEstadoService;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
| Todo mantenimiento sale de un ticket (pedido de TIC del 2026-12-18;
| docs/diseno-mantenimientos-y-proveedor-tic.md, §3). El técnico no crea
| tickets: el coordinador o el Jefe de TIC registran el ticket con
| «Es un mantenimiento», a nombre del custodio del equipo, con el tipo
| previsto; al resolverlo queda el mantenimiento en la ficha. El equipo sin
| custodio lo pide el Jefe de TIC, y se cierra al resolverlo.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    Servidor::unguard();
    BienInformatico::unguard();
    $this->seed(RolPermisoSeeder::class);

    // El organigrama: la Unidad de TIC con su jefe titular.
    $raiz = UnidadAdministrativa::create(['codigo' => 'GADPE', 'nombre' => 'GADPE', 'nivel' => 1]);
    $tic = UnidadAdministrativa::create([
        'codigo' => 'GADPE-15', 'nombre' => 'Gestión de Tecnologías de la Información y Comunicación', 'nivel' => 2, 'unidad_padre_id' => $raiz->id,
    ]);
    $puesto = Puesto::create([
        'unidad_administrativa_id' => $tic->id, 'plazas' => 1, 'activo' => true, 'es_jefe' => true,
        'cargo_id' => Cargo::firstOrCreate(['nombre' => 'Director de TIC'])->id,
    ]);
    $servidor = fn (string $cedula, string $nombre, string $apellido) => Servidor::create([
        'cedula' => $cedula, 'nombre' => $nombre, 'apellido' => $apellido, 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $usuario = function (string $rol, ?Servidor $s = null) {
        $u = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $s?->id]);
        $u->assignRole($rol);

        return $u;
    };

    $this->servidorJefe = $servidor('0806612345', 'Mariana', 'Estupiñán');
    $this->contratoJefe = ContratoServidor::create([
        'servidor_id' => $this->servidorJefe->id, 'tipo_nombramiento' => 'nombramiento_permanente', 'unidad_administrativa_id' => $tic->id,
        'puesto_id' => $puesto->id, 'fecha_inicio' => '2023-05-15', 'estado' => 'vigente',
    ]);
    $this->jefe = $usuario('jefe-tic', $this->servidorJefe);
    $this->coordinador = $usuario('coordinador-mesa-ayuda', $servidor('0810101002', 'Karina', 'Quiñónez'));
    $this->tecnico = $usuario('tecnico-dtic', $servidor('0810101003', 'Jorge', 'Valencia'));
    $this->paola = $servidor('0810101001', 'Paola', 'Cortez');
    $this->usuarioPaola = $usuario('servidor', $this->paola);

    $tipo = TipoBien::create(['nombre' => 'Computador'])->id;
    $marca = Marca::create(['nombre' => 'DELL'])->id;
    $this->equipo = BienInformatico::create([
        'codigo_qr' => '1774-QR', 'codigo_institucional' => '001774', 'tipo_bien_id' => $tipo, 'marca_id' => $marca,
        'estado_operativo' => 'en_uso', 'condicion_fisica' => 'bueno',
    ]);
    AsignacionBien::create(['bien_informatico_id' => $this->equipo->id, 'servidor_id' => $this->paola->id, 'fecha_asignacion' => '2026-01-10', 'estado' => 'activa']);
    // En la bodega de TIC: sin custodio.
    $this->deBodega = BienInformatico::create([
        'codigo_qr' => '1775-QR', 'codigo_institucional' => '001775', 'tipo_bien_id' => $tipo, 'marca_id' => $marca,
        'estado_operativo' => 'disponible', 'condicion_fisica' => 'regular',
    ]);
    // No es de hardware: el mantenimiento queda igual, porque se pidió como tal.
    $this->red = CategoriaTicket::where('nombre', 'Red e internet')->sole();
});

function pedirMantenimientoComo(User $quien, array $datos = []): Illuminate\Testing\TestResponse
{
    return test()->actingAs($quien, 'sanctum')->postJson('/api/v1/helpdesk/tickets', [
        'servidor_id' => test()->paola->id, 'categoria_id' => test()->red->id,
        'asunto' => 'Repotenciación del computador', 'descripcion' => 'Cambio del disco a SSD y más memoria.',
        'bien_informatico_id' => test()->equipo->id, 'tipo_mantenimiento' => 'repotenciacion',
        ...$datos,
    ]);
}

function pasoDelMantenimiento(User $quien, int $id, string $paso, array $datos = []): Illuminate\Testing\TestResponse
{
    return test()->actingAs($quien, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$id}/{$paso}", $datos);
}

test('el coordinador pide una repotenciación a nombre del custodio, y al resolverla queda en la ficha', function () {
    $datos = pedirMantenimientoComo($this->coordinador, ['tecnico_id' => $this->tecnico->id])->assertCreated()->json('datos');

    expect($datos)->toMatchArray([
        'tipo_mantenimiento' => 'repotenciacion', 'tipo_mantenimiento_etiqueta' => 'Repotenciación',
        'cierra_al_resolver' => false, 'estado' => 'asignado', 'canal' => 'tic',
    ])->and($datos['solicitante']['id'])->toBe($this->paola->id)
        ->and(Ticket::findOrFail($datos['id'])->historial()->reorder('id')->value('detalle'))
        ->toBe('Registrado por TIC: mantenimiento Repotenciación del equipo.');

    // El técnico no elige el tipo: sale el previsto, aunque la categoría no sea de hardware.
    pasoDelMantenimiento($this->tecnico, $datos['id'], 'tomar')->assertOk();
    pasoDelMantenimiento($this->tecnico, $datos['id'], 'resolver', ['solucion' => 'Se cambió el disco por un SSD de 480 GB.'])
        ->assertOk()->assertJsonPath('datos.estado', 'resuelto');

    $mantenimiento = MantenimientoBien::sole();
    expect($mantenimiento->ticket_id)->toBe($datos['id'])
        ->and($mantenimiento->tipo_mantenimiento->value)->toBe('repotenciacion')
        ->and($mantenimiento->tecnico_id)->toBe($this->tecnico->id);
    // Espera a que la custodia confirme, como cualquier ticket.
    Mail::assertQueued(TicketAvisoMail::class, fn (TicketAvisoMail $m) => $m->aviso === 'resuelto');
});

test('al resolver, el técnico puede cambiar el tipo previsto', function () {
    $id = pedirMantenimientoComo($this->jefe, ['tipo_mantenimiento' => 'preventivo', 'tecnico_id' => $this->tecnico->id])
        ->assertCreated()->json('datos.id');
    pasoDelMantenimiento($this->tecnico, $id, 'tomar')->assertOk();
    pasoDelMantenimiento($this->tecnico, $id, 'resolver', ['solucion' => 'La fuente estaba quemada: se reemplazó.', 'tipo_mantenimiento' => 'correctivo'])
        ->assertOk();

    expect(MantenimientoBien::sole()->tipo_mantenimiento->value)->toBe('correctivo');
});

test('el mantenimiento lo pide el custodio del equipo, con el equipo y que no esté de baja', function () {
    pedirMantenimientoComo($this->coordinador, ['servidor_id' => $this->coordinador->servidor_id])->assertUnprocessable()
        ->assertJsonValidationErrors(['servidor_id' => 'El mantenimiento lo pide el custodio del equipo, Paola Cortez.'], 'errores');
    pedirMantenimientoComo($this->coordinador, ['bien_informatico_id' => null])->assertUnprocessable()
        ->assertJsonValidationErrors(['bien_informatico_id' => 'Elija el equipo del mantenimiento.'], 'errores');
    pedirMantenimientoComo($this->coordinador, ['tipo_mantenimiento' => 'limpieza'])->assertUnprocessable()
        ->assertJsonValidationErrors(['tipo_mantenimiento'], 'errores');

    $this->equipo->update(['estado_operativo' => 'dado_de_baja']);
    pedirMantenimientoComo($this->coordinador)->assertUnprocessable()
        ->assertJsonValidationErrors(['bien_informatico_id' => 'El equipo está dado de baja: ya no se le piden mantenimientos.'], 'errores');

    expect(Ticket::count())->toBe(0);
});

test('el equipo sin custodio lo pide el Jefe de TIC, y se cierra al resolverlo', function () {
    $sinCustodio = ['bien_informatico_id' => $this->deBodega->id, 'tipo_mantenimiento' => 'preventivo'];
    pedirMantenimientoComo($this->coordinador, $sinCustodio)->assertUnprocessable()
        ->assertJsonValidationErrors(['servidor_id' => 'El equipo no tiene custodio: el mantenimiento lo pide el Jefe de TIC, Mariana Estupiñán.'], 'errores');

    $datos = pedirMantenimientoComo($this->coordinador, [...$sinCustodio, 'servidor_id' => $this->servidorJefe->id, 'tecnico_id' => $this->tecnico->id])
        ->assertCreated()->assertJsonPath('datos.cierra_al_resolver', true)->json('datos');
    pasoDelMantenimiento($this->tecnico, $datos['id'], 'tomar')->assertOk();
    Mail::fake();
    pasoDelMantenimiento($this->tecnico, $datos['id'], 'resolver', ['solucion' => 'Limpieza interna y cambio de pasta térmica.'])
        ->assertOk()->assertJsonPath('datos.estado', 'cerrado');

    $ticket = Ticket::findOrFail($datos['id']);
    expect($ticket->fecha_cierre)->not->toBeNull()
        ->and($ticket->historial()->reorder('id', 'desc')->value('detalle'))->toBe(TicketEstadoService::CIERRE_SIN_CUSTODIO)
        ->and(MantenimientoBien::sole()->tipo_mantenimiento->value)->toBe('preventivo');
    // Nadie tiene que confirmarlo: al jefe no le llega «resuelto».
    Mail::assertNotQueued(TicketAvisoMail::class, fn (TicketAvisoMail $m) => $m->aviso === 'resuelto');

    // Sin jefe en la estructura orgánica no hay a nombre de quién pedirlo.
    $this->contratoJefe->delete();
    pedirMantenimientoComo($this->coordinador, [...$sinCustodio, 'servidor_id' => $this->servidorJefe->id])->assertUnprocessable()
        ->assertJsonPath('mensaje', fn (string $m) => str_starts_with($m, 'El equipo no tiene custodio y la Unidad de TIC no tiene jefe'));
});

test('el técnico no pide mantenimientos y el Portal no los manda', function () {
    pedirMantenimientoComo($this->tecnico)->assertForbidden();

    // Desde el Portal el tipo no se toma en cuenta: es un ticket como cualquiera.
    $propio = $this->actingAs($this->usuarioPaola, 'sanctum')->postJson('/api/v1/helpdesk/tickets', [
        'categoria_id' => $this->red->id, 'asunto' => 'Mi computador está lento', 'descripcion' => 'Tarda mucho en abrir los programas.',
        'bien_informatico_id' => $this->equipo->id, 'tipo_mantenimiento' => 'repotenciacion',
    ])->assertCreated()->json('datos');
    expect($propio['tipo_mantenimiento'])->toBeNull()->and($propio['cierra_al_resolver'])->toBeFalse();
});

test('la base rechaza un tipo de mantenimiento que no existe', function () {
    $id = pedirMantenimientoComo($this->coordinador)->assertCreated()->json('datos.id');

    expect(fn () => DB::table('tickets')->where('id', $id)->update(['tipo_mantenimiento' => 'limpieza']))
        ->toThrow(QueryException::class);
});
