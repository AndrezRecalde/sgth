<?php

/*
| El Inicio de Talento Humano, `GET sgth/inicio`
| (docs/diseno-inicio-talento-humano.md, 4.3 a 5): un bloque para el que el
| usuario no tiene permiso llega en null, y cada fila de «Por atender» y cada
| plazo salen solo con el permiso del listado al que llevan.
*/

use App\Enums\CausaLicencia;
use App\Enums\EstadoAccionPersonal;
use App\Enums\RegimenLaboral;
use App\Enums\TipoMovimientoPersonal;
use App\Enums\TipoNombramiento;
use App\Models\Asistencia\Licencia;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolPermisoSeeder::class);
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(9, 0));

    $this->unidad = unidadDePrueba(['nombre' => 'Unidad del Inicio']);
    $cedula = 800006600;
    $this->servidor = function (string $apellido) use (&$cedula) {
        return Servidor::forceCreate([
            'cedula'                    => '0'.(++$cedula),
            'nombre'                    => 'Ana',
            'apellido'                  => $apellido,
            'puesto_id'                 => puestoDePrueba($this->unidad)->id,
            'unidad_administrativa_id'  => $this->unidad->id,
            'regimen_laboral'           => RegimenLaboral::LOSEP,
            'fecha_ingreso_institucion' => '2019-03-01',
            'estado'                    => true,
        ]);
    };

    $this->usuario = function (string $rol, ?Servidor $servidor = null) {
        $usuario = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $servidor?->id]);
        $usuario->assignRole($rol);

        return $usuario;
    };

    $this->inicio = fn (User $quien) => $this->actingAs($quien, 'sanctum')->getJson('/api/v1/sgth/inicio');
    $this->claves = fn (User $quien) => collect(($this->inicio)($quien)->assertOk()->json('datos.por_atender'))
        ->pluck('clave')->all();
});

test('no entra quien no tiene el permiso de ningún bloque, tampoco el Dispensario por las certificaciones', function (string $rol) {
    ($this->inicio)(($this->usuario)($rol))->assertForbidden();
})->with(['servidor', 'tecnico-sso', 'financiero', 'admin-dispensario', 'medico-ocupacional']);

test('el Administrador UATH ve todos los bloques y todas las filas', function () {
    $admin = ($this->usuario)('admin-uath');
    $datos = ($this->inicio)($admin)->assertOk()->json('datos');

    foreach (['hoy', 'por_atender', 'plazos', 'plantilla', 'asistencia_mes', 'procesos'] as $bloque) {
        expect($datos[$bloque])->not->toBeNull("falta {$bloque}");
    }
    expect(array_filter($datos['hoy']))->toHaveCount(4)
        ->and(array_filter($datos['procesos']))->toHaveCount(4)
        ->and($datos['plantilla']['movimientos'])->not->toBeNull()
        ->and(($this->claves)($admin))->toBe([
            'permisos_por_confirmar', 'certificados_por_aprobar', 'vacaciones_por_registrar', 'licencias_por_aprobar',
            'calendario_por_confirmar',
            'titulos_por_validar', 'cargas_por_validar', 'documentos_por_validar',
            'solicitudes_de_accion', 'acciones_por_suscribir', 'acciones_por_registrar', 'acciones_por_notificar',
            'novedades_por_entregar',
        ]);
});

test('el Asistente UATH prepara y notifica, y no registra vacaciones ni ve sumarios', function () {
    $asistente = ($this->usuario)('asistente-uath');
    $datos = ($this->inicio)($asistente)->assertOk()->json('datos');

    expect(($this->claves)($asistente))->toBe([
        'permisos_por_confirmar', 'certificados_por_aprobar', 'licencias_por_aprobar',
        'titulos_por_validar', 'cargas_por_validar', 'documentos_por_validar',
        'solicitudes_de_accion', 'acciones_por_notificar',
    ])
        ->and($datos['procesos']['disciplinario'])->toBeNull()
        ->and($datos['procesos']['reclutamiento'])->toBeNull()
        ->and($datos['procesos']['pasantias'])->not->toBeNull()
        ->and(collect($datos['plazos']['en_seguimiento'])->pluck('tipo')->all())
        ->toBe(['vacaciones_cerca_del_tope', 'pasantias_por_cerrar']);
});

test('el Auditor consulta: sin bandejas, sin movimientos y solo con las pasantías en procesos', function () {
    $datos = ($this->inicio)(($this->usuario)('auditor'))->assertOk()->json('datos');

    expect($datos['por_atender'])->toBeNull()
        ->and($datos['plantilla']['movimientos'])->toBeNull()
        ->and($datos['asistencia_mes'])->not->toBeNull()
        ->and(array_keys(array_filter($datos['procesos'])))->toBe(['pasantias'])
        ->and(array_filter($datos['hoy']))->toHaveCount(4);
});

test('el Técnico de Asistencia ve los ausentes, sus bandejas y el tope, sin «Vencen en 30 días»', function () {
    $tecnico = ($this->usuario)('tecnico-asistencia');
    $datos = ($this->inicio)($tecnico)->assertOk()->json('datos');

    expect(array_keys(array_filter($datos['hoy'])))->toBe(['ausentes_hoy'])
        ->and(($this->claves)($tecnico))->toBe([
            'permisos_por_confirmar', 'certificados_por_aprobar', 'vacaciones_por_registrar', 'licencias_por_aprobar',
        ])
        ->and($datos['plazos']['proximos'])->toBe([])
        ->and(collect($datos['plazos']['en_seguimiento'])->pluck('tipo')->all())->toBe(['vacaciones_cerca_del_tope'])
        ->and($datos['plantilla'])->toBeNull()
        ->and($datos['procesos'])->toBeNull();
});

test('Trabajo Social ve solo sus tres bandejas, y de las licencias solo las de salud y calamidad', function () {
    $servidor = ($this->servidor)('Licenciada');
    $licencia = fn (CausaLicencia $causa, string $folio) => Licencia::forceCreate([
        'folio' => $folio, 'servidor_id' => $servidor->id, 'causa' => $causa->value,
        'fecha_inicio' => '2026-12-20', 'fecha_fin' => '2026-12-22', 'dias' => 3,
        'documento_ruta' => 'licencias/x.pdf', 'documento_nombre' => 'x.pdf',
    ]);
    $licencia(CausaLicencia::ENFERMEDAD, 'LIC-1');
    $licencia(CausaLicencia::MATERNIDAD, 'LIC-2');

    $trabajoSocial = ($this->usuario)('trabajo-social');
    $datos = ($this->inicio)($trabajoSocial)->assertOk()->json('datos');
    $filas = collect($datos['por_atender'])->keyBy('clave');

    expect($filas->keys()->all())->toBe(['certificados_por_aprobar', 'licencias_por_aprobar', 'cargas_por_validar'])
        ->and($filas['licencias_por_aprobar']['total'])->toBe(1)
        ->and($datos['hoy'])->toBeNull()
        ->and($datos['plazos'])->toBeNull()
        ->and($datos['plantilla'])->toBeNull();

    $admin = collect(($this->inicio)(($this->usuario)('admin-uath'))->json('datos.por_atender'))->keyBy('clave');
    expect($admin['licencias_por_aprobar']['total'])->toBe(2);
});

test('los movimientos del mes cuentan solo las acciones registradas o notificadas', function () {
    $servidor = ($this->servidor)('Ingresante');
    foreach ([EstadoAccionPersonal::REGISTRADA, EstadoAccionPersonal::NOTIFICADA, EstadoAccionPersonal::BORRADOR, EstadoAccionPersonal::ANULADA] as $estado) {
        MovimientoPersonal::create([
            'servidor_id'     => $servidor->id,
            'tipo_movimiento' => TipoMovimientoPersonal::INGRESO->value,
            'estado'          => $estado,
            'descripcion'     => 'Ingreso de prueba',
            'fecha_efectiva'  => '2026-12-02',
        ]);
    }

    $datos = ($this->inicio)(($this->usuario)('admin-uath'))->assertOk()->json('datos.plantilla.movimientos');

    expect($datos)->toBe(['ingresos' => 2, 'salidas' => 0, 'traslados' => 0]);
});

test('en la bandeja de acciones nadie cuenta lo que se le prepara a él', function () {
    $propio = ($this->servidor)('Propio');
    $otro = ($this->servidor)('Otro');
    foreach ([$propio, $otro] as $servidor) {
        MovimientoPersonal::create([
            'servidor_id'     => $servidor->id,
            'tipo_movimiento' => TipoMovimientoPersonal::TRASLADO->value,
            'estado'          => EstadoAccionPersonal::BORRADOR,
            'descripcion'     => 'Borrador de prueba',
            'fecha_efectiva'  => '2026-12-20',
        ]);
    }

    $filas = collect(($this->inicio)(($this->usuario)('admin-uath', $propio))->json('datos.por_atender'))->keyBy('clave');

    expect($filas['acciones_por_suscribir']['total'])->toBe(1);
});

test('un contrato que vence en 30 días sale en los plazos de quien ve el expediente, no del auditor', function () {
    $servidor = ($this->servidor)('Ocasional');
    ContratoServidor::create([
        'servidor_id'              => $servidor->id,
        'tipo_nombramiento'        => TipoNombramiento::SERVICIOS_OCASIONALES->value,
        'unidad_administrativa_id' => $this->unidad->id,
        'puesto_id'                => $servidor->puesto_id,
        'fecha_inicio'             => '2026-01-02',
        'fecha_fin'                => '2026-12-31',
        'estado'                   => 'vigente',
    ]);

    $datos = ($this->inicio)(($this->usuario)('admin-uath'))->assertOk()->json('datos');
    $contrato = collect($datos['plazos']['proximos'])->firstWhere('tipo', 'contrato');

    expect($contrato)->toMatchArray([
        'fecha'          => '2026-12-31',
        'dias_restantes' => 15,
        'unidad'         => 'Unidad del Inicio',
        'servidor'       => ['id' => $servidor->id, 'nombre' => 'Ocasional Ana'],
    ])
        ->and($datos['hoy']['vencen_en_30_dias'])->toBe(['total' => 1, 'vencidos' => 0, 'proximos_7_dias' => 0]);

    $auditor = ($this->inicio)(($this->usuario)('auditor'))->json('datos.plazos.proximos');
    expect(collect($auditor)->where('tipo', 'contrato'))->toBeEmpty();
});

// ── El calendario de feriados (docs/diseno-feriados.md, D7) ─────

test('en diciembre recuerda confirmar el calendario del año siguiente, y confirmado queda «Al día»', function () {
    $admin = ($this->usuario)('admin-uath');
    $fila = fn () => collect(($this->inicio)($admin)->json('datos.por_atender'))->firstWhere('clave', 'calendario_por_confirmar');

    expect($fila())->toBe(['grupo' => 'asistencia', 'clave' => 'calendario_por_confirmar', 'total' => 1, 'anio' => 2027]);

    $this->postJson('/api/v1/asistencia/feriados/2027/confirmar')->assertOk();

    expect($fila())->toBe(['grupo' => 'asistencia', 'clave' => 'calendario_por_confirmar', 'total' => 0, 'anio' => 2027]);

    // Pasado diciembre ya no hace falta decirlo.
    $this->travelTo(now()->setDate(2027, 1, 4));
    expect($fila())->toBeNull();
});

test('si el año empieza sin confirmarse, lo sigue recordando; en noviembre todavía no habla del siguiente', function () {
    $admin = ($this->usuario)('admin-uath');

    // 2026 no se confirma: no hay nada que recordar hasta diciembre.
    $this->travelTo(now()->setDate(2026, 11, 30));
    expect(($this->claves)($admin))->not->toContain('calendario_por_confirmar');

    $this->travelTo(now()->setDate(2027, 1, 4));
    expect(collect(($this->inicio)($admin)->json('datos.por_atender'))->firstWhere('clave', 'calendario_por_confirmar'))
        ->toMatchArray(['total' => 1, 'anio' => 2027]);
});

test('el recordatorio sale al asistente solo si tiene el permiso, y basta ese permiso para entrar al Inicio', function () {
    $asistente = ($this->usuario)('asistente-uath');
    expect(($this->claves)($asistente))->not->toContain('calendario_por_confirmar');

    $asistente->givePermissionTo('gestionar-feriados');
    expect(($this->claves)($asistente->fresh()))->toContain('calendario_por_confirmar');

    $soloFeriados = ($this->usuario)('servidor');
    $soloFeriados->givePermissionTo('gestionar-feriados');
    expect(($this->claves)($soloFeriados->fresh()))->toBe(['calendario_por_confirmar']);
});
