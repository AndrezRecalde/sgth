<?php

namespace Tests\Feature\Comunicados;

use App\Enums\AudienciaComunicado;
use App\Enums\EstadoAccionPersonal;
use App\Enums\EstadoComunicado;
use App\Enums\EstadoSubrogacion;
use App\Enums\TipoComunicado;
use App\Enums\TipoNombramiento;
use App\Models\Comunicados\Comunicado;
use App\Models\Estructura\Cargo;
use App\Models\Estructura\PartidaPresupuestaria;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\Expediente\Subrogacion;
use App\Models\User;
use App\Services\Expediente\MovimientoPersonalStateService;
use App\Services\Expediente\SubrogacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| El aviso a todos los servidores de una subrogación o un encargo (pedido del
| 2026-12-08). Decisiones del usuario: sale al registrarse la Acción de
| Personal, es un comunicado oficial con el número de la acción, se publica
| solo, a todos, y se ve tres días como máximo. Si la subrogación se cancela o
| termina antes mientras el aviso está a la vista, se retira.
|
| Hoy es el lunes 12 de octubre de 2026.
*/
beforeEach(function () {
    organigramaDeFirmantesDePrueba();
    Role::firstOrCreate(['name' => 'admin-uath', 'guard_name' => 'sanctum']);
    permisosDeAccionesPersonal();
    $this->travelTo(Carbon::parse('2026-10-12 10:00'));

    $this->user = User::factory()->create(['activo' => true]);
    $this->user->assignRole('admin-uath');
    $this->actingAs($this->user, 'sanctum');

    $this->unidad = UnidadAdministrativa::create(['codigo' => 'DF-AVISO', 'nombre' => 'Dirección Financiera', 'nivel' => 2]);

    foreach (['510512' => 'Subrogaciones', '510513' => 'Encargos'] as $codigo => $descripcion) {
        PartidaPresupuestaria::create([
            'codigo' => $codigo, 'descripcion' => $descripcion,
            'grupo_gasto' => 'Gastos en Personal', 'activo' => true, 'disponible' => true,
        ]);
    }

    $this->director = Puesto::create([
        'unidad_administrativa_id' => $this->unidad->id, 'plazas' => 1, 'activo' => true, 'es_jefe' => true,
        'regimen_laboral' => 'losep',
        'cargo_id' => Cargo::firstOrCreate(['nombre' => 'Director/a Financiero'])->id,
        'grupo_ocupacional_id' => grupoNjsDePrueba()->id,
    ]);

    $this->contador = 0;
    $this->persona = function (string $nombre, string $apellido, ?Puesto $en = null): Servidor {
        $this->contador++;
        $servidor = Servidor::create([
            'cedula' => str_pad((string) (6200000000 + $this->contador), 10, '0', STR_PAD_LEFT),
            'nombre' => $nombre, 'apellido' => $apellido, 'regimen_laboral' => 'losep',
        ]);
        if ($en) {
            ContratoServidor::create([
                'servidor_id' => $servidor->id, 'tipo_nombramiento' => TipoNombramiento::PERMANENTE->value,
                'unidad_administrativa_id' => $this->unidad->id, 'puesto_id' => $en->id,
                'fecha_inicio' => '2018-01-02', 'estado' => 'vigente',
            ]);
        } else {
            vinculoLosepDePrueba($servidor, $this->unidad);
        }

        return $servidor->fresh();
    };

    $this->service = app(SubrogacionService::class);
    $this->estados = app(MovimientoPersonalStateService::class);

    $this->subrogar = fn (array $extra = []) => $this->service->registrar([
        'tipo' => 'subrogacion',
        'servidor_subrogante_id' => ($this->persona)('Ana', 'Pérez')->id,
        'servidor_subrogado_id' => ($this->persona)('Luis', 'Gómez', $this->director)->id,
        'unidad_administrativa_id' => $this->unidad->id, 'puesto_subrogado_id' => $this->director->id,
        'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-30',
        'observacion' => 'El titular está con reposo médico por una cirugía.',
        ...ausenciaOtraDePrueba(),
        ...$extra,
    ]);

    $this->registrarAccion = function (Subrogacion $s): MovimientoPersonal {
        $m = $s->movimientoPersonal;
        $this->estados->transicionar($m->fresh(), EstadoAccionPersonal::SUSCRITA, ['dictamen_presupuestario_ref' => 'DP-2026-001']);

        return $this->estados->transicionar($m->fresh(), EstadoAccionPersonal::REGISTRADA);
    };

    $this->avisos = fn (Subrogacion $s) => Comunicado::where('subrogacion_id', $s->id)->orderBy('id')->get();
});

test('registrar la acción publica un comunicado oficial a todos los servidores', function () {
    $subrogacion = ($this->subrogar)();
    $accion = ($this->registrarAccion)($subrogacion);

    $aviso = ($this->avisos)($subrogacion)->sole();

    expect($aviso->tipo)->toBe(TipoComunicado::COMUNICADO)
        ->and($aviso->estado)->toBe(EstadoComunicado::PUBLICADO)
        ->and($aviso->audiencia)->toBe(AudienciaComunicado::TODOS)
        ->and($aviso->referencia)->toBe($accion->codigo_registro)
        ->and($aviso->requiere_confirmacion)->toBeFalse()
        ->and($aviso->publicado_por)->toBe($this->user->id)
        ->and($aviso->titulo)->toBe('Subrogación del puesto de Director/a Financiero')
        ->and($aviso->resumen)->toBe('Ana Pérez subroga a Luis Gómez en el puesto de Director/a Financiero (Dirección Financiera), del 12/10/2026 al 30/10/2026.')
        ->and($aviso->cuerpo)->toContain('LOSEP, Art. 126');
});

test('se ve tres días: hoy y los dos siguientes', function () {
    ($this->registrarAccion)($subrogacion = ($this->subrogar)());

    $aviso = ($this->avisos)($subrogacion)->sole();

    expect($aviso->publicado_hasta->toDateTimeString())->toBe('2026-10-14 23:59:59')
        ->and($aviso->vigencia(Carbon::parse('2026-10-14 18:00'))->value)->toBe('publicado')
        ->and($aviso->vigencia(Carbon::parse('2026-10-15 08:00'))->value)->toBe('vencido');
});

test('o menos, si la subrogación termina antes', function () {
    ($this->registrarAccion)($subrogacion = ($this->subrogar)(['fecha_fin' => '2026-10-13']));

    expect(($this->avisos)($subrogacion)->sole()->publicado_hasta->toDateString())->toBe('2026-10-13');
});

/**
 * El motivo de la ausencia puede ser de salud —un reposo médico, una
 * enfermedad—, y eso no se publica a toda la institución.
 */
test('no dice por qué falta el titular', function () {
    ($this->registrarAccion)($subrogacion = ($this->subrogar)());

    $aviso = ($this->avisos)($subrogacion)->sole();

    expect($aviso->cuerpo.$aviso->resumen)->not->toContain('reposo')
        ->and($aviso->cuerpo.$aviso->resumen)->not->toContain('RES-PRUEBA');
});

test('mientras la acción está en trámite no se avisa nada', function () {
    $subrogacion = ($this->subrogar)();
    $this->estados->transicionar($subrogacion->movimientoPersonal->fresh(), EstadoAccionPersonal::SUSCRITA, [
        'dictamen_presupuestario_ref' => 'DP-2026-001',
    ]);

    expect(Comunicado::count())->toBe(0);
});

test('la que empieza más adelante se avisa igual al registrarse, y dice desde cuándo', function () {
    $subrogacion = ($this->subrogar)(['fecha_inicio' => '2026-10-19']);
    ($this->registrarAccion)($subrogacion);

    expect($subrogacion->fresh()->estado)->toBe(EstadoSubrogacion::PENDIENTE)
        ->and(($this->avisos)($subrogacion)->sole()->resumen)->toContain('del 19/10/2026 al 30/10/2026');
});

test('el encargo dice que el puesto está vacante y hasta cuándo', function () {
    $encargo = $this->service->registrar([
        'tipo' => 'encargo', 'servidor_subrogante_id' => ($this->persona)('Ana', 'Pérez')->id,
        'unidad_administrativa_id' => $this->unidad->id, 'puesto_subrogado_id' => $this->director->id,
        'fecha_inicio' => '2026-10-12',
    ]);
    ($this->registrarAccion)($encargo);

    $aviso = ($this->avisos)($encargo)->sole();

    expect($aviso->titulo)->toBe('Encargo del puesto de Director/a Financiero')
        ->and($aviso->resumen)->toBe('Ana Pérez queda a cargo del puesto de Director/a Financiero (Dirección Financiera), desde el 12/10/2026, hasta la designación del titular.')
        ->and($aviso->cuerpo)->toContain('por encontrarse vacante, conforme a la LOSEP, Art. 127')
        ->and($aviso->publicado_hasta->toDateString())->toBe('2026-10-14');
});

test('cancelarla con el aviso a la vista lo retira', function () {
    ($this->registrarAccion)($subrogacion = ($this->subrogar)());

    $this->service->cancelar($subrogacion->id, 'El titular no viajó.');

    $aviso = ($this->avisos)($subrogacion)->sole();
    expect($aviso->estado)->toBe(EstadoComunicado::RETIRADO)
        ->and($aviso->motivo_retiro)->toBe('La subrogación se canceló.');
});

test('finalizarla antes también', function () {
    ($this->registrarAccion)($subrogacion = ($this->subrogar)());

    $this->travelTo(Carbon::parse('2026-10-13 09:00'));
    $this->service->finalizar($subrogacion->id);

    expect(($this->avisos)($subrogacion)->sole()->motivo_retiro)->toBe('La subrogación terminó el 13/10/2026.');
});

test('si cambia su fin, el aviso se cambia por otro con las fechas nuevas', function () {
    ($this->registrarAccion)($subrogacion = ($this->subrogar)());

    // Como lo deja el reintegro del titular: termina el 13.
    $subrogacion->fresh()->update(['fecha_fin' => '2026-10-13']);

    [$viejo, $nuevo] = ($this->avisos)($subrogacion)->all();
    expect($viejo->estado)->toBe(EstadoComunicado::RETIRADO)
        ->and($viejo->motivo_retiro)->toBe('Cambió la fecha de fin: termina el 13/10/2026.')
        ->and($nuevo->estado)->toBe(EstadoComunicado::PUBLICADO)
        ->and($nuevo->resumen)->toContain('del 12/10/2026 al 13/10/2026')
        ->and($nuevo->publicado_hasta->toDateString())->toBe('2026-10-13');
});

test('pasados los tres días, el aviso vencido ya no se toca', function () {
    ($this->registrarAccion)($subrogacion = ($this->subrogar)());

    $this->travelTo(Carbon::parse('2026-10-20 09:00'));
    $this->service->cancelar($subrogacion->id, 'Se resolvió de otra forma.');

    expect(($this->avisos)($subrogacion)->sole()->estado)->toBe(EstadoComunicado::PUBLICADO);
});

test('si no hay a quién avisar, la acción se registra igual', function () {
    $subrogacion = ($this->subrogar)();
    User::query()->update(['activo' => false]);

    $accion = ($this->registrarAccion)($subrogacion);

    expect($accion->estado)->toBe(EstadoAccionPersonal::REGISTRADA)
        ->and(Comunicado::count())->toBe(0);
});
