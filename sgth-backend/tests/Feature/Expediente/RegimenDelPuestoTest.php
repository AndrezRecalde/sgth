<?php

namespace Tests\Feature\Expediente;

use App\Enums\RegimenLaboral;
use App\Enums\TipoNombramiento;
use App\Exceptions\ReglaNegocioException;
use App\Models\Expediente\Servidor;
use App\Services\Expediente\ContratoServidorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| El puesto dice bajo qué marco legal existe en el distributivo y el
| nombramiento bajo cuál se vincula la persona: los dos tienen que coincidir.
|
| No se comparaban en ningún punto del flujo (hallazgo H13). El selector
| ofrecía los puestos de las dos clases y el vínculo quedaba guardado donde
| cayera: un servidor LOSEP en un puesto de obreros y un obrero en uno de la
| LOSEP, con el documento imprimiendo esa misma incoherencia. La regla existía
| escrita en una sola pantalla —el cambio de ocupación del obrero, que filtra
| «del catálogo de obreros»— y en ninguna otra.
*/
beforeEach(function () {
    $this->unidad = unidadDePrueba();
    $this->deLosep = puestoDePrueba($this->unidad, 'Analista de Bodega');
    $this->deObreros = puestoDeObreroDePrueba($this->unidad, 'Chofer');
    $this->deContrato = puestoDeContratoDePrueba($this->unidad, 'Consultor Externo');

    $this->servicio = app(ContratoServidorService::class);
    $this->contador = 0;

    $this->servidor = function (): Servidor {
        $this->contador++;

        return Servidor::create([
            'cedula'   => str_pad((string) (8700000000 + $this->contador), 10, '0', STR_PAD_LEFT),
            'nombre'   => 'Servidor',
            'apellido' => 'Regimen'.$this->contador,
        ]);
    };

    $this->vincular = fn (TipoNombramiento $modalidad, \App\Models\Estructura\Puesto $puesto) => $this->servicio->crear(
        ($this->servidor)()->id,
        [
            'tipo_nombramiento'        => $modalidad->value,
            'unidad_administrativa_id' => $this->unidad->id,
            'puesto_id'                => $puesto->id,
            'fecha_inicio'             => '2026-01-01',
            'fecha_fin'                => $modalidad->exigePlazo() ? '2026-12-31' : null,
            'estado'                   => 'vigente',
            'origen'                   => 'accion_personal',
        ],
    );
});

// ── La regla ────────────────────────────────────────────────────

test('cada modalidad sabe en qué régimen de puesto cabe', function () {
    expect(TipoNombramiento::CODIGO_TRABAJO->regimenDePuesto())->toBe(RegimenLaboral::CODIGO_TRABAJO)
        ->and(TipoNombramiento::PERMANENTE->regimenDePuesto())->toBe(RegimenLaboral::LOSEP)
        ->and(TipoNombramiento::PROVISIONAL->regimenDePuesto())->toBe(RegimenLaboral::LOSEP)
        ->and(TipoNombramiento::ELECCION_POPULAR->regimenDePuesto())->toBe(RegimenLaboral::LOSEP)
        // De contrato, pero no de obrero: su puesto sigue siendo de la LOSEP.
        ->and(TipoNombramiento::SERVICIOS_OCASIONALES->regimenDePuesto())->toBe(RegimenLaboral::LOSEP)
        ->and(TipoNombramiento::SERVICIOS_PROFESIONALES->regimenDePuesto())->toBe(RegimenLaboral::LOSEP);
});

// ── Al crear el vínculo ─────────────────────────────────────────

test('un servidor LOSEP no entra a un puesto del catálogo de obreros', function () {
    expect(fn () => ($this->vincular)(TipoNombramiento::PERMANENTE, $this->deObreros))
        ->toThrow(ReglaNegocioException::class, 'es del catálogo de obreros');
});

test('un obrero no entra a un puesto de la LOSEP', function () {
    expect(fn () => ($this->vincular)(TipoNombramiento::CODIGO_TRABAJO, $this->deLosep))
        ->toThrow(ReglaNegocioException::class, 'se rige por la LOSEP');
});

test('cada uno en el suyo sí', function () {
    $delObrero = ($this->vincular)(TipoNombramiento::CODIGO_TRABAJO, $this->deObreros);
    $delServidor = ($this->vincular)(TipoNombramiento::PERMANENTE, $this->deLosep);

    expect($delObrero->puesto_id)->toBe($this->deObreros->id)
        ->and($delServidor->puesto_id)->toBe($this->deLosep->id);
});

test('el ocasional y el profesional siguen yendo al puesto de contrato', function () {
    $ocasional = ($this->vincular)(TipoNombramiento::SERVICIOS_OCASIONALES, $this->deContrato);

    expect($ocasional->puesto_id)->toBe($this->deContrato->id)
        // Y no a uno de obreros, aunque también sea «de fuera de la carrera».
        // Aquí lo frena antes la regla del tipo —el de obreros es de
        // plantilla—, que es el guarda que ya existía.
        ->and(fn () => ($this->vincular)(TipoNombramiento::SERVICIOS_OCASIONALES, $this->deObreros))
        ->toThrow(ReglaNegocioException::class, 'va en un puesto de contrato');
});

// ── Al mover el vínculo ─────────────────────────────────────────

test('tampoco se mueve un vínculo al puesto del régimen contrario', function () {
    // Es el paso común del traslado, del ascenso, del cambio de ocupación del
    // obrero y de la restitución: todos pasan por aquí.
    expect(fn () => $this->servicio->validarVacante($this->deObreros->id, TipoNombramiento::PERMANENTE->value))
        ->toThrow(ReglaNegocioException::class, 'es del catálogo de obreros')
        ->and(fn () => $this->servicio->validarVacante($this->deLosep->id, TipoNombramiento::CODIGO_TRABAJO->value))
        ->toThrow(ReglaNegocioException::class, 'se rige por la LOSEP');
});

test('quien reemplaza a un ausente entra a su puesto, sea del régimen que sea', function () {
    // El reemplazo va al puesto del titular [TH D13]: ahí manda el puesto que
    // se cubre, no la modalidad de quien lo cubre.
    $this->servicio->validarTipoDePuesto($this->deObreros, TipoNombramiento::SERVICIOS_OCASIONALES, true);

    expect(TipoNombramiento::SERVICIOS_OCASIONALES->admiteRegimenDePuesto(RegimenLaboral::CODIGO_TRABAJO, true))
        ->toBeTrue();
});
