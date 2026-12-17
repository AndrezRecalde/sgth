<?php

/*
| Los listados a los que llevan los plazos del Inicio de Talento Humano
| (docs/diseno-inicio-talento-humano.md, PR 3): con el filtro de la URL, el
| listado enseña lo mismo que la fila cuenta. Las dos consultas leen una sola
| regla (ContratoServidor::porVencerEntre, Subrogacion::porTerminarHasta), y
| estas pruebas comparan la cifra con la lista para que no se separen.
*/

use App\Enums\EstadoSubrogacion;
use App\Enums\RegimenLaboral;
use App\Enums\TipoNombramiento;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\Expediente\Subrogacion;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolPermisoSeeder::class);
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(9, 0));

    $this->unidad = unidadDePrueba(['nombre' => 'Unidad de los enlaces']);
    $cedula = 800007700;
    $this->servidor = function (string $apellido) use (&$cedula) {
        return Servidor::forceCreate([
            'cedula'                    => '0'.(++$cedula),
            'nombre'                    => 'Luis',
            'apellido'                  => $apellido,
            'puesto_id'                 => puestoDePrueba($this->unidad)->id,
            'unidad_administrativa_id'  => $this->unidad->id,
            'regimen_laboral'           => RegimenLaboral::LOSEP,
            'fecha_ingreso_institucion' => '2019-03-01',
            'estado'                    => true,
        ]);
    };

    $this->admin = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->admin->assignRole('admin-uath');

    $this->plazosDe = fn (string $tipo) => collect(
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/sgth/inicio')->assertOk()->json('datos.plazos.proximos')
    )->where('tipo', $tipo);
});

test('el Expediente con contrato_vence_en_dias lista a quienes cuenta la fila «contratos terminan»', function () {
    $contrato = function (Servidor $servidor, ?string $fin, string $estado = 'vigente') {
        ContratoServidor::create([
            'servidor_id'              => $servidor->id,
            'tipo_nombramiento'        => TipoNombramiento::SERVICIOS_OCASIONALES->value,
            'unidad_administrativa_id' => $this->unidad->id,
            'puesto_id'                => $servidor->puesto_id,
            'fecha_inicio'             => '2026-01-02',
            'fecha_fin'                => $fin,
            'estado'                   => $estado,
        ]);
    };

    $hoy = ($this->servidor)('Termina Hoy');
    $contrato($hoy, '2026-12-16');
    $enQuince = ($this->servidor)('Termina En Quince');
    $contrato($enQuince, '2026-12-31');
    $contrato(($this->servidor)('Termina En Febrero'), '2027-02-15');
    $contrato(($this->servidor)('Ya Terminado'), '2026-12-10', 'terminado');
    $contrato(($this->servidor)('Sin Fecha De Fin'), null);

    $lista = $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/expediente/servidores?contrato_vence_en_dias=30')
        ->assertOk()
        ->json('datos');

    expect(collect($lista)->pluck('id')->sort()->values()->all())
        ->toBe(collect([$hoy->id, $enQuince->id])->sort()->values()->all())
        ->and(($this->plazosDe)('contrato')->pluck('servidor.id')->sort()->values()->all())
        ->toBe(collect($lista)->pluck('id')->sort()->values()->all());
});

test('las subrogaciones con vence_en_dias son las activas que cuenta el plazo, sin pendientes ni encargos sin fin', function () {
    $titular = ($this->servidor)('Titular');
    $subrogacion = function (string $apellido, string $tipo, ?string $fin, EstadoSubrogacion $estado) use ($titular) {
        return Subrogacion::create([
            'tipo'                     => $tipo,
            'servidor_subrogante_id'   => ($this->servidor)($apellido)->id,
            'servidor_subrogado_id'    => $tipo === 'subrogacion' ? $titular->id : null,
            'unidad_administrativa_id' => $this->unidad->id,
            'puesto_subrogado_id'      => $titular->puesto_id,
            'fecha_inicio'             => '2026-12-01',
            'fecha_fin'                => $fin,
            'motivo'                   => $tipo === 'subrogacion' ? 'vacaciones' : 'encargo_vacante',
            'estado'                   => $estado,
            'registrado_por'           => $this->admin->id,
        ]);
    };

    $porTerminar = $subrogacion('Termina Pronto', 'subrogacion', '2026-12-26', EstadoSubrogacion::ACTIVA);
    $subrogacion('Termina En Marzo', 'subrogacion', '2027-03-01', EstadoSubrogacion::ACTIVA);
    $subrogacion('Pendiente', 'subrogacion', '2026-12-26', EstadoSubrogacion::PENDIENTE);
    $subrogacion('Encargo Sin Fin', 'encargo', null, EstadoSubrogacion::ACTIVA);

    $vigentes = fn (string $query = '') => collect($this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/expediente/subrogaciones/vigentes'.$query)
        ->assertOk()
        ->json('datos'))->pluck('id');

    expect($vigentes('?vence_en_dias=30')->all())->toBe([$porTerminar->id])
        ->and(($this->plazosDe)('subrogacion')->pluck('referencia_id')->all())->toBe([$porTerminar->id])
        // Sin el filtro, el listado sigue con las cuatro vigentes.
        ->and($vigentes()->count())->toBe(4);
});
