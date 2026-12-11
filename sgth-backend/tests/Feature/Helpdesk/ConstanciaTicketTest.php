<?php

use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\Ticket;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/*
| La constancia de atención técnica de un ticket (2026-12-11): un PDF para
| imprimir y firmar, respaldo físico interno de TIC. Se imprime desde que el
| ticket está resuelto, solo TIC, y no cambia el ticket. Lleva dos ejemplares
| en una hoja; si el texto no cabe, se achica la letra o va uno por hoja.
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

function resolverParaConstancia(string $solucion = 'Se reemplazó el patch cord dañado del punto de red.'): void
{
    $t = test();
    $t->actingAs($t->tecnico, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$t->ticketId}/tomar")->assertOk();
    $t->actingAs($t->tecnico, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$t->ticketId}/resolver", [
        'solucion' => $solucion,
    ])->assertOk();
}

function paginasDeLaConstancia(\Illuminate\Testing\TestResponse $respuesta): int
{
    return preg_match_all('#/Type\s*/Page\b#', $respuesta->assertOk()->getContent());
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

test('los dos ejemplares van en una hoja; si el texto es largo se achica la letra y, si ni así cabe, va uno por hoja', function () {
    $frase = 'Se cambió el cable de red del punto y se configuró de nuevo la tarjeta de red del equipo. ';
    $largo = fn (int $n) => mb_substr(str_repeat($frase, 60), 0, $n);

    resolverParaConstancia();
    expect(paginasDeLaConstancia(constanciaDe($this->tecnico, $this->ticketId)))->toBe(1);

    // Con estos datos, la letra normal deja de alcanzar entre 1.300 y 1.430
    // caracteres (con logo o sin él) y la mínima alcanza hasta 1.800 o 2.100:
    // 1.600 caben en la hoja compartida solo porque se achica la letra.
    Ticket::whereKey($this->ticketId)->update(['solucion' => $largo(1600)]);
    expect(paginasDeLaConstancia(constanciaDe($this->tecnico, $this->ticketId)))->toBe(1);

    // Ni con la letra mínima: un ejemplar por hoja, completo, sin recortar nada.
    Ticket::whereKey($this->ticketId)->update(['solucion' => $largo(4000)]);
    expect(paginasDeLaConstancia(constanciaDe($this->tecnico, $this->ticketId)))->toBe(2);
});

test('el texto largo va renglón por renglón, para pasar de hoja sin recortarse, y el último va con las firmas', function () {
    // Una lista de 110 pasos (unos 4.800 caracteres) ocupa más de una hoja por
    // ejemplar. En una sola celda, dompdf la recortaba al pie de la hoja.
    resolverParaConstancia(collect(range(1, 110))->map(fn (int $i) => "{$i}. Se revisó el paso número {$i} del equipo.")->implode("\n"));
    $datos = null;
    View::composer('pdf.helpdesk.constancia-atencion', function ($vista) use (&$datos) {
        $datos = $vista->getData();
    });

    constanciaDe($this->tecnico, $this->ticketId)->assertOk();
    $html = view('pdf.helpdesk.constancia-atencion', $datos)->render();

    // Cada paso empieza su propia celda, en los dos ejemplares.
    expect(preg_match_all('#">\d+\. Se revisó el paso#', $html))->toBe(220);
    // El último pasa de hoja junto con las firmas; el anterior no hace falta.
    collect(explode('class="cierre"', $html))->skip(1)->each(fn (string $cierre) => expect(Str::before($cierre, 'class="firmas"'))
        ->toContain('110. Se revisó')->not->toContain('109. Se revisó'));
});

test('un ticket anulado no tiene constancia', function () {
    $this->actingAs($this->jefe, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$this->ticketId}/anular", ['motivo' => 'Duplicado.'])->assertOk();

    constanciaDe($this->jefe, $this->ticketId)->assertStatus(422);
});
