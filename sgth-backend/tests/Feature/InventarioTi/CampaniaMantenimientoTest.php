<?php

use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\InventarioTi\Ubicacion;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| El plan de mantenimiento preventivo por campaña (docs/diseno-subsistema-tic.md,
| fase 5.1): un lugar, uno o varios técnicos, un período y los equipos, con su
| avance. Cada equipo hecho es un mantenimiento preventivo en su ficha; si se
| anula desde la ficha, vuelve a pendiente. Desde el 2026-12-12 el técnico ve y
| marca solo las campañas que tiene asignadas.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    BienInformatico::unguard();
    $this->seed(RolPermisoSeeder::class);
    $this->travelTo(now()->setDate(2026, 10, 14)->setTime(9, 0));

    $this->tecnico = User::factory()->create(['primer_login' => false]);
    $this->tecnico->assignRole('tecnico-dtic');
    // Lleva el control del inventario: desde el 2026-12-12 el rol no lo trae
    // y TI se lo da desde Usuarios.
    $this->tecnico->givePermissionTo('gestionar-inventario-ti');
    $this->otroTecnico = User::factory()->create(['primer_login' => false]);
    $this->otroTecnico->assignRole('tecnico-dtic');
    $this->auditor = User::factory()->create(['primer_login' => false]);
    $this->auditor->assignRole('auditor');

    $this->piso3 = Ubicacion::where('sede', 'Edificio Central')->where('piso', 'Piso 3')->sole();
    $this->sanMateo = Ubicacion::where('sede', 'San Mateo')->sole();
    $this->tipoPreventivo = TipoBien::create(['nombre' => 'Computador']);
    $this->marcaPreventivo = Marca::create(['nombre' => 'Dell']);
    $this->actingAs($this->tecnico, 'sanctum');
});

function equipoDePreventivo(array $atributos = []): BienInformatico
{
    static $n = 9700;
    $n++;

    return BienInformatico::create(array_merge([
        'codigo_qr' => "{$n}-QR", 'codigo_institucional' => (string) $n,
        'tipo_bien_id' => test()->tipoPreventivo->id, 'marca_id' => test()->marcaPreventivo->id,
        'estado_operativo' => 'disponible', 'condicion_fisica' => 'bueno', 'ubicacion_id' => test()->piso3->id,
    ], $atributos));
}

function crearCampania(array $datos = []): int
{
    return test()->postJson('/api/v1/inventario/campanias', [
        'nombre' => 'Preventivo piso 3, octubre', 'descripcion' => 'Limpieza interna y actualización del sistema',
        'ubicacion_id' => test()->piso3->id, 'tecnicos' => [test()->tecnico->id],
        'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-23', ...$datos,
    ])->assertCreated()->json('datos.id');
}

function campania(int $id): array
{
    return test()->getJson("/api/v1/inventario/campanias/{$id}")->assertOk()->json('datos');
}

function itemDe(array $campania, BienInformatico $bien): int
{
    return collect($campania['filas'])->firstWhere('bien_id', $bien->id)['item_id'];
}

test('la planifica quien gestiona el inventario; el auditor la consulta', function () {
    $id = crearCampania();

    $this->actingAs($this->auditor, 'sanctum');
    $this->getJson('/api/v1/inventario/campanias')->assertOk()->assertJsonPath('datos.0.id', $id);
    $this->getJson("/api/v1/inventario/campanias/{$id}")->assertOk();
    $this->postJson('/api/v1/inventario/campanias', [])->assertForbidden();
    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [1], 'fecha' => '2026-10-14'])->assertForbidden();
    $this->postJson("/api/v1/inventario/campanias/{$id}/cerrar")->assertForbidden();
});

test('el técnico es alguien que registra mantenimientos, y el fin no va antes del inicio', function () {
    $this->postJson('/api/v1/inventario/campanias', [
        'nombre' => 'Mal armada', 'descripcion' => 'Limpieza interna', 'ubicacion_id' => $this->piso3->id,
        'tecnicos' => [$this->tecnico->id, $this->auditor->id], 'fecha_inicio' => '2026-10-20', 'fecha_fin' => '2026-10-19',
    ])->assertStatus(422)->assertJsonValidationErrors(['tecnicos', 'fecha_fin'], 'errores');
});

test('al crearla entran los equipos principales en servicio del lugar', function () {
    $pc = equipoDePreventivo();
    $impresora = equipoDePreventivo();
    equipoDePreventivo(['bien_padre_id' => $pc->id]); // monitor: va con su equipo
    equipoDePreventivo(['estado_operativo' => 'dado_de_baja']);
    equipoDePreventivo(['ubicacion_id' => $this->sanMateo->id]);

    $c = campania(crearCampania());

    expect(collect($c['filas'])->pluck('bien_id')->sort()->values()->all())->toBe([$pc->id, $impresora->id])
        ->and($c['resumen'])->toMatchArray(['total' => 2, 'pendientes' => 2, 'hechos' => 0])
        ->and($c['situacion'])->toBe('en_curso')
        ->and($c['tecnicos'])->toBe([['id' => $this->tecnico->id, 'nombre' => $this->tecnico->nombre_completo]]);
});

test('con una dirección entran también los equipos de sus subunidades; una subunidad suelta no se elige', function () {
    Servidor::unguard();
    $gadpe = unidadDePrueba(['nombre' => 'GADPE']);
    $tic = unidadDePrueba(['nombre' => 'Gestión de TIC', 'nivel' => 2, 'unidad_padre_id' => $gadpe->id]);
    $soporte = unidadDePrueba(['nombre' => 'Soporte Técnico', 'nivel' => 3, 'unidad_padre_id' => $tic->id]);
    $obras = unidadDePrueba(['nombre' => 'Dirección de Obras', 'nivel' => 2, 'unidad_padre_id' => $gadpe->id]);
    $ana = Servidor::create(['cedula' => '0805555551', 'nombre' => 'Ana', 'apellido' => 'Quiñónez', 'unidad_administrativa_id' => $soporte->id, 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);

    $deAna = equipoDePreventivo(['unidad_administrativa_id' => $obras->id]);
    $this->postJson('/api/v1/inventario/asignaciones', ['bien_informatico_id' => $deAna->id, 'servidor_id' => $ana->id, 'fecha_asignacion' => now()->toDateString()])->assertCreated();
    $bodegaSoporte = equipoDePreventivo(['unidad_administrativa_id' => $soporte->id]);
    $deTic = equipoDePreventivo(['unidad_administrativa_id' => $tic->id]);
    equipoDePreventivo(['unidad_administrativa_id' => $obras->id]);

    $c = campania(crearCampania(['unidad_administrativa_id' => $tic->id]));
    expect(collect($c['filas'])->pluck('bien_id')->sort()->values()->all())->toBe(collect([$deAna->id, $bodegaSoporte->id, $deTic->id])->sort()->values()->all());

    foreach ([$soporte->id, $gadpe->id] as $unidad) {
        $this->postJson('/api/v1/inventario/campanias', [
            'nombre' => 'Preventivo', 'ubicacion_id' => $this->piso3->id, 'tecnicos' => [$this->tecnico->id],
            'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-23', 'unidad_administrativa_id' => $unidad,
        ])->assertStatus(422)->assertJsonPath('errores.unidad_administrativa_id.0', 'Elija una dirección: incluye sus subunidades.');
    }
});

test('marcar como hecho registra el preventivo en la ficha; anulado desde la ficha, vuelve a pendiente', function () {
    $pc = equipoDePreventivo();
    $impresora = equipoDePreventivo();
    $id = crearCampania();
    $c = campania($id);

    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", [
        'items' => [itemDe($c, $pc), itemDe($c, $impresora)], 'fecha' => '2026-10-13',
        'tecnico_id' => $this->otroTecnico->id, 'observacion' => 'Se cambió la pasta térmica',
    ])->assertOk()->assertJsonPath('datos.hechos', 2);

    $m = MantenimientoBien::where('bien_informatico_id', $pc->id)->sole();
    expect($m->tipo_mantenimiento->value)->toBe('preventivo')
        ->and($m->realizado_por)->toBe(MantenimientoBien::POR_TIC)
        ->and($m->tecnico_id)->toBe($this->otroTecnico->id)
        ->and($m->fecha_mantenimiento->toDateString())->toBe('2026-10-13')
        ->and($m->descripcion)->toBe('Campaña «Preventivo piso 3, octubre»: Limpieza interna y actualización del sistema. Se cambió la pasta térmica');
    $this->getJson('/api/v1/inventario/campanias')->assertJsonPath('datos.0.hechos', 2)->assertJsonPath('datos.0.total', 2);

    // Otra vez, no: ya tiene su mantenimiento.
    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [itemDe($c, $pc)], 'fecha' => '2026-10-14'])->assertStatus(422);

    $this->postJson("/api/v1/inventario/mantenimientos/{$m->id}/anular", ['motivo' => 'Se registró en el equipo equivocado'])->assertOk();
    $fila = collect(campania($id)['filas'])->firstWhere('bien_id', $pc->id);
    expect($fila)->toMatchArray(['estado' => 'pendiente', 'anulado' => true, 'mantenimiento_id' => null]);
    $this->getJson('/api/v1/inventario/campanias')->assertJsonPath('datos.0.hechos', 1);

    // Y se puede volver a marcar, sin técnico: el de la campaña.
    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [itemDe($c, $pc)], 'fecha' => '2026-10-14'])->assertOk();
    expect(MantenimientoBien::where('bien_informatico_id', $pc->id)->whereNull('anulado_en')->sole()->tecnico_id)->toBe($this->tecnico->id);
});

test('la fecha va desde el inicio de la campaña y hasta hoy', function () {
    equipoDePreventivo();
    $id = crearCampania();
    $item = campania($id)['filas'][0]['item_id'];

    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [$item], 'fecha' => '2026-10-11'])->assertStatus(422);
    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [$item], 'fecha' => '2026-10-15'])
        ->assertStatus(422)->assertJsonValidationErrors('fecha', 'errores');
});

test('un equipo con la baja en trámite no entra a la campaña ni se le agrega', function () {
    // El 001774, con su baja propuesta, entraba al preventivo (D3 del plan de
    // correcciones de Tecnologías). Una baja rechazada ya no cuenta.
    $pc = equipoDePreventivo();
    $propuesta = equipoDePreventivo();
    $rechazada = equipoDePreventivo();
    $baja = fn (BienInformatico $b, string $estado) => \App\Models\InventarioTi\BajaBien::create([
        'bien_informatico_id' => $b->id, 'estado' => $estado, 'motivo' => 'obsolescencia',
        'diagnostico' => 'No enciende y la placa ya no se consigue.', 'fecha_informe' => '2026-10-10', 'informado_por' => $this->tecnico->id,
    ]);
    $baja($propuesta, 'propuesta');
    $baja($rechazada, 'rechazada');

    $id = crearCampania();
    expect(collect(campania($id)['filas'])->pluck('bien_id')->sort()->values()->all())->toBe([$pc->id, $rechazada->id]);

    $this->postJson("/api/v1/inventario/campanias/{$id}/equipos", ['bienes' => [$propuesta->id]])->assertStatus(422)
        ->assertJsonPath('mensaje', "Tienen una baja en trámite: {$propuesta->codigo_institucional}. No se les hace preventivo.");
});

test('omitir con motivo, agregar de otro lugar y quitar lo no atendido', function () {
    $pc = equipoDePreventivo();
    $prestado = equipoDePreventivo();
    $id = crearCampania();
    $c = campania($id);

    $this->postJson("/api/v1/inventario/campanias/{$id}/omitir", ['items' => [itemDe($c, $prestado)], 'motivo' => 'El servidor estaba de vacaciones'])->assertOk();
    expect(collect(campania($id)['filas'])->firstWhere('bien_id', $prestado->id))
        ->toMatchArray(['estado' => 'omitido', 'motivo_omision' => 'El servidor estaba de vacaciones']);
    // El omitido se puede hacer después.
    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [itemDe($c, $prestado)], 'fecha' => '2026-10-14'])->assertOk();

    $deSanMateo = equipoDePreventivo(['ubicacion_id' => $this->sanMateo->id]);
    $monitor = equipoDePreventivo(['bien_padre_id' => $pc->id]);
    $this->postJson("/api/v1/inventario/campanias/{$id}/equipos", ['bienes' => [$deSanMateo->id]])->assertOk()->assertJsonPath('datos.agregados', 1);
    $this->postJson("/api/v1/inventario/campanias/{$id}/equipos", ['bienes' => [$deSanMateo->id]])->assertJsonPath('datos.agregados', 0);
    $this->postJson("/api/v1/inventario/campanias/{$id}/equipos", ['bienes' => [$monitor->id]])->assertStatus(422);

    $this->deleteJson("/api/v1/inventario/campanias/{$id}/equipos/" . itemDe($c, $prestado))->assertStatus(422);
    $this->deleteJson("/api/v1/inventario/campanias/{$id}/equipos/" . itemDe($c, $pc))->assertOk();
    expect(campania($id)['resumen'])->toMatchArray(['total' => 2, 'hechos' => 1, 'pendientes' => 1]);
});

test('programada, atrasada y cerrada; cerrada, lo pendiente queda como no realizado y ya no cambia', function () {
    $pc = equipoDePreventivo();
    $programada = crearCampania(['fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-11-06']);
    $atrasada = crearCampania(['fecha_inicio' => '2026-10-01', 'fecha_fin' => '2026-10-09']);
    expect(campania($programada)['situacion'])->toBe('programada')
        ->and(campania($atrasada)['situacion'])->toBe('atrasada');

    $this->postJson("/api/v1/inventario/campanias/{$atrasada}/cerrar")->assertOk()->assertJsonPath('datos.situacion', 'cerrada');
    $c = campania($atrasada);
    expect($c['filas'][0]['estado'])->toBe('no_realizado')
        ->and($c['resumen'])->toMatchArray(['no_realizados' => 1, 'pendientes' => 0]);

    $this->postJson("/api/v1/inventario/campanias/{$atrasada}/realizar", ['items' => [itemDe($c, $pc)], 'fecha' => '2026-10-14'])->assertStatus(422);
    $this->putJson("/api/v1/inventario/campanias/{$atrasada}", [
        'nombre' => 'Otra', 'descripcion' => 'Limpieza interna', 'tecnicos' => [$this->tecnico->id],
        'fecha_inicio' => '2026-10-01', 'fecha_fin' => '2026-10-30',
    ])->assertStatus(422);
});

// ── La campaña del proveedor (5.1b) ───────────────────────────────────────

function contratoDePreventivo(array $atributos = []): ContratoVigencia
{
    return ContratoVigencia::create(array_merge([
        'proceso' => 'SIE-GADPE-018-2021', 'proveedor' => 'Compusoft S.A.', 'fecha_inicio' => '2021-11-01', 'fecha_fin' => '2026-11-13',
    ], $atributos));
}

function crearCampaniaDelProveedor(ContratoVigencia $contrato, array $datos = []): \Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/inventario/campanias', [
        'nombre' => 'Preventivo de la vigencia, noviembre', 'descripcion' => 'Limpieza y revisión según el cronograma del contrato',
        'realizado_por' => 'proveedor', 'contrato_vigencia_id' => $contrato->id,
        'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-23', ...$datos,
    ]);
}

test('la del proveedor pide su contrato, no exige técnico ni lugar y recorre todo el contrato', function () {
    $contrato = contratoDePreventivo();
    $piso3 = equipoDePreventivo(['contrato_vigencia_id' => $contrato->id]);
    $sanMateo = equipoDePreventivo(['contrato_vigencia_id' => $contrato->id, 'ubicacion_id' => $this->sanMateo->id]);
    equipoDePreventivo(); // sin contrato
    equipoDePreventivo(['contrato_vigencia_id' => contratoDePreventivo(['proceso' => 'SIE-OTRO-2022'])->id]);

    $this->postJson('/api/v1/inventario/campanias', [
        'nombre' => 'Sin contrato', 'descripcion' => 'Limpieza interna', 'realizado_por' => 'proveedor',
        'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-23',
    ])->assertStatus(422)->assertJsonValidationErrors('contrato_vigencia_id', 'errores');

    $id = crearCampaniaDelProveedor($contrato)->assertCreated()->json('datos.id');
    $c = campania($id);
    expect($c)->toMatchArray([
        'realizado_por' => 'proveedor', 'contrato' => 'SIE-GADPE-018-2021', 'proveedor' => 'Compusoft S.A.',
        'tecnicos' => [], 'ubicacion_id' => null, 'contrato_fin' => '2026-11-13',
    ])
        ->and(collect($c['filas'])->pluck('bien_id')->sort()->values()->all())->toBe([$piso3->id, $sanMateo->id]);

    // Con lugar, solo los del contrato en ese lugar.
    $soloPiso3 = campania(crearCampaniaDelProveedor($contrato, ['ubicacion_id' => $this->piso3->id])->assertCreated()->json('datos.id'));
    expect(collect($soloPiso3['filas'])->pluck('bien_id')->all())->toBe([$piso3->id]);
});

test('la de TIC sigue pidiendo técnico y lugar, y no lleva contrato', function () {
    $this->postJson('/api/v1/inventario/campanias', [
        'nombre' => 'Sin técnico', 'descripcion' => 'Limpieza interna', 'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-23',
        'contrato_vigencia_id' => contratoDePreventivo()->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['tecnicos', 'ubicacion_id', 'contrato_vigencia_id'], 'errores');

    expect(campania(crearCampania()))->toMatchArray(['realizado_por' => 'tic', 'contrato_id' => null]);
});

test('hecho por el proveedor: mantenimiento del proveedor, sin técnico y contado contra su contrato', function () {
    $contrato = contratoDePreventivo();
    $pc = equipoDePreventivo(['contrato_vigencia_id' => $contrato->id]);
    $id = crearCampaniaDelProveedor($contrato, ['tecnicos' => [$this->tecnico->id]])->assertCreated()->json('datos.id');
    $c = campania($id);
    expect(array_column($c['tecnicos'], 'id'))->toBe([$this->tecnico->id]); // acompaña, pero no lo hace él

    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", [
        'items' => [itemDe($c, $pc)], 'fecha' => '2026-10-13', 'tecnico_id' => $this->otroTecnico->id,
    ])->assertOk();

    $m = MantenimientoBien::where('bien_informatico_id', $pc->id)->sole();
    expect($m->realizado_por)->toBe(MantenimientoBien::POR_PROVEEDOR)
        ->and($m->contrato_vigencia_id)->toBe($contrato->id)
        ->and($m->tecnico_id)->toBeNull()
        ->and($m->tipo_mantenimiento->value)->toBe('preventivo');
    expect(collect(campania($id)['filas'])->firstWhere('bien_id', $pc->id))->toMatchArray(['estado' => 'hecho', 'tecnico' => 'Compusoft S.A.']);
    $this->getJson("/api/v1/inventario/mantenimientos?contrato_vigencia_id={$contrato->id}")->assertOk()->assertJsonPath('meta.total', 1);
});

test('al del proveedor solo se agregan equipos de su contrato', function () {
    $contrato = contratoDePreventivo();
    $id = crearCampaniaDelProveedor($contrato, ['ubicacion_id' => $this->sanMateo->id])->assertCreated()->json('datos.id');
    $delContrato = equipoDePreventivo(['contrato_vigencia_id' => $contrato->id]);
    $ajeno = equipoDePreventivo();

    $this->postJson("/api/v1/inventario/campanias/{$id}/equipos", ['bienes' => [$ajeno->id]])->assertStatus(422)
        ->assertJsonPath('mensaje', "No están en el contrato SIE-GADPE-018-2021: {$ajeno->codigo_institucional}.");
    $this->postJson("/api/v1/inventario/campanias/{$id}/equipos", ['bienes' => [$delContrato->id]])->assertOk()->assertJsonPath('datos.agregados', 1);
});

test('lo que el proveedor haga después de que venció el contrato ya no cuenta contra él', function () {
    $vencido = contratoDePreventivo(['proceso' => 'SIE-VENCIDO-2019', 'fecha_fin' => '2026-10-10']);
    crearCampaniaDelProveedor($vencido)->assertStatus(422)
        ->assertJsonPath('mensaje', 'El contrato SIE-VENCIDO-2019 venció el 10/10/2026: una campaña después ya no cuenta contra él.');

    $porVencer = contratoDePreventivo(['proceso' => 'SIE-POR-VENCER', 'fecha_fin' => '2026-10-13']);
    $pc = equipoDePreventivo(['contrato_vigencia_id' => $porVencer->id]);
    $id = crearCampaniaDelProveedor($porVencer)->assertCreated()->json('datos.id');
    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [itemDe(campania($id), $pc)], 'fecha' => '2026-10-14'])
        ->assertStatus(422);
    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [itemDe(campania($id), $pc)], 'fecha' => '2026-10-13'])->assertOk();
});

test('al editar la del proveedor el técnico sigue siendo opcional, y quién la hace no cambia', function () {
    $id = crearCampaniaDelProveedor(contratoDePreventivo())->assertCreated()->json('datos.id');

    $this->putJson("/api/v1/inventario/campanias/{$id}", [
        'nombre' => 'Preventivo de la vigencia, segunda vuelta', 'descripcion' => 'Limpieza y revisión según el cronograma',
        'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-30', 'realizado_por' => 'tic', 'contrato_vigencia_id' => null,
    ])->assertOk()->assertJsonPath('datos.realizado_por', 'proveedor')->assertJsonPath('datos.contrato', 'SIE-GADPE-018-2021');
});

// ── Varios técnicos por campaña (2026-12-12) ──────────────────────────────

function tecnicoDeCampania(): User
{
    $u = User::factory()->create(['primer_login' => false]);
    $u->assignRole('tecnico-dtic');

    return $u;
}

test('con varios técnicos solo ellos la ven y la marcan, cada uno a su nombre; el coordinador y el auditor ven todas', function () {
    $pc = equipoDePreventivo();
    $impresora = equipoDePreventivo();
    $ana = tecnicoDeCampania();
    $ajeno = tecnicoDeCampania();
    $id = crearCampania(['tecnicos' => [$this->otroTecnico->id, $ana->id]]);
    $otra = crearCampania(['nombre' => 'Preventivo del jefe', 'tecnicos' => [$this->tecnico->id]]);
    $c = campania($id);

    $this->actingAs($this->otroTecnico, 'sanctum');
    expect(collect($this->getJson('/api/v1/inventario/campanias')->assertOk()->json('datos'))->pluck('id')->all())->toBe([$id]);
    $this->getJson("/api/v1/inventario/campanias/{$otra}")->assertForbidden()
        ->assertJsonPath('mensaje', 'La campaña «Preventivo del jefe» no le está asignada: la ven y la marcan sus técnicos.');
    $this->postJson("/api/v1/inventario/campanias/{$otra}/realizar", ['items' => [1], 'fecha' => '2026-10-14'])->assertForbidden();
    // A nombre de otro, no: cada uno marca lo suyo.
    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [itemDe($c, $pc)], 'fecha' => '2026-10-13', 'tecnico_id' => $ana->id])
        ->assertStatus(422);
    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [itemDe($c, $pc)], 'fecha' => '2026-10-13'])->assertOk();
    expect(MantenimientoBien::where('bien_informatico_id', $pc->id)->sole()->tecnico_id)->toBe($this->otroTecnico->id);

    // La otra técnica ve los mismos equipos y lo que ya hizo su compañero.
    $this->actingAs($ana, 'sanctum');
    expect(collect(campania($id)['filas'])->firstWhere('bien_id', $pc->id))
        ->toMatchArray(['estado' => 'hecho', 'tecnico' => $this->otroTecnico->nombre_completo]);
    $this->postJson("/api/v1/inventario/campanias/{$id}/omitir", ['items' => [itemDe($c, $impresora)], 'motivo' => 'La impresora estaba en reparación'])->assertOk();

    $this->actingAs($ajeno, 'sanctum');
    $this->getJson('/api/v1/inventario/campanias')->assertOk()->assertJsonCount(0, 'datos');
    $this->getJson("/api/v1/inventario/campanias/{$id}")->assertForbidden();
    $this->postJson("/api/v1/inventario/campanias/{$id}/omitir", ['items' => [itemDe($c, $impresora)], 'motivo' => 'No me toca a mí'])->assertForbidden();

    $coordinador = User::factory()->create(['primer_login' => false]);
    $coordinador->assignRole('coordinador-mesa-ayuda');
    foreach ([$this->auditor, $coordinador] as $quien) {
        $this->actingAs($quien, 'sanctum');
        expect(collect($this->getJson('/api/v1/inventario/campanias')->assertOk()->json('datos'))->pluck('id')->sort()->values()->all())->toBe([$id, $otra]);
        $this->getJson("/api/v1/inventario/campanias/{$id}")->assertOk();
    }
});

test('con varios, el jefe elige quién lo hizo; al editar, los técnicos que salen dejan de verla', function () {
    $pc = equipoDePreventivo();
    $ana = tecnicoDeCampania();
    $id = crearCampania(['tecnicos' => [$this->otroTecnico->id, $ana->id]]);
    $c = campania($id);
    expect(array_column($c['tecnicos'], 'id'))->toBe([$this->otroTecnico->id, $ana->id]);

    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [itemDe($c, $pc)], 'fecha' => '2026-10-13'])
        ->assertStatus(422)->assertJsonPath('mensaje', 'Elija qué técnico lo hizo: la campaña tiene varios.');
    $this->postJson("/api/v1/inventario/campanias/{$id}/realizar", ['items' => [itemDe($c, $pc)], 'fecha' => '2026-10-13', 'tecnico_id' => $ana->id])->assertOk();
    expect(MantenimientoBien::where('bien_informatico_id', $pc->id)->sole()->tecnico_id)->toBe($ana->id);

    $cabecera = ['nombre' => 'Preventivo piso 3, octubre', 'descripcion' => 'Limpieza interna', 'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-10-23'];
    $this->putJson("/api/v1/inventario/campanias/{$id}", [...$cabecera, 'tecnicos' => []])
        ->assertStatus(422)->assertJsonValidationErrors('tecnicos', 'errores');
    $this->putJson("/api/v1/inventario/campanias/{$id}", [...$cabecera, 'tecnicos' => [$ana->id]])
        ->assertOk()->assertJsonPath('datos.tecnicos.0.id', $ana->id)->assertJsonCount(1, 'datos.tecnicos');

    $this->actingAs($this->otroTecnico, 'sanctum');
    $this->getJson("/api/v1/inventario/campanias/{$id}")->assertForbidden();
    $this->getJson('/api/v1/inventario/campanias')->assertJsonCount(0, 'datos');
});

test('la migración pasa el técnico de cada campaña a su lista, y al deshacerse vuelve el primero', function () {
    $ana = tecnicoDeCampania();
    $id = crearCampania(['tecnicos' => [$this->otroTecnico->id, $ana->id]]);
    $migracion = require database_path('migrations/2027_01_21_000000_campanias_con_varios_tecnicos.php');

    $migracion->down();
    expect(Schema::hasTable('campania_tecnicos'))->toBeFalse()
        ->and(DB::table('campanias_mantenimiento')->where('id', $id)->value('tecnico_id'))->toBe($this->otroTecnico->id);

    $migracion->up();
    expect(Schema::hasColumn('campanias_mantenimiento', 'tecnico_id'))->toBeFalse()
        ->and(DB::table('campania_tecnicos')->where('campania_id', $id)->pluck('user_id')->all())->toBe([$this->otroTecnico->id]);
    $this->actingAs($this->otroTecnico, 'sanctum');
    $this->getJson("/api/v1/inventario/campanias/{$id}")->assertOk()->assertJsonPath('datos.tecnicos.0.id', $this->otroTecnico->id);
});
