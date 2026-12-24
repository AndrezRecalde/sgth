<?php

/*
| El aviso de la pantalla «Feriados» (docs/diseno-feriados.md, sección 5): al
| registrar, cambiar o quitar un día, cuántos trámites en curso lo tienen en su
| plazo. Su fecha ya está guardada y no se recalcula (D5).
|
| Hoy es el martes 15 de junio de 2027. El día de las pruebas es el viernes 18.
*/

use App\Enums\EstadoAccionPersonal;
use App\Enums\EstadoPermiso;
use App\Enums\EstadoSumario;
use App\Enums\EstadoTicket;
use App\Enums\EstadoVacacion;
use App\Enums\RegimenLaboral;
use App\Enums\TipoMovimientoPersonal;
use App\Enums\TipoPermiso;
use App\Helpers\DiasHabilesHelper;
use App\Models\Asistencia\PermisoServidor;
use App\Models\Asistencia\Vacacion;
use App\Models\Disciplinario\Sumario;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\Ticket;
use App\Models\User;
use App\Services\Helpdesk\Sla\CalendarioHabil;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Database\Seeders\FeriadoInstitucionalSeeder;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-06-15 10:00'));
    $this->seed(RolPermisoSeeder::class);
    $this->seed(FeriadoInstitucionalSeeder::class);

    $this->th = User::factory()->create(['activo' => true]);
    $this->th->assignRole('admin-uath');

    $unidad = unidadDePrueba(['nombre' => 'Unidad de los plazos']);
    $puesto = puestoDePrueba($unidad);
    $n = 0;

    // Un trámite de cada tipo, de una persona distinta, con su plazo guardado.
    $this->tramite = function (string $tipo, string $desde, string $vence, array $cambios = []) use ($unidad, $puesto, &$n) {
        $n++;
        $servidor = Servidor::forceCreate([
            'cedula' => (string) (800009000 + $n), 'nombre' => 'Ana', 'apellido' => "Plazo {$n}",
            'puesto_id' => $puesto->id, 'unidad_administrativa_id' => $unidad->id,
            'regimen_laboral' => RegimenLaboral::LOSEP, 'fecha_ingreso_institucion' => '2019-03-01', 'estado' => true,
        ]);

        return match ($tipo) {
            'permisos' => PermisoServidor::forceCreate($cambios + [
                'servidor_id' => $servidor->id, 'unidad_administrativa_id' => $unidad->id, 'tipo' => TipoPermiso::PERSONAL->value,
                'fecha' => $desde, 'hora_inicio' => '08:00', 'hora_fin' => '09:00',
                'estado' => EstadoPermiso::PENDIENTE->value, 'vence_en' => $vence, 'folio' => "PER-2027-9{$n}",
            ]),
            'vacaciones' => Vacacion::forceCreate($cambios + [
                'servidor_id' => $servidor->id, 'unidad_administrativa_id' => $unidad->id, 'motivo' => 'vacaciones_anuales',
                'fecha_inicio' => $desde, 'fecha_fin' => $desde, 'fecha_retorno' => $vence, 'fecha_emision' => '2027-06-01',
                'dias_solicitados' => 1, 'tipo_dias' => 'calendario', 'estado' => EstadoVacacion::AUTORIZADA->value, 'folio' => "VAC-2027-9{$n}",
            ]),
            'ingresos' => MovimientoPersonal::forceCreate($cambios + [
                'servidor_id' => $servidor->id, 'tipo_movimiento' => TipoMovimientoPersonal::INGRESO->value,
                'estado' => EstadoAccionPersonal::REGISTRADA->value, 'descripcion' => 'Ingreso de prueba',
                'fecha_efectiva' => $desde, 'fecha_registro' => '2027-06-01', 'presentacion_vence_el' => $vence,
            ]),
            'sumarios' => Sumario::forceCreate($cambios + [
                'servidor_id' => $servidor->id, 'motivo' => "Sumario {$n}", 'estado' => EstadoSumario::EN_PRUEBA->value,
                'fecha_apertura' => '2027-06-01', 'notificado_sn' => true, 'fecha_notificacion' => $desde, 'fecha_termino_prueba' => $vence,
            ]),
            'tickets' => Ticket::forceCreate($cambios + [
                'codigo_ticket' => "TIC-2027-9{$n}", 'solicitante_id' => $servidor->id, 'tipo_ticket' => Ticket::ATENCION,
                'estado' => EstadoTicket::ASIGNADO->value, 'asunto' => 'No imprime', 'descripcion' => 'La impresora no responde.',
                'created_at' => $desde, 'fecha_vencimiento_sla' => $vence,
            ]),
        };
    };

    $this->impacto = fn (string $consulta) => $this->actingAs($this->th, 'sanctum')
        ->getJson("/api/v1/asistencia/feriados/impacto?{$consulta}");
});

const SIN_TRAMITES = ['permisos' => 0, 'vacaciones' => 0, 'ingresos' => 0, 'sumarios' => 0, 'tickets' => 0];

test('cuenta justo los trámites cuya fecha habría sido otra, y registrar el día no los mueve', function () {
    $habiles = new class
    {
        use DiasHabilesHelper { calcularDiasHabiles as public; }
    };
    $inicios = collect(CarbonPeriod::create('2027-06-07', '2027-06-23'))->reject->isWeekend();

    // Lo que guarda cada módulo hoy, con sus propias reglas.
    $plazos = function () use ($habiles, $inicios): array {
        app()->forgetScopedInstances();
        $calendario = app(CalendarioHabil::class);

        return $inicios->mapWithKeys(fn (Carbon $dia) => [$dia->toDateString() => [
            'permisos'   => $habiles->calcularDiasHabiles($dia, 3)->toDateString(),
            'vacaciones' => $habiles->calcularDiasHabiles($dia, 1)->toDateString(),
            'ingresos'   => $habiles->calcularDiasHabiles($dia, 3)->toDateString(),
            'sumarios'   => $habiles->calcularDiasHabiles($dia, 5)->toDateString(),
            'tickets'    => $calendario->sumarHoras($dia->copy()->setTime(10, 0), 8)->toDateTimeString(),
        ]])->all();
    };

    $antes = $plazos();
    foreach ($antes as $desde => $porTipo) {
        foreach ($porTipo as $tipo => $vence) {
            ($this->tramite)($tipo, $tipo === 'tickets' ? "{$desde} 10:00" : $desde, $vence);
        }
    }

    $guardadas = fn (): array => [
        PermisoServidor::orderBy('id')->toBase()->pluck('vence_en')->all(),
        Vacacion::orderBy('id')->toBase()->pluck('fecha_retorno')->all(),
        MovimientoPersonal::orderBy('id')->toBase()->pluck('presentacion_vence_el')->all(),
        Sumario::orderBy('id')->toBase()->pluck('fecha_termino_prueba')->all(),
        Ticket::orderBy('id')->toBase()->pluck('fecha_vencimiento_sla')->all(),
    ];
    $fechas = $guardadas();
    $contados = ($this->impacto)('fecha=2027-06-18')->assertOk()->json('datos');

    $this->postJson('/api/v1/asistencia/feriados/2027/dias', [
        'tipo' => 'local', 'nombre' => 'Cantonización', 'fecha' => '2027-06-17', 'descanso' => '2027-06-18',
    ])->assertOk();

    $despues = $plazos();
    $habrianCambiado = SIN_TRAMITES;
    foreach ($antes as $desde => $porTipo) {
        foreach ($porTipo as $tipo => $vence) {
            $habrianCambiado[$tipo] += $despues[$desde][$tipo] !== $vence ? 1 : 0;
        }
    }

    expect($contados)->toBe($habrianCambiado)
        ->and($habrianCambiado)->toBe(['permisos' => 3, 'vacaciones' => 1, 'ingresos' => 3, 'sumarios' => 5, 'tickets' => 2])
        ->and($guardadas())->toBe($fechas)
        ->and($fechas[0])->toHaveCount($inicios->count());
});

test('lo que ya terminó no está en curso', function () {
    ($this->tramite)('permisos', '2027-06-16', '2027-06-21', ['estado' => EstadoPermiso::ACTIVO->value]);
    ($this->tramite)('vacaciones', '2027-06-17', '2027-06-18', ['estado' => EstadoVacacion::REGISTRADA->value]);
    ($this->tramite)('ingresos', '2027-06-16', '2027-06-21', ['fecha_posesion' => '2027-06-16']);
    ($this->tramite)('sumarios', '2027-06-16', '2027-06-23', ['estado' => EstadoSumario::CON_INFORME->value]);
    ($this->tramite)('tickets', '2027-06-17 10:00', '2027-06-18 09:00', ['estado' => EstadoTicket::RESUELTO->value]);

    ($this->impacto)('fecha=2027-06-18')->assertOk()->assertJsonPath('datos', SIN_TRAMITES);
});

test('el plazo de un ingreso corre desde el registro si es posterior a la fecha en que rige', function () {
    // Rigió el lunes 14 y se registró el viernes 18: el 18 no cuenta.
    ($this->tramite)('ingresos', '2027-06-14', '2027-06-23', ['fecha_registro' => '2027-06-18']);

    ($this->impacto)('fecha=2027-06-18')->assertJsonPath('datos.ingresos', 0);
    ($this->impacto)('fecha=2027-06-21')->assertJsonPath('datos.ingresos', 1);
});

test('un sumario sin fecha de notificación cuenta desde su apertura', function () {
    ($this->tramite)('sumarios', '2027-06-16', '2027-06-23', ['fecha_notificacion' => null, 'fecha_apertura' => '2027-06-16']);

    ($this->impacto)('fecha=2027-06-16')->assertJsonPath('datos.sumarios', 0);
    ($this->impacto)('fecha=2027-06-17')->assertJsonPath('datos.sumarios', 1);
});

test('al mover un descanso cuenta los del día que deja de serlo y los del nuevo, sin repetir', function () {
    ($this->tramite)('permisos', '2027-06-15', '2027-06-18'); // solo el 18
    ($this->tramite)('permisos', '2027-06-17', '2027-06-22'); // el 18 y el 22
    ($this->tramite)('permisos', '2027-06-21', '2027-06-24'); // solo el 22

    ($this->impacto)('fecha=2027-06-22')->assertJsonPath('datos.permisos', 2);
    ($this->impacto)('fecha=2027-06-22&anterior=2027-06-18')->assertJsonPath('datos.permisos', 3);
});

test('lo consulta quien gestiona el calendario, y pide una fecha', function () {
    ($this->impacto)('')->assertUnprocessable()->assertJsonStructure(['errores' => ['fecha']]);

    $asistente = User::factory()->create(['activo' => true]);
    $asistente->assignRole('asistente-uath');
    $ruta = '/api/v1/asistencia/feriados/impacto?fecha=2027-06-18';

    $this->actingAs($asistente, 'sanctum')->getJson($ruta)->assertForbidden();
    $asistente->givePermissionTo('gestionar-feriados');
    $this->actingAs($asistente->fresh(), 'sanctum')->getJson($ruta)->assertOk();
});
