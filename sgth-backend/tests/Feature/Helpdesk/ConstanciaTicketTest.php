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
| ticket está resuelto, solo TIC, y no cambia el ticket. Siempre una hoja con
| dos ejemplares: si el texto no cabe, se achica la letra y, si ni así, se
| recorta con la referencia al ticket.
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
        'solucion' => $solucion, 'tipo_soporte' => 'soporte_hardware',
    ])->assertOk();
}

function paginasDeLaConstancia(\Illuminate\Testing\TestResponse $respuesta): int
{
    return preg_match_all('#/Type\s*/Page\b#', $respuesta->assertOk()->getContent());
}

/**
 * Pide la constancia, comprueba que salió en una hoja y devuelve lo que se
 * dibujó al final: la letra, los dos textos (recortados o no) y el HTML.
 *
 * @return array{letra: string, reporte: array{texto: string, recortado: bool}, solucion: array{texto: string, recortado: bool}, html: string}
 */
function loQueDibujoLaConstancia(): array
{
    $t = test();
    $datos = null;
    // El último dibujo es el que se entrega; los anteriores son las pruebas de si cabe.
    View::composer('pdf.helpdesk.constancia-atencion', function ($vista) use (&$datos) {
        $datos = $vista->getData();
    });
    expect(paginasDeLaConstancia(constanciaDe($t->tecnico, $t->ticketId)))->toBe(1);

    return [
        'letra'    => $datos['letraTexto'],
        'reporte'  => $datos['reporte'],
        'solucion' => $datos['solucion'],
        'html'     => view('pdf.helpdesk.constancia-atencion', $datos)->render(),
    ];
}

test('se imprime desde que el ticket está resuelto, en PDF', function () {
    constanciaDe($this->tecnico, $this->ticketId)->assertStatus(422);

    resolverParaConstancia();

    $pdf = constanciaDe($this->tecnico, $this->ticketId)->assertOk();
    // Dice qué soporte se dio (2026-12-19).
    expect(loQueDibujoLaConstancia()['html'])->toContain('Tipo de soporte')->toContain('Soporte de hardware');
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

test('siempre una hoja: si el texto es largo se achica la letra y, si ni así cabe, se recorta con la referencia al ticket', function () {
    $frase = 'Se cambió el cable de red del punto y se configuró de nuevo la tarjeta de red del equipo. ';
    $largo = fn (int $n) => trim(mb_substr(str_repeat($frase, 60), 0, $n));
    $codigo = Ticket::findOrFail($this->ticketId)->codigo_ticket;

    resolverParaConstancia();
    $c = loQueDibujoLaConstancia();
    expect($c['letra'])->toBe('8.6px')->and($c['solucion']['recortado'])->toBeFalse();

    // Con estos datos, la letra normal deja de alcanzar entre 1.300 y 1.430
    // caracteres (con logo o sin él) y la mínima alcanza hasta 1.800 o 2.100:
    // 1.600 caben completos solo porque se achica la letra.
    Ticket::whereKey($this->ticketId)->update(['solucion' => $largo(1600)]);
    $c = loQueDibujoLaConstancia();
    expect($c['letra'])->not->toBe('8.6px')->and($c['solucion'])->toBe(['texto' => $largo(1600), 'recortado' => false]);

    // 4.000 no caben ni con la letra mínima: se recortan al final de una
    // palabra, con «…» y la referencia al ticket en los dos ejemplares, y
    // queda todo lo que cabe.
    Ticket::whereKey($this->ticketId)->update(['solucion' => $largo(4000)]);
    $c = loQueDibujoLaConstancia();
    $queda = Str::beforeLast($c['solucion']['texto'], '…');
    expect($c['letra'])->toBe('7.4px')
        ->and($c['solucion']['recortado'])->toBeTrue()
        ->and($c['solucion']['texto'])->toEndWith('…')
        ->and($largo(4000))->toStartWith($queda)
        ->and(mb_substr($largo(4000), mb_strlen($queda), 1))->toMatch('/^[\s,;:.]$/u')
        ->and(mb_strlen($queda))->toBeGreaterThan(1500)
        ->and(substr_count($c['html'], "(texto completo en el ticket {$codigo} del SGTH)"))->toBe(2);

    // Una lista, con un renglón por paso, también cabe: recortada.
    Ticket::whereKey($this->ticketId)->update(['solucion' => collect(range(1, 110))->map(fn (int $i) => "{$i}. Se revisó el paso {$i}.")->implode("\n")]);
    $c = loQueDibujoLaConstancia();
    expect($c['solucion']['recortado'])->toBeTrue()->and($c['solucion']['texto'])->toStartWith("1. Se revisó el paso 1.\n2.");
});

test('lo que reportó el servidor se recorta antes que la solución, hasta 200 caracteres', function () {
    $frase = 'La computadora no navega desde la mañana y el cable de red del puesto parece dañado. ';
    $largo = fn (int $n) => trim(mb_substr(str_repeat($frase, 70), 0, $n));
    resolverParaConstancia();

    Ticket::whereKey($this->ticketId)->update(['descripcion' => $largo(4000)]);
    $c = loQueDibujoLaConstancia();
    expect($c['reporte']['recortado'])->toBeTrue()
        ->and(mb_strlen($c['reporte']['texto']))->toBeGreaterThan(201)
        ->and($c['solucion']['recortado'])->toBeFalse();

    // Con los dos largos, lo que reportó queda en el mínimo y se recorta la solución.
    Ticket::whereKey($this->ticketId)->update(['solucion' => $largo(5000)]);
    $c = loQueDibujoLaConstancia();
    expect($c['reporte']['recortado'])->toBeTrue()
        ->and(mb_strlen($c['reporte']['texto']))->toBeLessThanOrEqual(201)
        ->and($c['solucion']['recortado'])->toBeTrue();
});

test('un ticket anulado no tiene constancia', function () {
    $this->actingAs($this->jefe, 'sanctum')->postJson("/api/v1/helpdesk/tickets/{$this->ticketId}/anular", ['motivo' => 'Duplicado.'])->assertOk();

    constanciaDe($this->jefe, $this->ticketId)->assertStatus(422);
});
