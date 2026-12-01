<?php

namespace Tests\Feature\Expediente;

use App\Enums\EstadoAccionPersonal;
use App\Enums\SubtipoMovimientoPersonal;
use App\Enums\TipoActoDeOrigen;
use App\Enums\TipoMovimientoPersonal;
use App\Enums\TipoNombramiento;
use App\Models\Estructura\Cargo;
use App\Models\Estructura\GrupoOcupacional;
use App\Models\Estructura\PartidaPresupuestaria;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\User;
use App\Services\Expediente\AccionPersonalPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| La acción de personal se imprime en dos hojas: la primera con el acto y las
| firmas, la segunda con la caución, el reemplazo, la posesión y la
| notificación. Con una explicación de nueve líneas salía en tres: la primera
| se desbordaba, «Registro y control» pasaba sola a la segunda y el salto
| forzado mandaba la caución a la tercera (hallazgo T7 de la tercera prueba).
|
| El caso es el peor que se imprime de verdad: la explicación al tope que
| admite el formulario, en las clases que más escriben en la primera hoja. El
| tope se lee del propio request: subirlo sin rehacer la hoja falla aquí y no
| en la impresora. La primera hoja va apretada y «Registro y control» encabeza
| la segunda; si aun así se desborda, el documento se rehace sin el salto
| forzado (`AccionPersonalPdfService::generarContent`).
|
| Hoy es el lunes 12 de octubre de 2026.
*/
beforeEach(function () {
    organigramaDeFirmantesDePrueba();
    Role::firstOrCreate(['name' => 'admin-uath', 'guard_name' => 'sanctum']);
    permisosDeAccionesPersonal();
    $this->travelTo(Carbon::parse('2026-10-12 10:00'));

    $this->user = User::factory()->create();
    $this->user->assignRole('admin-uath');
    $this->actingAs($this->user, 'sanctum');

    $this->unidad = UnidadAdministrativa::create([
        'codigo' => 'DOS-HOJ', 'nombre' => 'Dirección de Planificación y Ordenamiento Territorial', 'nivel' => 2,
    ]);
    $this->otraUnidad = UnidadAdministrativa::create([
        'codigo' => 'DOS-OTR', 'nombre' => 'Dirección de Gestión Ambiental y Riesgos', 'nivel' => 2,
    ]);
    $this->partida = PartidaPresupuestaria::create([
        'codigo' => '510105', 'descripcion' => 'Remuneraciones unificadas',
        'grupo_gasto' => 'Gastos en Personal', 'activo' => true, 'disponible' => true,
    ]);

    $grupo = fn (string $codigo, float $rmu) => GrupoOcupacional::create([
        'grado_codigo' => $codigo, 'grado_numerico' => 12, 'grupo' => 'Servidor Público',
        'denominacion_generica' => 'Servidor Público '.$codigo, 'rmu' => $rmu, 'regimen' => 'losep', 'activo' => true,
    ]);
    $puesto = fn (UnidadAdministrativa $u, string $cargo, GrupoOcupacional $g) => Puesto::create([
        'unidad_administrativa_id' => $u->id, 'plazas' => 2, 'activo' => true,
        'cargo_id' => Cargo::firstOrCreate(['nombre' => $cargo])->id,
        'grupo_ocupacional_id' => $g->id, 'partida_presupuestaria_id' => $this->partida->id,
    ]);
    $this->origen = $puesto($this->unidad, 'Analista de Planificación Territorial 2', $grupo('SP7', 1212));
    $this->destino = $puesto($this->otraUnidad, 'Especialista de Gestión Ambiental y Riesgos 3', $grupo('SP9', 1676));

    $this->servidor = Servidor::create([
        'cedula' => '0802345678', 'nombre' => 'María Fernanda', 'segundo_nombre' => 'del Carmen',
        'apellido' => 'Quiñónez', 'segundo_apellido' => 'Valencia Cortez', 'regimen_laboral' => 'losep',
    ]);
    ContratoServidor::create([
        'servidor_id' => $this->servidor->id, 'tipo_nombramiento' => TipoNombramiento::PERMANENTE->value,
        'unidad_administrativa_id' => $this->unidad->id, 'puesto_id' => $this->origen->id,
        'fecha_inicio' => '2016-03-01', 'estado' => 'vigente', 'remuneracion' => 1212,
    ]);

    preg_match('/max:(\d+)/', (new \App\Http\Requests\Expediente\StoreMovimientoPersonalRequest)->rules()['descripcion'], $m);
    $this->tope = (int) ($m[1] ?? 0);
    $relleno = str_repeat('Conforme al informe técnico y a la necesidad institucional de fortalecer la unidad de destino, '
        .'se dispone el movimiento del servidor, que conserva sus derechos y su antigüedad. ', 12);
    $this->explicacion = mb_substr($relleno, 0, $this->tope);

    /** Una acción ya registrada, con su número, la explicación al tope y el acto de origen. */
    $this->accion = fn (array $datos) => MovimientoPersonal::create([
        'servidor_id' => $this->servidor->id, 'estado' => EstadoAccionPersonal::REGISTRADA,
        'codigo_registro' => 'AP-2026-0412', 'fecha_registro' => '2026-10-13', 'fecha_suscripcion' => '2026-10-12',
        'descripcion' => $this->explicacion, 'fecha_efectiva' => '2026-11-01',
        'acto_origen_tipo' => TipoActoDeOrigen::RESOLUCION->value, 'acto_origen_numero' => 'RES-GADPE-UATH-2026-0187',
        'acto_origen_fecha' => '2026-10-09',
        'unidad_origen_id' => $this->unidad->id, 'puesto_origen_id' => $this->origen->id,
        'remuneracion_origen' => 1212, 'partida_origen_id' => $this->partida->id,
        'lugar_trabajo_origen' => 'Edificio matriz, calle Bolívar y 9 de Octubre', 'lugar_trabajo' => 'Edificio matriz, calle Bolívar y 9 de Octubre',
        'resolucion_numero' => 'MEM-GADPE-DGTH-2026-1144-M',
        'firmante_autoridad_nombre' => 'Roberta Silvana Zambrano Ortiz', 'firmante_autoridad_cargo' => 'Prefecta Provincial de Esmeraldas',
        'firmante_th_nombre' => 'Carlos Andrés Mosquera Bone', 'firmante_th_cargo' => 'Director de Gestión de Talento Humano',
        ...$datos,
    ]);

    $this->paginas = function (MovimientoPersonal $m): int {
        $pdf = app(AccionPersonalPdfService::class)->generarContent($m->id)['content'];
        preg_match('#/Type /Pages.*?/Count (\d+)#s', $pdf, $cuenta);

        return (int) ($cuenta[1] ?? 0);
    };
});

test('con la explicación al tope sale en dos hojas', function (string $caso) {
    $cesacion = MovimientoPersonal::create([
        'servidor_id' => $this->servidor->id, 'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::DESTITUCION->value, 'estado' => EstadoAccionPersonal::REGISTRADA,
        'codigo_registro' => 'AP-2025-0099', 'fecha_registro' => '2025-06-30', 'descripcion' => 'Destitución por sumario',
        'fecha_efectiva' => '2025-06-30',
    ]);

    $movimiento = ($this->accion)(match ($caso) {
        'traslado con informe' => [
            'tipo_movimiento' => TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO->value,
            'subtipo_movimiento' => SubtipoMovimientoPersonal::TRASLADO_ADMINISTRATIVO->value,
            'informe_uath_numero' => 'INF-GADPE-DGTH-2026-0311',
            'unidad_destino_id' => $this->otraUnidad->id, 'puesto_destino_id' => $this->destino->id,
            'remuneracion_propuesta' => 1212, 'partida_presupuestaria_id' => $this->partida->id,
            'tipo_nombramiento_propuesto' => TipoNombramiento::PERMANENTE->value,
        ],
        'ascenso con el acta del concurso' => [
            'tipo_movimiento' => TipoMovimientoPersonal::ASCENSO->value,
            'unidad_destino_id' => $this->otraUnidad->id, 'puesto_destino_id' => $this->destino->id,
            'remuneracion_propuesta' => 1676, 'partida_presupuestaria_id' => $this->partida->id,
            'tipo_nombramiento_propuesto' => TipoNombramiento::PROVISIONAL->value,
            'acta_concurso_numero' => 'ACTA-MERITOS-GADPE-2026-014', 'acta_concurso_fecha' => '2026-09-28',
        ],
        'restitución por sentencia' => [
            'tipo_movimiento' => TipoMovimientoPersonal::RESTITUCION->value,
            'movimiento_relacionado_id' => $cesacion->id,
            'unidad_destino_id' => $this->unidad->id, 'puesto_destino_id' => $this->origen->id,
            'remuneracion_propuesta' => 1212, 'partida_presupuestaria_id' => $this->partida->id,
            'tipo_nombramiento_propuesto' => TipoNombramiento::PERMANENTE->value,
            'causa_judicial_numero' => '08281-2025-00123',
            'unidad_judicial' => 'Tribunal Distrital de lo Contencioso Administrativo con sede en Quito',
            'fecha_sentencia' => '2026-08-01', 'fecha_ejecutoria' => '2026-09-01',
            'remuneraciones_dejadas_de_percibir' => 18452.36,
        ],
        'traslado anulado, con el motivo al tope' => [
            'tipo_movimiento' => TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO->value,
            'subtipo_movimiento' => SubtipoMovimientoPersonal::TRASLADO_ADMINISTRATIVO->value,
            'estado' => EstadoAccionPersonal::ANULADA,
            'motivo_anulacion' => mb_substr(str_repeat('El informe técnico citaba un puesto que no corresponde a la unidad de destino. ', 8), 0, 500),
            'informe_uath_numero' => 'INF-GADPE-DGTH-2026-0311',
            'unidad_destino_id' => $this->otraUnidad->id, 'puesto_destino_id' => $this->destino->id,
            'remuneracion_propuesta' => 1212, 'partida_presupuestaria_id' => $this->partida->id,
            'tipo_nombramiento_propuesto' => TipoNombramiento::PERMANENTE->value,
        ],
    });

    expect($this->tope)->toBe(1000)
        ->and(mb_strlen($movimiento->descripcion))->toBe($this->tope)
        ->and(($this->paginas)($movimiento))->toBe(2);
})->with([
    'traslado con informe',
    'ascenso con el acta del concurso',
    'restitución por sentencia',
    'traslado anulado, con el motivo al tope',
]);

test('«Registro y control» encabeza la segunda hoja, y las firmas cierran la primera', function () {
    $movimiento = ($this->accion)([
        'tipo_movimiento' => TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::TRASLADO_ADMINISTRATIVO->value,
        'unidad_destino_id' => $this->otraUnidad->id, 'puesto_destino_id' => $this->destino->id,
        'tipo_nombramiento_propuesto' => TipoNombramiento::PERMANENTE->value,
    ]);

    ['vista' => $vista, 'datos' => $datos] = app(AccionPersonalPdfService::class)->documento($movimiento->id);
    $html = view($vista, $datos)->render();

    $salto = strpos($html, '<div class="page-break"></div>');

    expect($salto)->not->toBeFalse()
        ->and(strpos($html, 'Registro y control'))->toBeGreaterThan($salto)
        ->and(strrpos(substr($html, 0, $salto), 'Roberta Silvana Zambrano Ortiz'))->not->toBeFalse();
});
