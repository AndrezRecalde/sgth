<?php

use App\Enums\EstadoTicket;
use App\Enums\RegimenLaboral;
use App\Mail\Helpdesk\TicketAvisoMail;
use App\Mail\Helpdesk\TicketSlaMail;
use App\Mail\InventarioTi\PrestamoEquipoMail;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\PrestamoEquipo;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/*
| Los avisos de la mesa de ayuda y del préstamo van por la cola (plan de
| correcciones de Tecnologías, PR 1). Antes se mandaban en el momento: con el
| servidor de correo caído, asignar o resolver dejaba la pantalla cargando
| ~30 s aunque el paso ya estaba guardado.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    Servidor::unguard();
    $this->seed(RolPermisoSeeder::class);

    $this->paola = Servidor::create(['cedula' => '0812121201', 'nombre' => 'Paola', 'apellido' => 'Mina', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);
    $this->usuarioPaola = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $this->paola->id, 'email' => 'paola@gadpe.gob.ec']);
    $this->usuarioPaola->assignRole('servidor');
    $this->coordinador = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->coordinador->assignRole('coordinador-mesa-ayuda');
    $this->tecnico = User::factory()->create(['primer_login' => false, 'activo' => true, 'email' => 'tecnico@gadpe.gob.ec']);
    $this->tecnico->assignRole('tecnico-dtic');
});

function ticketDeAvisoEnCola(): Ticket
{
    $id = test()->actingAs(test()->usuarioPaola, 'sanctum')->postJson('/api/v1/helpdesk/tickets', [
        'categoria_id' => CategoriaTicket::where('nombre', 'Red e internet')->value('id'),
        'asunto' => 'No tengo internet', 'descripcion' => 'Desde la mañana la computadora no navega.',
    ])->assertCreated()->json('datos.id');

    return Ticket::findOrFail($id);
}

test('los tres avisos van por la cola, después del commit y con reintentos', function () {
    $ticket = ticketDeAvisoEnCola();
    $prestamo = new PrestamoEquipo(['folio' => 'PRE-2026-00001']);

    foreach ([new TicketAvisoMail($ticket, 'asignado'), new TicketSlaMail($ticket, 'por_vencer'), new PrestamoEquipoMail($prestamo, 'aprobado')] as $correo) {
        expect($correo)->toBeInstanceOf(ShouldQueue::class)
            ->and($correo->afterCommit)->toBeTrue()
            ->and($correo->tries)->toBe(3)
            ->and($correo->backoff)->toBe([60, 300]);
    }
});

test('asignar encola el aviso al técnico en vez de mandarlo en el momento', function () {
    $ticket = ticketDeAvisoEnCola();

    $this->actingAs($this->coordinador, 'sanctum')
        ->postJson("/api/v1/helpdesk/tickets/{$ticket->id}/asignar", ['tecnico_id' => $this->tecnico->id])
        ->assertOk();

    Mail::assertQueued(TicketAvisoMail::class, fn (TicketAvisoMail $m) => $m->hasTo('tecnico@gadpe.gob.ec') && $m->aviso === 'asignado');
    Mail::assertNotSent(TicketAvisoMail::class);
});

test('el aviso sobrevive al viaje por la cola con sus propiedades de solo lectura', function () {
    $ticket = ticketDeAvisoEnCola();
    Ticket::whereKey($ticket->id)->update(['estado' => EstadoTicket::RESUELTO->value, 'solucion' => 'Se reinició el router.']);

    $vuelta = unserialize(serialize(new TicketAvisoMail($ticket->fresh(), 'resuelto')));

    expect($vuelta->ticket->id)->toBe($ticket->id)
        ->and($vuelta->aviso)->toBe('resuelto')
        ->and($vuelta->afterCommit)->toBeTrue();
    $vuelta->assertSeeInHtml($ticket->codigo_ticket);
});

test('si se agotan los intentos, queda en el registro con el folio y el motivo', function () {
    $ticket = ticketDeAvisoEnCola();
    Log::spy();

    (new TicketAvisoMail($ticket, 'asignado'))->failed(new RuntimeException('Connection could not be established'));

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $mensaje, array $contexto) => $mensaje === 'No salió un aviso por correo'
        && $contexto['correo'] === 'TicketAvisoMail'
        && $contexto['ticket'] === $ticket->codigo_ticket
        && $contexto['aviso'] === 'asignado'
        && str_contains($contexto['motivo'], 'Connection could not be established'));
});

test('el servidor de correo tiene un tiempo límite por defecto', function () {
    expect(config('mail.mailers.smtp.timeout'))->toEqual(10);
});
