<?php

use App\Enums\EstadoTicket;
use App\Enums\RegimenLaboral;
use App\Models\Estructura\Cargo;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\EncuestaSatisfaccion;
use App\Models\Helpdesk\Ticket;
use App\Models\User;
use App\Services\Helpdesk\Tickets\MetricasTickets;
use App\Services\Tic\Reportes\ReporteTicketsService;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/*
| Las actividades relevantes de TIC (pedido del 2026-12-14): lo que el Jefe de
| la Unidad de TIC le encarga a un técnico de palabra, por correo o por
| memorando. El técnico la registra en la mesa de ayuda, a su nombre y con el
| jefe como solicitante; abierta, o ya hecha con el día en que la hizo. Se
| cierra sola al resolverla, sin SLA ni encuesta ni correos, y sale en el
| informe de Actividades de soporte, no en los indicadores de la mesa.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

const URL_ACTIVIDAD_RELEVANTE = '/api/v1/helpdesk/tickets/actividades-relevantes';
const MIGRACION_ACTIVIDADES_RELEVANTES = 'migrations/2027_01_23_000000_actividades_relevantes_de_tic.php';
const MIGRACION_ACTIVIDADES_SIN_MEDIO = 'migrations/2027_01_24_000000_actividades_relevantes_sin_medio.php';

beforeEach(function () {
    Servidor::unguard();
    $this->seed(RolPermisoSeeder::class);
    $this->travelTo(now()->setDate(2026, 10, 16)->setTime(10, 0));

    // El organigrama: la Unidad de TIC con su jefe titular.
    $raiz = UnidadAdministrativa::create(['codigo' => 'GADPE', 'nombre' => 'GADPE', 'nivel' => 1]);
    $tic = UnidadAdministrativa::create([
        'codigo' => 'GADPE-15', 'nombre' => 'Gestión de Tecnologías de la Información y Comunicación', 'nivel' => 2, 'unidad_padre_id' => $raiz->id,
    ]);
    $puesto = Puesto::create([
        'unidad_administrativa_id' => $tic->id, 'plazas' => 1, 'activo' => true, 'es_jefe' => true,
        'cargo_id' => Cargo::firstOrCreate(['nombre' => 'Director de TIC'])->id,
    ]);
    $this->servidorJefe = Servidor::create([
        'cedula' => '0806612345', 'nombre' => 'Mariana', 'apellido' => 'Estupiñán',
        'unidad_administrativa_id' => $tic->id, 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $this->contratoJefe = ContratoServidor::create([
        'servidor_id' => $this->servidorJefe->id, 'tipo_nombramiento' => 'nombramiento_permanente', 'unidad_administrativa_id' => $tic->id,
        'puesto_id' => $puesto->id, 'fecha_inicio' => '2023-05-15', 'estado' => 'vigente',
    ]);
    $this->jefe = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $this->servidorJefe->id]);
    $this->jefe->assignRole('jefe-tic');

    $this->tecnico = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->tecnico->assignRole('tecnico-dtic');
    $this->otroTecnico = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->otroTecnico->assignRole('tecnico-dtic');

    $this->servidorComun = Servidor::create([
        'cedula' => '0806654321', 'nombre' => 'Rosa', 'apellido' => 'Cortez', 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $this->usuarioComun = User::factory()->create(['primer_login' => false, 'servidor_id' => $this->servidorComun->id]);
    $this->usuarioComun->assignRole('servidor');

    $this->actingAs($this->tecnico, 'sanctum');
});

/** @return array<string, mixed> */
function datosDeActividadRelevante(array $cambios = []): array
{
    return array_merge([
        'asunto'            => 'Respaldo de los buzones de correo',
        'descripcion'       => 'Sacar el respaldo de los buzones de Comunicación antes del cambio de servidor.',
        'referencia_pedido' => 'Respaldo antes de la migración',
        'pedido_en'         => '2026-10-15',
    ], $cambios);
}

function registrarActividadRelevante(array $cambios = []): Ticket
{
    $id = test()->postJson(URL_ACTIVIDAD_RELEVANTE, datosDeActividadRelevante($cambios))->assertCreated()->json('datos.id');

    return Ticket::findOrFail($id);
}

test('el técnico registra lo que le pidió el Jefe de TIC: a su nombre, en proceso y sin SLA', function () {
    $respuesta = $this->postJson(URL_ACTIVIDAD_RELEVANTE, datosDeActividadRelevante())->assertCreated();

    $respuesta->assertJsonPath('datos.es_actividad_relevante', true)
        ->assertJsonPath('datos.pedido.referencia', 'Respaldo antes de la migración')
        ->assertJsonPath('datos.pedido.fecha', '2026-10-15')
        ->assertJsonPath('datos.sla.estado', null);

    $t = Ticket::findOrFail($respuesta->json('datos.id'));
    expect($t->tipo_ticket)->toBe(Ticket::ACTIVIDAD_RELEVANTE)
        ->and($t->solicitante_id)->toBe($this->servidorJefe->id)
        ->and($t->tecnico_id)->toBe($this->tecnico->id)
        ->and($t->registrado_por)->toBe($this->tecnico->id)
        ->and($t->estado)->toBe(EstadoTicket::EN_PROCESO)
        ->and($t->categoria_id)->toBeNull()
        ->and($t->sla_id)->toBeNull()
        ->and($t->fecha_vencimiento_sla)->toBeNull()
        ->and($t->historial()->reorder('id')->first()->detalle)->toBe('Actividad relevante que pidió Mariana Estupiñán el 15/10/2026.');
});

test('ya realizada: se registra cerrada con el día en que la hizo, y el informe la pone en ese día', function () {
    $t = registrarActividadRelevante(['realizada' => true, 'realizada_en' => '2026-10-15', 'solucion' => 'Quedó el respaldo en el almacenamiento de red.', 'tipo_soporte' => 'soporte_software']);

    expect($t->estado)->toBe(EstadoTicket::CERRADO)
        ->and($t->resuelto_en->toDateString())->toBe('2026-10-15')
        ->and($t->resuelto_por)->toBe($this->tecnico->id)
        ->and($t->historial()->reorder('id')->pluck('estado_nuevo')->map->value->all())->toBe(['en_proceso', 'resuelto', 'cerrado']);

    $informe = $this->getJson('/api/v1/tic/actividades-soporte?desde=2026-10-01&hasta=2026-10-31')->assertOk()->json('datos');
    expect($informe['resumen']['actividad'])->toBe(1)
        ->and($informe['resumen']['ticket'])->toBe(0)
        ->and($informe['indicadores']['resueltos'])->toBe(0)
        ->and($informe['actividades'][0])->toMatchArray([
            'tipo' => 'actividad', 'tipo_etiqueta' => 'Actividad relevante', 'fecha' => '2026-10-15', 'referencia' => $t->codigo_ticket,
            'descripcion' => 'Respaldo de los buzones de correo',
            'detalle' => 'Lo pidió Estupiñán Mariana el 15/10/2026 · Referencia: Respaldo antes de la migración · Soporte de software · Lo realizado: Quedó el respaldo en el almacenamiento de red.',
        ]);
});

test('lo realizado es de este mes y no antes del pedido, y el pedido no es futuro', function () {
    $this->postJson(URL_ACTIVIDAD_RELEVANTE, datosDeActividadRelevante(['realizada' => true, 'realizada_en' => '2026-09-30', 'pedido_en' => '2026-09-29', 'solucion' => 'Se hizo el respaldo.', 'tipo_soporte' => 'soporte_software']))
        ->assertUnprocessable()->assertJsonValidationErrors(['realizada_en'], 'errores');
    $this->postJson(URL_ACTIVIDAD_RELEVANTE, datosDeActividadRelevante(['realizada' => true, 'realizada_en' => '2026-10-14', 'solucion' => 'Se hizo el respaldo.', 'tipo_soporte' => 'soporte_software']))
        ->assertUnprocessable()->assertJsonValidationErrors(['realizada_en'], 'errores');
    $this->postJson(URL_ACTIVIDAD_RELEVANTE, datosDeActividadRelevante(['pedido_en' => '2026-10-17']))
        ->assertUnprocessable()->assertJsonValidationErrors(['pedido_en'], 'errores');
    $this->postJson(URL_ACTIVIDAD_RELEVANTE, datosDeActividadRelevante(['pedido_en' => null, 'realizada' => true]))
        ->assertUnprocessable()->assertJsonValidationErrors(['pedido_en', 'realizada_en', 'solucion', 'tipo_soporte'], 'errores');

    expect(Ticket::count())->toBe(0);
});

test('al resolverla se cierra sola, sin correo al jefe ni encuesta', function () {
    Mail::fake();
    $t = registrarActividadRelevante();

    $this->postJson("/api/v1/helpdesk/tickets/{$t->id}/resolver", ['solucion' => 'Quedó el respaldo en el almacenamiento de red.', 'tipo_soporte' => 'soporte_software'])
        ->assertOk()->assertJsonPath('datos.estado', 'cerrado');

    $t->refresh();
    expect($t->fecha_cierre)->not->toBeNull()
        ->and($t->historial()->reorder('id', 'desc')->value('detalle'))->toBe('Se cerró sola: una actividad relevante no espera confirmación.')
        ->and(EncuestaSatisfaccion::count())->toBe(0);
    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

test('no se pide información, no se escala, no cambia de categoría ni tiene constancia; quien la tiene la anula', function () {
    $t = registrarActividadRelevante();
    $base = "/api/v1/helpdesk/tickets/{$t->id}";

    $this->postJson("{$base}/pedir-informacion", ['pregunta' => '¿Qué buzones?'])->assertUnprocessable()
        ->assertJsonPath('mensaje', "{$t->codigo_ticket} es una actividad relevante: no espera la respuesta de un usuario: escriba en la conversación lo que necesite.");
    $this->postJson("{$base}/escalar", ['nivel' => 2, 'motivo' => 'Es de redes'])->assertUnprocessable();
    $this->postJson("{$base}/cambiar-categoria", ['categoria_id' => CategoriaTicket::value('id'), 'motivo' => 'Es de software'])->assertUnprocessable();
    $this->get("{$base}/constancia")->assertForbidden();

    // Otro técnico no la anula; quien la tiene, sí, aunque ya esté en proceso.
    $this->actingAs($this->otroTecnico, 'sanctum')->postJson("{$base}/anular", ['motivo' => 'Duplicada'])->assertForbidden();
    $this->actingAs($this->tecnico, 'sanctum')->postJson("{$base}/anular", ['motivo' => 'La registré dos veces'])
        ->assertOk()->assertJsonPath('datos.estado', 'anulado');
});

test('el jefe no se la registra a sí mismo, y sin jefe en la estructura no se registra', function () {
    $this->actingAs($this->jefe, 'sanctum')->postJson(URL_ACTIVIDAD_RELEVANTE, datosDeActividadRelevante())
        ->assertUnprocessable()->assertJsonPath('mensaje', 'Usted es quien pide las actividades relevantes: la registra el técnico que la realiza.');

    $this->contratoJefe->delete();
    $this->actingAs($this->tecnico, 'sanctum')->postJson(URL_ACTIVIDAD_RELEVANTE, datosDeActividadRelevante())
        ->assertUnprocessable()->assertJsonPath('mensaje', fn (string $m) => str_starts_with($m, 'La Unidad de TIC no tiene jefe en la estructura orgánica'));

    expect(Ticket::count())->toBe(0);
});

test('solo quien atiende tickets la registra', function () {
    $this->actingAs($this->usuarioComun, 'sanctum')->postJson(URL_ACTIVIDAD_RELEVANTE, datosDeActividadRelevante())->assertForbidden();
});

test('el catálogo dice quién la pide; al jefe, que es él; al Portal, nada', function () {
    $this->getJson('/api/v1/helpdesk/tickets/catalogos')->assertOk()
        ->assertJsonPath('datos.jefe_tic', ['nombre' => 'Mariana Estupiñán', 'es_usted' => false]);
    $this->actingAs($this->jefe, 'sanctum')->getJson('/api/v1/helpdesk/tickets/catalogos')->assertOk()
        ->assertJsonPath('datos.jefe_tic.es_usted', true);
    $this->actingAs($this->usuarioComun, 'sanctum')->getJson('/api/v1/helpdesk/tickets/catalogos')->assertOk()
        ->assertJsonMissingPath('datos.jefe_tic');
});

test('no entra en los indicadores de la mesa ni en «Mis tickets» del jefe; la bandeja la filtra por tipo', function () {
    $actividad = registrarActividadRelevante(['realizada' => true, 'realizada_en' => '2026-10-15', 'solucion' => 'Quedó el respaldo en el almacenamiento de red.', 'tipo_soporte' => 'soporte_software']);
    $ticket = Ticket::create([
        'codigo_ticket' => 'TIC-2026-00900', 'solicitante_id' => $this->servidorComun->id, 'tipo_ticket' => 'atencion',
        'categoria_id' => CategoriaTicket::value('id'), 'estado' => EstadoTicket::CERRADO, 'asunto' => 'No imprime', 'descripcion' => 'La impresora no responde.',
        'tecnico_id' => $this->tecnico->id, 'resuelto_por' => $this->tecnico->id, 'resuelto_en' => now()->subDay(), 'solucion' => 'Se reinstaló el controlador.',
    ]);

    $reporte = app(ReporteTicketsService::class)->generar(now()->startOfMonth(), now());
    expect($reporte['totales']['resueltos'])->toBe(1)
        ->and($reporte['totales']['recibidos_validos'])->toBe(1)
        ->and(app(MetricasTickets::class)->delPeriodo(Ticket::query(), now()->startOfMonth(), now())['resueltos'])->toBe(1);

    $this->actingAs($this->jefe, 'sanctum');
    expect($this->getJson('/api/v1/helpdesk/tickets?propios=1')->assertOk()->json('datos'))->toBe([])
        ->and(collect($this->getJson('/api/v1/helpdesk/tickets?tipo=actividad_relevante')->json('datos'))->pluck('id')->all())->toBe([$actividad->id])
        ->and(collect($this->getJson('/api/v1/helpdesk/tickets?tipo=atencion')->json('datos'))->pluck('id')->all())->toBe([$ticket->id]);
    $this->getJson('/api/v1/helpdesk/tickets?tipo=otra')->assertUnprocessable()->assertJsonValidationErrors(['tipo'], 'errores');
});

test('las dos migraciones se revierten y se vuelven a aplicar', function () {
    $sinMedio = require database_path(MIGRACION_ACTIVIDADES_SIN_MEDIO);
    $actividades = require database_path(MIGRACION_ACTIVIDADES_RELEVANTES);

    // Una actividad ya registrada queda «de palabra» al volver la columna, y
    // sigue valiendo cuando la columna se va otra vez.
    $antes = registrarActividadRelevante();
    $sinMedio->down();
    expect(DB::table('tickets')->where('id', $antes->id)->value('medio_pedido'))->toBe('verbal');
    $sinMedio->up();
    expect(Ticket::find($antes->id)?->pedido_en?->toDateString())->toBe('2026-10-15');

    // La cadena entera, sin actividades: la 2027_01_23 no se vuelve a aplicar
    // sobre actividades que perdieron cómo se pidieron.
    DB::table('tickets')->where('id', $antes->id)->delete();
    $sinMedio->down();
    $actividades->down();
    expect(Schema::hasColumns('tickets', ['referencia_pedido', 'pedido_en']))->toBeFalse();

    $actividades->up();
    $sinMedio->up();
    expect(Schema::hasColumns('tickets', ['referencia_pedido', 'pedido_en']))->toBeTrue()
        ->and(Schema::hasColumn('tickets', 'medio_pedido'))->toBeFalse();
    registrarActividadRelevante();
});
