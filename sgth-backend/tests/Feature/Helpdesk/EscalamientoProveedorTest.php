<?php

use App\Enums\RegimenLaboral;
use App\Mail\Helpdesk\TicketAvisoMail;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\EscalamientoProveedor;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\AsignacionBien;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
| Escalar un ticket al proveedor de un contrato (2026-12-18, pedido de TIC;
| docs/diseno-mantenimientos-y-proveedor-tic.md, §4): el técnico lo escala con
| el contrato y su diagnóstico; el administrador del contrato lo recibe, o lo
| devuelve, y lo cierra con el veredicto del proveedor. El jefe de TIC lo
| suple. Mientras está con el proveedor, el plazo de TIC no corre y nadie se
| salta al administrador.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    Servidor::unguard();
    BienInformatico::unguard();
    $this->seed(RolPermisoSeeder::class);
    // Un miércoles, en horario hábil.
    $this->travelTo(Carbon::parse('2026-10-14 09:00'));

    $servidor = fn (string $cedula, string $apellido, string $nombre = 'Ana') => Servidor::create([
        'cedula' => $cedula, 'nombre' => $nombre, 'apellido' => $apellido, 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $usuario = function (?Servidor $s, string $rol, ?string $correo) {
        $u = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $s?->id, 'email' => $correo]);
        $u->assignRole($rol);

        return $u;
    };

    $this->paola = $servidor('0807070801', 'Benavides', 'Paola');
    $this->usuarioPaola = $usuario($this->paola, 'servidor', 'paola@gadpe.gob.ec');
    $this->tecnico = $usuario($servidor('0807070802', 'Mina', 'Luis'), 'tecnico-dtic', 'tecnico@gadpe.gob.ec');
    $this->jefe = $usuario($servidor('0807070803', 'Cortez', 'Rosa'), 'jefe-tic', 'jefe@gadpe.gob.ec');
    $this->coordinador = $usuario($servidor('0807070804', 'Ortiz', 'Iván'), 'coordinador-mesa-ayuda', 'coordinador@gadpe.gob.ec');
    // El administrador del contrato es personal de TIC (D2): atiende tickets.
    $this->carlos = $servidor('0807070805', 'Quiñónez', 'Carlos');
    $this->administrador = $usuario($this->carlos, 'tecnico-dtic', 'carlos@gadpe.gob.ec');

    $this->contrato = ContratoVigencia::create([
        'proceso' => 'SIE-GADPE-018-2021', 'tipo_contrato' => 'subasta_inversa_electronica', 'proveedor' => 'Compusur S.A.',
        'objeto' => 'Vigencia tecnológica de computadores', 'administrador_id' => $this->carlos->id,
        'fecha_inicio' => '2021-06-01', 'fecha_fin' => '2027-06-01',
    ]);
    $this->equipo = BienInformatico::create([
        'codigo_qr' => '1774-QR', 'codigo_institucional' => '001774',
        'tipo_bien_id' => TipoBien::create(['nombre' => 'Computador'])->id, 'marca_id' => Marca::create(['nombre' => 'DELL'])->id,
        'modelo' => 'OPTIPLEX 7480', 'estado_operativo' => 'en_uso', 'condicion_fisica' => 'bueno',
        'contrato_vigencia_id' => $this->contrato->id,
    ]);
    AsignacionBien::create(['bien_informatico_id' => $this->equipo->id, 'servidor_id' => $this->paola->id, 'fecha_asignacion' => '2026-01-10', 'estado' => 'activa']);
    $this->hardware = CategoriaTicket::where('nombre', 'Hardware')->sole();
});

function pasoDelProveedor(User $quien, int $id, string $paso, array $datos = []): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($quien, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$id}/{$paso}", $datos);
}

/** Abierto por Paola desde el Portal con su equipo, asignado y tomado por el técnico. */
function ticketParaElProveedor(): int
{
    $id = test()->actingAs(test()->usuarioPaola, 'sanctum')->postJson('/api/v1/helpdesk/tickets', [
        'categoria_id' => test()->hardware->id, 'asunto' => 'La computadora no enciende',
        'descripcion' => 'Desde ayer no prende, ni la luz del botón.', 'bien_informatico_id' => test()->equipo->id,
    ])->assertCreated()->json('datos.id');
    pasoDelProveedor(test()->jefe, $id, 'asignar', ['tecnico_id' => test()->tecnico->id])->assertOk();
    pasoDelProveedor(test()->tecnico, $id, 'tomar')->assertOk();

    return $id;
}

function escalarAlProveedorDeContrato(User $quien, int $id, array $datos = []): \Illuminate\Testing\TestResponse
{
    return pasoDelProveedor($quien, $id, 'proveedor/escalar', array_merge([
        'contrato_vigencia_id' => test()->contrato->id,
        'diagnostico'          => 'La fuente de poder no enciende; el equipo está cubierto por la vigencia tecnológica.',
    ], $datos));
}

function veredictoDelProveedor(User $quien, int $id, array $datos = []): \Illuminate\Testing\TestResponse
{
    return pasoDelProveedor($quien, $id, 'proveedor/veredicto', array_merge([
        'veredicto' => 'atendido', 'resolucion_proveedor' => 'Se cambió la fuente de poder y se probó el equipo.',
        'atendido_en' => now()->toDateString(), 'tecnico_proveedor' => 'Jorge Preciado',
    ], $datos));
}

test('el técnico lo escala con el contrato: queda por recibir, en nivel 3, a su nombre y con el aviso al administrador', function () {
    $id = ticketParaElProveedor();

    $datos = escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk()->json('datos');

    expect($datos['estado'])->toBe('por_proveedor')
        ->and($datos['estado_etiqueta'])->toBe('Por recibir del administrador')
        ->and($datos['nivel'])->toBe(3)
        ->and($datos['tecnico_id'])->toBe($this->tecnico->id)
        ->and($datos['sla']['estado'])->toBe('pausado')
        ->and($datos['contrato_proveedor'])->toBe(['proceso' => 'SIE-GADPE-018-2021', 'tipo_contrato_etiqueta' => 'Subasta Inversa Electrónica'])
        ->and($datos['proveedor']['puede_gestionar'])->toBeFalse()
        ->and($datos['proveedor']['escalamientos'][0])->toMatchArray([
            'numero' => 'RP-2026-0001', 'abierto' => true, 'escalado_por' => $this->tecnico->nombre_completo,
            'diagnostico' => 'La fuente de poder no enciende; el equipo está cubierto por la vigencia tecnológica.',
        ])
        ->and($datos['proveedor']['escalamientos'][0]['contrato']['administrador'])->toBe('Quiñónez Carlos')
        ->and(end($datos['historial'])['detalle'])->toBe('Escalado al proveedor (RP-2026-0001): contrato SIE-GADPE-018-2021 (Compusur S.A.).');

    Mail::assertQueued(TicketAvisoMail::class, fn (TicketAvisoMail $m) => $m->hasTo('carlos@gadpe.gob.ec') && $m->aviso === 'proveedor');
    $correo = new TicketAvisoMail(Ticket::find($id), 'proveedor');
    $correo->assertSeeInHtml('RP-2026-0001')->assertSeeInHtml('SIE-GADPE-018-2021')->assertSeeInHtml('La fuente de poder no enciende')
        ->assertSeeInHtml('001774');
    expect($correo->envelope()->subject)->toContain('necesita atención del proveedor');
});

test('solo con un contrato vigente cuyo administrador recibe el aviso, y con el equipo', function () {
    $id = ticketParaElProveedor();

    $vencido = ContratoVigencia::create(['proceso' => 'SIE-2019', 'proveedor' => 'Otro', 'administrador_id' => $this->carlos->id, 'fecha_fin' => '2026-01-31']);
    escalarAlProveedorDeContrato($this->tecnico, $id, ['contrato_vigencia_id' => $vencido->id])->assertStatus(422)
        ->assertJsonPath('errores.contrato_vigencia_id.0', 'Elija uno de los contratos vigentes.');

    $sinCuenta = ContratoVigencia::create([
        'proceso' => 'IC-2026-004', 'proveedor' => 'Redes S.A.', 'fecha_fin' => '2027-01-31',
        'administrador_id' => Servidor::create(['cedula' => '0807070899', 'nombre' => 'Sin', 'apellido' => 'Cuenta', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true])->id,
    ]);
    escalarAlProveedorDeContrato($this->tecnico, $id, ['contrato_vigencia_id' => $sinCuenta->id])->assertStatus(422)
        ->assertJsonPath('errores.contrato_vigencia_id.0', 'El administrador del contrato no tiene cuenta en el SGTH: no recibiría el aviso.');

    // Con cuenta, pero sin la bandeja de TIC: no vería el ticket.
    $otro = Servidor::create(['cedula' => '0807070898', 'nombre' => 'Solo', 'apellido' => 'Portal', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);
    User::factory()->create(['activo' => true, 'servidor_id' => $otro->id, 'email' => 'portal@gadpe.gob.ec'])->assignRole('servidor');
    $sinBandeja = ContratoVigencia::create(['proceso' => 'RE-2026-001', 'proveedor' => 'X', 'administrador_id' => $otro->id]);
    escalarAlProveedorDeContrato($this->tecnico, $id, ['contrato_vigencia_id' => $sinBandeja->id])->assertStatus(422)
        ->assertJsonPath('errores.contrato_vigencia_id.0', 'El administrador del contrato no tiene acceso a la mesa de ayuda de TIC: no vería el ticket.');

    Ticket::whereKey($id)->update(['bien_informatico_id' => null]);
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertStatus(422)->assertJsonStructure(['errores' => ['bien_informatico_id']]);

    expect(EscalamientoProveedor::count())->toBe(0)
        ->and(Ticket::find($id)->estado->value)->toBe('en_proceso');
    Mail::assertNotQueued(TicketAvisoMail::class, fn (TicketAvisoMail $m) => $m->aviso === 'proveedor');
});

test('un equipo de otro contrato se escala con el aviso en la línea de tiempo', function () {
    $id = ticketParaElProveedor();
    $servicio = ContratoVigencia::create(['proceso' => 'RE-GADPE-2026-07', 'tipo_contrato' => 'regimen_especial', 'proveedor' => 'Servicios TI', 'administrador_id' => $this->carlos->id]);

    $datos = escalarAlProveedorDeContrato($this->tecnico, $id, ['contrato_vigencia_id' => $servicio->id])->assertOk()->json('datos');

    expect(end($datos['historial'])['detalle'])->toContain('El equipo no figura en ese contrato.');
});

test('los contratos para escalar: los vigentes, primero el del equipo, con el aviso del administrador', function () {
    $id = ticketParaElProveedor();
    ContratoVigencia::create(['proceso' => 'AAA-2026', 'proveedor' => 'Primero', 'fecha_fin' => '2027-01-01']);
    ContratoVigencia::create(['proceso' => 'SIE-2019', 'proveedor' => 'Vencido', 'fecha_fin' => '2026-01-31']);

    $lista = $this->actingAs($this->tecnico, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$id}/proveedor/contratos")->assertOk()->json('datos');

    expect(array_column($lista, 'proceso'))->toBe(['SIE-GADPE-018-2021', 'AAA-2026'])
        ->and($lista[0])->toMatchArray(['cubre_el_equipo' => true, 'aviso_administrador' => null, 'administrador' => 'Quiñónez Carlos', 'tipo_contrato_etiqueta' => 'Subasta Inversa Electrónica'])
        ->and($lista[1]['aviso_administrador'])->toBe('El contrato no tiene administrador: regístrelo en Configuración → Contratos.');

    $this->actingAs($this->usuarioPaola, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$id}/proveedor/contratos")->assertForbidden();
});

test('el contrato del equipo sale aunque haya vencido, con sus fechas; y el del equipo que se elige al escalar', function () {
    $id = ticketParaElProveedor();
    $this->contrato->update(['fecha_fin' => '2026-09-30']);
    $otro = ContratoVigencia::create(['proceso' => 'RE-GADPE-2026-07', 'proveedor' => 'Servicios TI', 'administrador_id' => $this->carlos->id, 'fecha_fin' => '2027-12-31']);
    $url = "/api/v1/helpdesk/tickets/{$id}/proveedor/contratos";

    $lista = $this->actingAs($this->tecnico, 'sanctum')->getJson($url)->assertOk()->json('datos');
    expect($lista[0])->toMatchArray([
        'proceso' => 'SIE-GADPE-018-2021', 'cubre_el_equipo' => true, 'vigente' => false,
        'fecha_inicio' => '2021-06-01', 'fecha_fin' => '2026-09-30',
    ])
        ->and($lista[1])->toMatchArray(['proceso' => 'RE-GADPE-2026-07', 'vigente' => true, 'cubre_el_equipo' => false]);
    // Con él no se escala: sigue siendo solo para los vigentes.
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertStatus(422)
        ->assertJsonPath('errores.contrato_vigencia_id.0', 'Elija uno de los contratos vigentes.');

    // Un equipo elegido al escalar, de otro contrato: ese es el del equipo.
    $deServicio = BienInformatico::create([
        'codigo_qr' => '2201-QR', 'codigo_institucional' => '002201', 'tipo_bien_id' => $this->equipo->tipo_bien_id,
        'marca_id' => $this->equipo->marca_id, 'estado_operativo' => 'en_uso', 'condicion_fisica' => 'bueno', 'contrato_vigencia_id' => $otro->id,
    ]);
    $conElegido = $this->getJson("{$url}?bien_informatico_id={$deServicio->id}")->assertOk()->json('datos');
    expect(array_column($conElegido, 'proceso'))->toBe(['RE-GADPE-2026-07'])
        ->and($conElegido[0]['cubre_el_equipo'])->toBeTrue();
});

test('el nivel 3 ya no se escala sin contrato, ni una actividad relevante o un pedido de consumibles', function () {
    $id = ticketParaElProveedor();
    pasoDelProveedor($this->tecnico, $id, 'escalar', ['nivel' => 3, 'motivo' => 'Es del proveedor.'])->assertStatus(422)
        ->assertJsonPath('errores.nivel.0', 'El nivel 3 es el proveedor: escale el ticket al proveedor, con uno de los contratos vigentes y el diagnóstico de TIC.');

    Ticket::whereKey($id)->update(['categoria_id' => CategoriaTicket::where('es_consumibles', true)->value('id')]);
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertStatus(422)
        ->assertJsonPath('mensaje', 'Un pedido de consumibles no se escala al proveedor: lo entrega Bodega o TIC.');
});

test('con el proveedor nadie se salta al administrador: ni reasignar, ni escalar, ni resolver, ni cambiar el equipo', function () {
    $id = ticketParaElProveedor();
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk();
    $esperado = 'El ticket ' . Ticket::find($id)->codigo_ticket . ' está con el proveedor: lo recibe, lo devuelve o lo cierra el administrador del contrato.';

    pasoDelProveedor($this->jefe, $id, 'asignar', ['tecnico_id' => $this->administrador->id])->assertStatus(422)->assertJsonPath('mensaje', $esperado);
    pasoDelProveedor($this->tecnico, $id, 'escalar', ['nivel' => 2, 'motivo' => 'Mejor un especialista.'])->assertStatus(422)->assertJsonPath('mensaje', $esperado);
    pasoDelProveedor($this->tecnico, $id, 'tomar')->assertStatus(422);
    pasoDelProveedor($this->tecnico, $id, 'resolver', ['solucion' => 'Lo arreglé yo mismo.', 'tipo_soporte' => 'soporte_hardware'])->assertStatus(422);
    pasoDelProveedor($this->tecnico, $id, 'vincular-bien', ['bien_informatico_id' => null])->assertStatus(422);
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertStatus(422);

    expect(Ticket::find($id)->estado->value)->toBe('por_proveedor');

    // Anularlo sí: es de quien reparte, en cualquier estado sin resolver.
    pasoDelProveedor($this->jefe, $id, 'anular', ['motivo' => 'Se registró dos veces.'])->assertOk()->assertJsonPath('datos.estado', 'anulado');
});

test('lo recibe el administrador o el jefe como suplente; el técnico y el coordinador no', function () {
    $id = ticketParaElProveedor();
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk();

    pasoDelProveedor($this->tecnico, $id, 'proveedor/recibir')->assertForbidden();
    pasoDelProveedor($this->coordinador, $id, 'proveedor/recibir')->assertForbidden();

    $datos = pasoDelProveedor($this->administrador, $id, 'proveedor/recibir')->assertOk()->json('datos');
    expect($datos['estado'])->toBe('con_proveedor')
        ->and($datos['estado_etiqueta'])->toBe('Con el proveedor')
        ->and($datos['sla']['estado'])->toBe('pausado')
        ->and($datos['proveedor']['puede_gestionar'])->toBeTrue()
        ->and($datos['proveedor']['escalamientos'][0]['recibido_por'])->toBe($this->administrador->nombre_completo);

    // El jefe, como suplente, registra el veredicto.
    veredictoDelProveedor($this->jefe, $id)->assertOk()->assertJsonPath('datos.estado', 'resuelto');
});

test('el administrador ve los tickets de su contrato en la pestaña Proveedor, primero los que no ha recibido', function () {
    $recibido = ticketParaElProveedor();
    escalarAlProveedorDeContrato($this->tecnico, $recibido)->assertOk();
    pasoDelProveedor($this->administrador, $recibido, 'proveedor/recibir')->assertOk();
    $porRecibir = ticketParaElProveedor();
    escalarAlProveedorDeContrato($this->tecnico, $porRecibir)->assertOk();
    $otro = ticketParaElProveedor();

    $lista = $this->actingAs($this->administrador, 'sanctum')->getJson('/api/v1/helpdesk/tickets?vista=proveedor')->assertOk()->json('datos');
    expect(array_column($lista, 'id'))->toBe([$porRecibir, $recibido])
        ->and($this->getJson('/api/v1/helpdesk/tickets/resumen')->json('datos.proveedor'))->toBe(2)
        ->and($this->getJson("/api/v1/helpdesk/tickets/{$recibido}")->assertOk()->json('datos.proveedor.puede_gestionar'))->toBeTrue();
    $this->getJson("/api/v1/helpdesk/tickets/{$otro}")->assertForbidden();

    // El técnico los ve porque siguen a su nombre; el coordinador, como todos.
    expect($this->actingAs($this->tecnico, 'sanctum')->getJson('/api/v1/helpdesk/tickets/resumen')->json('datos.proveedor'))->toBe(2)
        ->and($this->actingAs($this->coordinador, 'sanctum')->getJson('/api/v1/helpdesk/tickets?vista=proveedor')->json('datos'))->toHaveCount(2);
});

test('si el contrato cambia de administrador, el ticket pasa al nuevo', function () {
    $id = ticketParaElProveedor();
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk();

    $nueva = Servidor::create(['cedula' => '0807070806', 'nombre' => 'Diana', 'apellido' => 'Valencia', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);
    $nuevaAdmin = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $nueva->id, 'email' => 'diana@gadpe.gob.ec']);
    $nuevaAdmin->assignRole('tecnico-dtic');
    $this->contrato->update(['administrador_id' => $nueva->id]);

    pasoDelProveedor($this->administrador, $id, 'proveedor/recibir')->assertForbidden();
    $this->actingAs($this->administrador, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$id}")->assertForbidden();
    pasoDelProveedor($nuevaAdmin, $id, 'proveedor/recibir')->assertOk()
        ->assertJsonPath('datos.proveedor.escalamientos.0.contrato.administrador', 'Valencia Diana');
});

test('devuelto sin pasar al proveedor, vuelve al técnico con el motivo y el plazo corre otra vez', function () {
    $id = ticketParaElProveedor();
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk();
    $this->travel(2)->hours();

    pasoDelProveedor($this->administrador, $id, 'proveedor/devolver', ['motivo' => 'corto'])->assertStatus(422);
    $datos = pasoDelProveedor($this->administrador, $id, 'proveedor/devolver', ['motivo' => 'El equipo no es de este contrato: es de la compra de 2019.'])
        ->assertOk()->json('datos');

    $ticket = Ticket::find($id);
    expect($datos['estado'])->toBe('asignado')
        ->and($datos['tecnico_id'])->toBe($this->tecnico->id)
        ->and($datos['sla']['estado'])->not->toBe('pausado')
        ->and($ticket->pausado_desde)->toBeNull()
        ->and($ticket->minutos_pausados)->toBe(120)
        ->and($datos['proveedor']['escalamientos'][0])->toMatchArray(['abierto' => false, 'motivo_devolucion' => 'El equipo no es de este contrato: es de la compra de 2019.']);
    Mail::assertQueued(TicketAvisoMail::class, fn (TicketAvisoMail $m) => $m->hasTo('tecnico@gadpe.gob.ec') && $m->aviso === 'volvio_proveedor');
    (new TicketAvisoMail($ticket, 'volvio_proveedor'))->assertSeeInHtml('El equipo no es de este contrato');

    // Recibido, ya no se devuelve: lo cierra el veredicto. Y se puede volver a escalar, con otro número.
    pasoDelProveedor($this->tecnico, $id, 'tomar')->assertOk();
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk()->assertJsonPath('datos.proveedor.escalamientos.0.numero', 'RP-2026-0002');
    pasoDelProveedor($this->administrador, $id, 'proveedor/recibir')->assertOk();
    pasoDelProveedor($this->administrador, $id, 'proveedor/devolver', ['motivo' => 'Ya no corresponde al contrato.'])->assertStatus(422)
        ->assertJsonPath('mensaje', 'El ticket ' . Ticket::find($id)->codigo_ticket . ' ya se recibió: ahora se cierra con el veredicto del proveedor (no cubierto, si no corresponde al contrato).');
    expect(EscalamientoProveedor::where('ticket_id', $id)->abiertos()->sole()->numero)->toBe('RP-2026-0002');
});

test('atendido: resuelto con la referencia, el correctivo del proveedor en la ficha y el plazo de TIC sin el tiempo del proveedor', function () {
    $id = ticketParaElProveedor();
    $this->travel(1)->hours();
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk();
    pasoDelProveedor($this->administrador, $id, 'proveedor/recibir')->assertOk();
    // Una semana con el proveedor: sin la pausa, el plazo habría vencido.
    $this->travelTo(Carbon::parse('2026-10-21 10:00'));

    $datos = veredictoDelProveedor($this->administrador, $id, [
        'atendido_en' => '2026-10-20', 'estado_equipo' => 'en_uso',
        'informe' => UploadedFile::fake()->create('informe-compusur.pdf', 120, 'application/pdf'),
    ])->assertOk()->json('datos');

    expect($datos['estado'])->toBe('resuelto')
        ->and($datos['solucion'])->toBe('Atendido por el proveedor (RP-2026-0001).')
        ->and($datos['resuelto_por'])->toBe($this->administrador->nombre_completo)
        ->and($datos['tipo_soporte'])->toBe('correctivo')
        ->and($datos['sla']['estado'])->toBe('cumplido')
        ->and($datos['proveedor']['escalamientos'][0])->toMatchArray([
            'veredicto' => 'atendido', 'veredicto_etiqueta' => 'Atendido', 'atendido_en' => '2026-10-20',
            'tecnico_proveedor' => 'Jorge Preciado', 'informe' => ['nombre' => 'informe-compusur.pdf'], 'abierto' => false,
        ]);

    $mantenimiento = MantenimientoBien::where('ticket_id', $id)->sole();
    expect($mantenimiento->tipo_mantenimiento->value)->toBe('correctivo')
        ->and($mantenimiento->realizado_por)->toBe(MantenimientoBien::POR_PROVEEDOR)
        ->and($mantenimiento->contrato_vigencia_id)->toBe($this->contrato->id)
        ->and($mantenimiento->tecnico_id)->toBeNull()
        ->and($mantenimiento->fecha_mantenimiento->toDateString())->toBe('2026-10-20')
        ->and($mantenimiento->descripcion)->toStartWith(Ticket::find($id)->codigo_ticket . ' (RP-2026-0001): Se cambió la fuente')
        ->and(EscalamientoProveedor::sole()->mantenimiento_id)->toBe($mantenimiento->id);

    Mail::assertQueued(TicketAvisoMail::class, fn (TicketAvisoMail $m) => $m->hasTo('paola@gadpe.gob.ec') && $m->aviso === 'resuelto');

    // El informe lo abre quien atiende; el solicitante no.
    $escalamiento = EscalamientoProveedor::sole()->id;
    $this->actingAs($this->tecnico, 'sanctum')->get("/api/v1/helpdesk/tickets/{$id}/proveedor/{$escalamiento}/informe")->assertOk();
    $this->actingAs($this->usuarioPaola, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$id}/proveedor/{$escalamiento}/informe")->assertForbidden();

    // Y confirma la solución, como cualquier ticket resuelto (D3).
    pasoDelProveedor($this->usuarioPaola, $id, 'confirmar', ['calificacion' => 5])->assertOk()->assertJsonPath('datos.estado', 'cerrado');
});

test('sin arreglo: vuelve al técnico sin mantenimiento, y él lo resuelve como siempre', function () {
    $id = ticketParaElProveedor();
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk();
    pasoDelProveedor($this->administrador, $id, 'proveedor/recibir')->assertOk();

    // Sin técnico del proveedor: no lo exige un veredicto que no resuelve.
    $datos = veredictoDelProveedor($this->administrador, $id, [
        'veredicto' => 'sin_arreglo', 'resolucion_proveedor' => 'La placa madre está quemada y ya no se fabrica.', 'tecnico_proveedor' => null,
    ])->assertOk()->json('datos');

    expect($datos['estado'])->toBe('asignado')
        ->and($datos['tecnico_id'])->toBe($this->tecnico->id)
        ->and($datos['solucion'])->toBeNull()
        ->and(MantenimientoBien::count())->toBe(0);
    Mail::assertQueued(TicketAvisoMail::class, fn (TicketAvisoMail $m) => $m->hasTo('tecnico@gadpe.gob.ec') && $m->aviso === 'volvio_proveedor');
    (new TicketAvisoMail(Ticket::find($id), 'volvio_proveedor'))->assertSeeInHtml('Sin arreglo: La placa madre está quemada');

    pasoDelProveedor($this->tecnico, $id, 'tomar')->assertOk();
    pasoDelProveedor($this->tecnico, $id, 'resolver', ['solucion' => 'Se entregó un equipo de reemplazo de bodega.', 'tipo_soporte' => 'soporte_hardware'])
        ->assertOk()->assertJsonPath('datos.estado', 'resuelto');
});

test('el veredicto pide el técnico del proveedor si lo resolvió, y una fecha posible', function () {
    $id = ticketParaElProveedor();
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk();

    // Todavía sin recibir: no hay veredicto, tampoco uno que lo devuelva a TIC.
    $sinRecibir = 'El ticket ' . Ticket::find($id)->codigo_ticket . ' todavía no se recibe: el administrador del contrato lo recibe antes de registrar el veredicto.';
    veredictoDelProveedor($this->administrador, $id)->assertStatus(422);
    veredictoDelProveedor($this->administrador, $id, ['veredicto' => 'no_cubierto'])->assertStatus(422)->assertJsonPath('mensaje', $sinRecibir);
    pasoDelProveedor($this->administrador, $id, 'proveedor/recibir')->assertOk();

    veredictoDelProveedor($this->administrador, $id, ['tecnico_proveedor' => ''])->assertStatus(422)
        ->assertJsonPath('errores.tecnico_proveedor.0', 'Indique quién atendió por el proveedor: firma la constancia.');
    veredictoDelProveedor($this->administrador, $id, ['atendido_en' => '2026-10-13'])->assertStatus(422)
        ->assertJsonPath('errores.atendido_en.0', 'El proveedor no pudo atenderlo antes de que se escalara, el 14/10/2026.');
    veredictoDelProveedor($this->administrador, $id, ['atendido_en' => '2026-10-15'])->assertStatus(422)->assertJsonStructure(['errores' => ['atendido_en']]);
    veredictoDelProveedor($this->administrador, $id, ['informe' => UploadedFile::fake()->create('informe.docx', 10)])->assertStatus(422)
        ->assertJsonStructure(['errores' => ['informe']]);

    expect(Ticket::find($id)->estado->value)->toBe('con_proveedor')
        ->and(MantenimientoBien::count())->toBe(0);
});

test('el solicitante ve la etapa, sin el diagnóstico ni el administrador', function () {
    $id = ticketParaElProveedor();
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk();

    $datos = $this->actingAs($this->usuarioPaola, 'sanctum')->getJson("/api/v1/helpdesk/tickets/{$id}")->assertOk()->json('datos');

    expect($datos['estado'])->toBe('por_proveedor')
        ->and($datos)->not->toHaveKey('proveedor');
});

test('el contrato avisa si su administrador no recibiría el aviso', function () {
    $sinAdministrador = ContratoVigencia::create(['proceso' => 'IC-2026-009', 'proveedor' => 'Y']);

    $lista = collect($this->actingAs($this->jefe, 'sanctum')->getJson('/api/v1/inventario/contratos-vigencia')->assertOk()->json('datos'))->keyBy('id');

    expect($lista[$this->contrato->id]['aviso_administrador'])->toBeNull()
        ->and($lista[$sinAdministrador->id]['aviso_administrador'])->toBe('El contrato no tiene administrador: regístrelo en Configuración → Contratos.');
});

test('deshacer la migración devuelve al técnico los tickets que estaban con el proveedor', function () {
    $id = ticketParaElProveedor();
    escalarAlProveedorDeContrato($this->tecnico, $id)->assertOk();

    $migracion = require database_path('migrations/2027_02_02_000000_escalamientos_al_proveedor.php');
    $migracion->down();

    expect(Ticket::find($id)->estado->value)->toBe('asignado')
        ->and(DB::table('historial_estados_ticket')->whereIn('estado_nuevo', ['por_proveedor', 'con_proveedor'])->exists())->toBeFalse()
        ->and(Schema::hasTable('escalamientos_proveedor'))->toBeFalse();

    $migracion->up();
    expect(Schema::hasTable('escalamientos_proveedor'))->toBeTrue();
});
