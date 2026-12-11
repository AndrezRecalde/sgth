<?php

use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\Ticket;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

/*
| La constancia de atención técnica de un ticket (2026-12-11): un PDF para
| imprimir y firmar, respaldo físico interno de TIC. Se imprime desde que el
| ticket está resuelto, solo TIC, y no cambia el ticket.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    Servidor::unguard();
    $this->seed(RolPermisoSeeder::class);

    $this->paola = Servidor::create(['cedula' => '0813131301', 'nombre' => 'Paola', 'apellido' => 'Mina', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);
    $this->usuarioPaola = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $this->paola->id]);
    $this->usuarioPaola->assignRole('servidor');
    $this->tecnico = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->tecnico->assignRole('tecnico-dtic');
    $this->otroTecnico = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->otroTecnico->assignRole('tecnico-dtic');
    $this->jefe = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->jefe->assignRole('jefe-tic');

    $this->ticketId = $this->actingAs($this->usuarioPaola, 'sanctum')->postJson('/api/v1/helpdesk/tickets', [
        'categoria_id' => CategoriaTicket::where('nombre', 'Red e internet')->value('id'),
        'asunto' => 'No tengo internet', 'descripcion' => 'Desde la mañana la computadora no navega.',
    ])->assertCreated()->json('datos.id');
    $this->actingAs($this->jefe, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$this->ticketId}/asignar", ['tecnico_id' => $this->tecnico->id])->assertOk();
});

function constanciaDe(User $quien, int $id): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($quien, 'sanctum')->get("/api/v1/helpdesk/tickets/{$id}/constancia");
}

function resolverParaConstancia(): void
{
    $t = test();
    $t->actingAs($t->tecnico, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$t->ticketId}/tomar")->assertOk();
    $t->actingAs($t->tecnico, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$t->ticketId}/resolver", [
        'solucion' => 'Se reemplazó el patch cord dañado del punto de red.',
    ])->assertOk();
}

test('se imprime desde que el ticket está resuelto, en PDF', function () {
    constanciaDe($this->tecnico, $this->ticketId)->assertStatus(422);

    resolverParaConstancia();

    $pdf = constanciaDe($this->tecnico, $this->ticketId)->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and(substr($pdf->getContent(), 0, 4))->toBe('%PDF')
        ->and($pdf->headers->get('content-disposition'))->toContain('constancia-' . Ticket::find($this->ticketId)->codigo_ticket . '.pdf');
});

test('la imprime el técnico del ticket o quien ve toda la mesa; no el solicitante ni otro técnico', function () {
    resolverParaConstancia();

    constanciaDe($this->jefe, $this->ticketId)->assertOk();
    constanciaDe($this->otroTecnico, $this->ticketId)->assertForbidden();
    // Ve su ticket en el Portal, pero la constancia es de TIC.
    constanciaDe($this->usuarioPaola, $this->ticketId)->assertForbidden();
});

test('imprimirla no cambia el ticket: sigue esperando la confirmación del servidor', function () {
    resolverParaConstancia();
    $antes = Ticket::findOrFail($this->ticketId)->only(['estado', 'resuelto_en', 'fecha_cierre', 'updated_at']);

    constanciaDe($this->tecnico, $this->ticketId)->assertOk();

    expect(Ticket::findOrFail($this->ticketId)->only(['estado', 'resuelto_en', 'fecha_cierre', 'updated_at']))->toEqual($antes);
});

test('un ticket anulado no tiene constancia', function () {
    $this->actingAs($this->jefe, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$this->ticketId}/anular", ['motivo' => 'Duplicado.'])->assertOk();

    constanciaDe($this->jefe, $this->ticketId)->assertStatus(422);
});
