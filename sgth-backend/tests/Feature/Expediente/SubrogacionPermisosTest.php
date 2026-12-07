<?php

namespace Tests\Feature\Expediente;

use App\Models\Estructura\Cargo;
use App\Models\Estructura\PartidaPresupuestaria;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\Expediente\Subrogacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Quién entra a las subrogaciones y qué rechaza el borde HTTP.
 *
 * Hasta el 2026-09-28 la respuesta a lo primero era «cualquiera»: el policy
 * autorizaba la lectura a todo usuario autenticado y las rutas no pedían rol.
 */
beforeEach(function () {
    foreach ([
        'admin-uath', 'asistente-uath', 'auditor',
        'admin-ti', 'servidor',
    ] as $rol) {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'sanctum']);
    }

    $this->unidad = UnidadAdministrativa::create([
        'codigo' => 'PREF-01', 'nombre' => 'Prefectura Provincial', 'nivel' => 1,
        'es_maxima_autoridad' => true, 'estado' => true,
    ]);

    $this->partida = PartidaPresupuestaria::create([
        'codigo' => '510512', 'descripcion' => 'Subrogaciones',
        'grupo_gasto' => 'Gastos en Personal', 'activo' => true, 'disponible' => true,
    ]);

    $this->puesto = Puesto::create([
        'codigo' => 'P-PREF', 'unidad_administrativa_id' => $this->unidad->id,
        'plazas' => 1, 'es_jefe' => true, 'activo' => true,
        'cargo_id' => Cargo::firstOrCreate(['nombre' => 'Prefecto/a Provincial'])->id,
        'partida_presupuestaria_id' => $this->partida->id,
        'grupo_ocupacional_id' => grupoNjsDePrueba()->id,
    ]);

    $this->contador = 0;

    $this->servidorCon = function (?int $puestoId = null): Servidor {
        $this->contador++;

        $servidor = Servidor::create([
            'cedula'   => str_pad((string) (5000000000 + $this->contador), 10, '0', STR_PAD_LEFT),
            'nombre'   => 'Servidor',
            'apellido' => 'Permisos'.$this->contador,
            'fecha_ingreso_institucion' => '2018-01-01',
        ]);

        if ($puestoId) {
            ContratoServidor::create([
                'servidor_id'              => $servidor->id,
                'tipo_nombramiento'        => 'nombramiento_permanente',
                'unidad_administrativa_id' => $this->unidad->id,
                'puesto_id'                => $puestoId,
                'fecha_inicio'             => '2018-01-01',
                'estado'                   => 'vigente',
            ]);
        } else {
            vinculoLosepDePrueba($servidor, $this->unidad);
        }

        return $servidor->fresh();
    };

    $this->comoRol = function (string $rol, ?int $servidorId = null): User {
        $user = User::factory()->create(['servidor_id' => $servidorId]);
        $user->assignRole($rol);
        $this->actingAs($user, 'sanctum');

        return $user;
    };

    $this->datosValidos = function (): array {
        $titular    = ($this->servidorCon)($this->puesto->id);
        $subrogante = ($this->servidorCon)();

        return [
            'tipo'                     => 'subrogacion',
            'servidor_subrogante_id'   => $subrogante->id,
            'servidor_subrogado_id'    => $titular->id,
            'unidad_administrativa_id' => $this->unidad->id,
            'puesto_subrogado_id'      => $this->puesto->id,
            'fecha_inicio'             => now()->addDay()->toDateString(),
            'fecha_fin'                => now()->addMonth()->toDateString(),
            'motivo'                   => 'vacaciones',
            ...ausenciaOtraDePrueba(),
        ];
    };
});

// ── Lectura ─────────────────────────────────────────────────────

test('un servidor raso no lista las subrogaciones de la institución', function () {
    ($this->comoRol)('servidor');

    $this->getJson('/api/v1/expediente/subrogaciones/vigentes')->assertForbidden();
});

test('UATH y auditoría sí leen el listado', function (string $rol) {
    ($this->comoRol)($rol);

    $this->getJson('/api/v1/expediente/subrogaciones/vigentes')->assertOk();
})->with(['admin-uath', 'asistente-uath', 'auditor']);

test('admin-ti no: las subrogaciones son de Talento Humano', function () {
    // Entraba por el Gate::before, que se quitó el 2026-10-26
    // (docs/plan-roles-y-accesos.md, PR 3).
    ($this->comoRol)('admin-ti');

    $this->getJson('/api/v1/expediente/subrogaciones/vigentes')->assertForbidden();
    $this->getJson('/api/v1/expediente/subrogaciones/ausencias-del-titular')->assertForbidden();
});

/**
 * El historial por servidor (`servidor/{id}`) se retiró el 2026-12-07: ninguna
 * pantalla lo llamaba. Que ya no responda es lo que impide que vuelva sin
 * pantalla y sin que nadie revise qué devuelve.
 */
test('el historial por servidor ya no existe', function () {
    $propio = ($this->servidorCon)();
    ($this->comoRol)('admin-uath');

    $this->getJson("/api/v1/expediente/subrogaciones/servidor/{$propio->id}")
        ->assertNotFound();
});

/**
 * Del subrogante y del titular, el listado manda el nombre y nada más. Hasta el
 * 2026-12-07 los cargaba sin columnas, y como `Servidor` no tiene `$hidden`
 * salía la ficha entera —tipo de sangre, contacto de emergencia, enfermedad
 * catastrófica—, también a Auditoría.
 */
test('el listado no manda la ficha del subrogante ni la del titular', function () {
    ($this->comoRol)('admin-uath');
    $this->postJson('/api/v1/expediente/subrogaciones', ($this->datosValidos)())->assertCreated();

    ($this->comoRol)('auditor');
    $fila = $this->getJson('/api/v1/expediente/subrogaciones/vigentes')->assertOk()->json('datos.0');

    $soloElNombre = ['id', 'nombre', 'segundo_nombre', 'apellido', 'segundo_apellido'];
    expect(array_keys($fila['subrogante']))->toEqualCanonicalizing($soloElNombre)
        ->and(array_keys($fila['subrogado']))->toEqualCanonicalizing($soloElNombre)
        ->and($fila['puesto_subrogado']['cargo']['nombre'])->toBe('Prefecto/a Provincial')
        ->and($fila['unidad_administrativa']['nombre'])->toBe('Prefectura Provincial');
});

test('tampoco la respuesta de registrar, que los cargaba para redactar la acción', function () {
    ($this->comoRol)('admin-uath');

    $datos = $this->postJson('/api/v1/expediente/subrogaciones', ($this->datosValidos)())
        ->assertCreated()
        ->json('datos');

    expect($datos)->not->toHaveKey('subrogante')
        ->and($datos)->not->toHaveKey('subrogado');
});

// ── Escritura ───────────────────────────────────────────────────

test('el asistente de UATH registra: ya registra acciones de personal', function () {
    $datos = ($this->datosValidos)();
    ($this->comoRol)('asistente-uath');

    $this->postJson('/api/v1/expediente/subrogaciones', $datos)->assertCreated();
});

test('auditoría lee pero no escribe', function () {
    $datos = ($this->datosValidos)();
    ($this->comoRol)('auditor');

    $this->postJson('/api/v1/expediente/subrogaciones', $datos)->assertForbidden();
});

test('un servidor raso no registra', function () {
    $datos = ($this->datosValidos)();
    ($this->comoRol)('servidor');

    $this->postJson('/api/v1/expediente/subrogaciones', $datos)->assertForbidden();
});

// ── Validación del borde HTTP ───────────────────────────────────

/**
 * El motivo no lo dice la petición: la subrogación lo toma de la ausencia del
 * titular (fase 5.2) y el encargo es siempre por vacante. Hasta el 2026-12-07
 * se validaba contra el enum —antes de eso un valor fuera de lista daba 500— y
 * el encargo lo guardaba tal cual; ahora se descarta.
 */
test('el motivo que manda la petición no cuenta: sale de la ausencia del titular', function () {
    ($this->comoRol)('admin-uath');

    $id = $this->postJson('/api/v1/expediente/subrogaciones', [
        ...($this->datosValidos)(),
        'motivo' => 'lo_que_sea',
    ])->assertCreated()->json('datos.id');

    // La ausencia de prueba es «otra», con su resolución.
    expect(Subrogacion::find($id)->motivo->value)->toBe('otro');
});

test('un tipo fuera del enum también', function () {
    ($this->comoRol)('admin-uath');

    $this->postJson('/api/v1/expediente/subrogaciones', [
        ...($this->datosValidos)(),
        'tipo' => 'comision',
    ])->assertStatus(422)->assertJsonValidationErrors('tipo', 'errores');
});

test('el motivo de una cancelación no pasa de 500 caracteres', function () {
    ($this->comoRol)('admin-uath');

    $this->putJson('/api/v1/expediente/subrogaciones/1/cancelar', [
        'motivo' => str_repeat('a', 501),
    ])->assertStatus(422)->assertJsonValidationErrors('motivo', 'errores');
});

test('el mensaje de validación nombra el campo en español', function () {
    ($this->comoRol)('admin-uath');

    $respuesta = $this->postJson('/api/v1/expediente/subrogaciones', [
        ...($this->datosValidos)(),
        'servidor_subrogante_id' => null,
    ])->assertStatus(422);

    expect($respuesta->json('errores.servidor_subrogante_id.0'))
        ->toContain('servidor subrogante');
});

// ── Paginación del listado ──────────────────────────────────────

/**
 * El listado devolvía la colección entera: nada limita cuántas subrogaciones
 * vigentes puede haber, y la pantalla no tenía paginador que mostrar.
 */
test('el listado viene paginado, con su total aparte de las filas', function () {
    ($this->comoRol)('admin-uath');

    $respuesta = $this->getJson('/api/v1/expediente/subrogaciones/vigentes?per_page=2')
        ->assertOk();

    expect($respuesta->json('meta'))
        ->toHaveKeys(['pagina_actual', 'por_pagina', 'total', 'ultima_pagina'])
        ->and($respuesta->json('meta.por_pagina'))->toBe(2)
        ->and($respuesta->json('datos'))->toBeArray();
});

test('el tamaño de página tiene tope', function () {
    ($this->comoRol)('admin-uath');

    $this->getJson('/api/v1/expediente/subrogaciones/vigentes?per_page=5000')
        ->assertOk()
        ->assertJsonPath('meta.por_pagina', 100);
});
