<?php

use App\Enums\EstadoBien;
use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\InventarioTi\AsignacionBien;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
| Registrar un equipo y entregarlo en custodia de una vez (2026-12-17). Antes
| eran dos pasos: el alta y, desde la ficha, «Entregar en custodia». La entrega
| sigue sus propias reglas, y si no procede el equipo tampoco queda.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Servidor::unguard();

    $this->seed(RolPermisoSeeder::class);
    $this->jefe = User::factory()->create(['primer_login' => false]);
    $this->jefe->assignRole('jefe-tic');

    $servidor = fn (string $cedula, string $apellido) => Servidor::create([
        'cedula' => $cedula, 'nombre' => 'Ana', 'apellido' => $apellido,
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $this->custodio = $servidor('0807777771', 'Benavides');
    $this->quienLoUsa = $servidor('0807777772', 'Luzuriaga');

    $this->ficha = [
        'codigo_institucional' => '905001',
        'tipo_bien_id'         => TipoBien::create(['nombre' => 'Computador'])->id,
        'marca_id'             => Marca::create(['nombre' => 'DELL'])->id,
        'modelo'               => 'OptiPlex 3000',
        'condicion_fisica'     => 'bueno',
    ];
    $this->custodia = [
        'servidor_id'         => $this->custodio->id,
        'usuario_servidor_id' => $this->quienLoUsa->id,
        'fecha_asignacion'    => now()->toDateString(),
        'memorando_numero'    => '  Memorando Nº 070 GADPE-HAP-GTIC-2026  ',
        'observaciones'       => 'Se entrega con teclado y mouse.',
    ];

    $this->actingAs($this->jefe, 'sanctum');
});

test('registrar el equipo con su custodio deja la entrega, el equipo en uso y el acta lista', function () {
    $datos = $this->postJson('/api/v1/inventario/bienes', [...$this->ficha, 'custodia' => $this->custodia])
        ->assertCreated()->json('datos');

    expect($datos['custodio']['nombre'])->toBe('Benavides Ana');

    $bien = BienInformatico::findOrFail($datos['id']);
    $entrega = AsignacionBien::where('bien_informatico_id', $bien->id)->sole();
    expect($bien->estado_operativo)->toBe(EstadoBien::EN_USO)
        ->and($entrega->servidor_id)->toBe($this->custodio->id)
        ->and($entrega->usuario_servidor_id)->toBe($this->quienLoUsa->id)
        ->and($entrega->memorando_numero)->toBe('Memorando Nº 070 GADPE-HAP-GTIC-2026')
        ->and($entrega->observaciones)->toBe('Se entrega con teclado y mouse.')
        ->and($entrega->motivo)->toBe(AsignacionBien::MOTIVO_ENTREGA)
        ->and($entrega->created_by)->toBe($this->jefe->id);

    $this->get("/api/v1/inventario/asignaciones/{$entrega->id}/acta")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('sin custodia el alta sigue igual: el equipo queda disponible y sin entrega', function () {
    $id = $this->postJson('/api/v1/inventario/bienes', $this->ficha)->assertCreated()->json('datos.id');

    expect(BienInformatico::findOrFail($id)->estado_operativo)->toBe(EstadoBien::DISPONIBLE)
        ->and(AsignacionBien::count())->toBe(0);
});

test('si la entrega no procede, el equipo tampoco queda registrado', function () {
    // Uno de préstamo no se entrega en custodia: la regla es de la entrega.
    $this->postJson('/api/v1/inventario/bienes', [...$this->ficha, 'prestable' => true, 'custodia' => $this->custodia])
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'El equipo es del grupo de préstamo: se presta, no se entrega en custodia.');

    expect(BienInformatico::where('codigo_institucional', '905001')->exists())->toBeFalse()
        ->and(AsignacionBien::count())->toBe(0);
});

test('la custodia pide el custodio y una fecha que no sea futura', function () {
    $this->postJson('/api/v1/inventario/bienes', [...$this->ficha, 'custodia' => [
        'fecha_asignacion' => now()->addDay()->toDateString(),
    ]])
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['custodia.servidor_id', 'custodia.fecha_asignacion']]);

    expect(BienInformatico::count())->toBe(0);
});

test('al corregir un equipo no se entrega en custodia: eso va por la ficha', function () {
    $id = $this->postJson('/api/v1/inventario/bienes', $this->ficha)->assertCreated()->json('datos.id');

    $this->putJson("/api/v1/inventario/bienes/{$id}", ['modelo' => 'OptiPlex 3010', 'custodia' => $this->custodia])
        ->assertOk();

    expect(AsignacionBien::count())->toBe(0)
        ->and(BienInformatico::findOrFail($id)->modelo)->toBe('OptiPlex 3010');
});
