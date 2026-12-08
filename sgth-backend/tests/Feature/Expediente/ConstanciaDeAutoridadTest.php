<?php

namespace Tests\Feature\Expediente;

use App\Enums\EstadoAccionPersonal;
use App\Enums\InstrumentoActo;
use App\Enums\TipoMovimientoPersonal;
use App\Enums\TipoNombramiento;
use App\Models\Estructura\Cargo;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Services\Expediente\AccionPersonalPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| La constancia de un acto de autoridad electa firmaba en el bloque de quien
| autoriza (observación O5 de Talento Humano).
|
| El pie se había copiado de la acción de personal: «Recursos Humanos» sobre
| la línea, que allí es el bloque de quien autoriza. El cuerpo certificaba un
| registro y el pie parecía autorizar el acto. Ahora hay una sola firma, y
| sobre ella la fórmula que dice qué significa.
|
| Hoy es el lunes 12 de octubre de 2026.
*/
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-10-12 10:00'));

    $unidad = UnidadAdministrativa::create(['codigo' => 'CONST-PREF', 'nombre' => 'Prefectura', 'nivel' => 1]);
    $puesto = Puesto::create([
        'unidad_administrativa_id' => $unidad->id, 'plazas' => 1, 'activo' => true,
        'cargo_id' => Cargo::firstOrCreate(['nombre' => 'Viceprefecto/a Provincial'])->id,
    ]);

    $this->autoridad = Servidor::create([
        'cedula' => '6600000001', 'nombre' => 'Lucía', 'apellido' => 'Cortez', 'regimen_laboral' => 'losep',
    ]);
    ContratoServidor::create([
        'servidor_id' => $this->autoridad->id, 'tipo_nombramiento' => TipoNombramiento::ELECCION_POPULAR->value,
        'unidad_administrativa_id' => $unidad->id, 'puesto_id' => $puesto->id,
        'fecha_inicio' => '2023-05-14', 'fecha_fin' => '2027-05-13', 'estado' => 'vigente',
    ]);

    /** Un acto de la autoridad ya registrado, con su número AU y el firmante de TH sellado. */
    $this->acto = fn (array $datos = []) => MovimientoPersonal::create([
        'servidor_id' => $this->autoridad->id, 'estado' => EstadoAccionPersonal::REGISTRADA,
        'tipo_movimiento' => TipoMovimientoPersonal::LICENCIA_CONSEJO->value, 'subtipo_movimiento' => null,
        'instrumento' => InstrumentoActo::ACTO_AUTORIDAD->value,
        'codigo_registro' => 'AU-2026-0007',
        'descripcion' => 'Licencia concedida por el Consejo Provincial.', 'fecha_efectiva' => '2026-11-02',
        'fecha_suscripcion' => '2026-10-12', 'fecha_registro' => '2026-10-12',
        'firmante_th_nombre' => 'Valencia Rodrigo', 'firmante_th_cargo' => 'DIRECTOR/A DE TALENTO HUMANO',
        'unidad_origen_id' => $unidad->id, 'puesto_origen_id' => $puesto->id,
        ...$datos,
    ]);

    $this->html = function (MovimientoPersonal $m): string {
        ['vista' => $vista, 'datos' => $datos] = app(AccionPersonalPdfService::class)->documento($m->id);

        return preg_replace('/\s+/', ' ', view($vista, $datos)->render());
    };
});

test('la firma certifica el registro y no lleva el rótulo de quien autoriza', function () {
    $html = ($this->html)(($this->acto)(['resolucion_numero' => 'RES-CP-2026-041']));

    expect($html)->toContain(
        'Certifico que el presente acto consta registrado en el expediente de la autoridad, '
            .'con el documento de origen que se indica.'
    )
        ->and($html)->not->toContain('RECURSOS HUMANOS')
        ->and($html)->toContain('<p class="firma-nombre">Valencia Rodrigo</p>')
        ->and($html)->toContain('DIRECTOR/A DE TALENTO HUMANO');
});

test('sin documento de origen no promete uno', function () {
    $html = ($this->html)(($this->acto)(['resolucion_numero' => null]));

    expect($html)->toContain('Certifico que el presente acto consta registrado en el expediente de la autoridad.')
        ->and($html)->not->toContain('con el documento de origen que se indica');
});

test('el inicio del período tiene por origen la credencial del CNE', function () {
    $html = ($this->html)(($this->acto)([
        'tipo_movimiento' => TipoMovimientoPersonal::INICIO_PERIODO->value,
        'credencial_cne_numero' => 'CNE-2023-118', 'credencial_cne_fecha' => '2023-04-20',
        'fecha_fin_propuesta' => '2027-05-13',
    ]));

    expect($html)->toContain('con el documento de origen que se indica');
});

// ── El estilo de casa (revisión de los PDF, 2026-12-08) ─────────

test('lleva el pie de la casa, la fecha de la casa y la etiqueta en el orden del nombre', function () {
    $html = ($this->html)(($this->acto)());

    // El pie llevaba el número, que ya está en el cintillo (A3).
    expect($html)->toContain('<div class="footer"> Dirección:')
        ->and($html)->not->toContain('<div class="footer">AU-2026-0007</div>')
        ->and($html)->toContain('<span class="codigo">N.º AU-2026-0007</span>')
        // La fecha de la casa (M1).
        ->and($html)->toContain('Esmeraldas, 12 de octubre de 2026')
        // El valor empieza por los apellidos (B3).
        ->and($html)->toContain('Apellidos y nombres')
        ->and($html)->not->toContain('Nombres y apellidos')
        // Sin unidad de Talento Humano marcada, el nombre genérico (A2).
        ->and($html)->not->toContain('Dirección de Talento Humano');
});

test('la dignidad se escribe con el género de la autoridad', function () {
    $this->autoridad->update(['genero' => 'femenino']);

    expect(($this->html)(($this->acto)()))->toContain('Viceprefecta Provincial')
        ->not->toContain('Viceprefecto/a Provincial');
});

test('sin el número de la credencial no queda «N.º , del»', function () {
    $html = ($this->html)(($this->acto)([
        'tipo_movimiento' => TipoMovimientoPersonal::INICIO_PERIODO->value,
        'credencial_cne_numero' => null, 'credencial_cne_fecha' => '2023-04-20',
        'fecha_fin_propuesta' => '2027-05-13',
    ]));

    expect($html)->toContain('<td class="label">Credencial del CNE</td><td>del 20/04/2023</td>')
        ->and($html)->not->toContain('N.º ,');
});
