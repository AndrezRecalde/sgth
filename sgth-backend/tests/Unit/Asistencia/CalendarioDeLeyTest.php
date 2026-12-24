<?php

/*
| El día en que se descansa cada feriado (docs/diseno-feriados.md, sección 3):
| Registro Oficial, Suplemento 906, 20-12-2016. El calendario de 2027 lo aprobó
| Talento Humano el 24-12-2026; los demás años salen de aplicar la norma.
*/

use App\Enums\TipoDiaNoLaborable;
use App\Enums\TrasladoFeriado;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Services\Asistencia\Feriados\CalendarioDeLey;
use App\Services\Asistencia\Feriados\DiaDeDescanso;

beforeEach(function () {
    $ley = TrasladoFeriado::LEY;
    $finDeSemana = TrasladoFeriado::SOLO_FIN_DE_SEMANA;
    $feriado = fn (array $cuando, string $nombre, TrasladoFeriado $traslado, bool $nacional = true) => new FeriadoInstitucional([
        ...$cuando, 'descripcion' => $nombre, 'traslado' => $traslado, 'es_nacional' => $nacional,
    ]);

    $this->catalogo = [
        $feriado(['mes' => 1, 'dia' => 1], 'Año Nuevo', $finDeSemana),
        $feriado(['mes' => 5, 'dia' => 1], 'Trabajo', $ley),
        $feriado(['mes' => 5, 'dia' => 24], 'Pichincha', $ley),
        $feriado(['mes' => 8, 'dia' => 5], 'Esmeraldas', $ley, false),
        $feriado(['mes' => 8, 'dia' => 10], 'Primer Grito', $ley),
        $feriado(['mes' => 10, 'dia' => 9], 'Guayaquil', $ley),
        $feriado(['mes' => 11, 'dia' => 2], 'Difuntos', $ley),
        $feriado(['mes' => 11, 'dia' => 3], 'Cuenca', $ley),
        $feriado(['mes' => 12, 'dia' => 25], 'Navidad', $finDeSemana),
        $feriado(['dias_desde_pascua' => -48], 'Carnaval lunes', TrasladoFeriado::NINGUNO),
        $feriado(['dias_desde_pascua' => -47], 'Carnaval martes', TrasladoFeriado::NINGUNO),
        $feriado(['dias_desde_pascua' => -2], 'Viernes Santo', TrasladoFeriado::NINGUNO),
    ];

    /** @return array<string, string>  el nombre y el día en que se descansa */
    $this->descansos = fn (int $anio): array => collect((new CalendarioDeLey)->dias($this->catalogo, $anio))
        ->mapWithKeys(fn (DiaDeDescanso $d) => [$d->nombre => $d->descanso->toDateString()])
        ->all();
});

it('propone los días de descanso de cada año', function (int $anio, array $esperados) {
    // `toBe` compara también el orden: salen como se descansan.
    expect(($this->descansos)($anio))->toBe($esperados);
})->with([
    '2026' => [2026, [
        'Año Nuevo' => '2026-01-01', 'Carnaval lunes' => '2026-02-16', 'Carnaval martes' => '2026-02-17',
        'Viernes Santo' => '2026-04-03', 'Trabajo' => '2026-05-01', 'Pichincha' => '2026-05-25',
        'Esmeraldas' => '2026-08-07', 'Primer Grito' => '2026-08-10', 'Guayaquil' => '2026-10-09',
        'Difuntos' => '2026-11-02', 'Cuenca' => '2026-11-03', 'Navidad' => '2026-12-25',
    ]],
    '2027, el que aprobó Talento Humano' => [2027, [
        'Año Nuevo' => '2027-01-01', 'Carnaval lunes' => '2027-02-08', 'Carnaval martes' => '2027-02-09',
        'Viernes Santo' => '2027-03-26', 'Trabajo' => '2027-04-30', 'Pichincha' => '2027-05-24',
        'Esmeraldas' => '2027-08-06', 'Primer Grito' => '2027-08-09', 'Guayaquil' => '2027-10-08',
        'Cuenca' => '2027-11-01', 'Difuntos' => '2027-11-02', 'Navidad' => '2027-12-24',
    ]],
    '2028, con el Año Nuevo en el año anterior' => [2028, [
        'Año Nuevo' => '2027-12-31', 'Carnaval lunes' => '2028-02-28', 'Carnaval martes' => '2028-02-29',
        'Viernes Santo' => '2028-04-14', 'Trabajo' => '2028-05-01', 'Pichincha' => '2028-05-26',
        'Esmeraldas' => '2028-08-04', 'Primer Grito' => '2028-08-11', 'Guayaquil' => '2028-10-09',
        'Difuntos' => '2028-11-02', 'Cuenca' => '2028-11-03', 'Navidad' => '2028-12-25',
    ]],
    '2029' => [2029, [
        'Año Nuevo' => '2029-01-01', 'Carnaval lunes' => '2029-02-12', 'Carnaval martes' => '2029-02-13',
        'Viernes Santo' => '2029-03-30', 'Trabajo' => '2029-04-30', 'Pichincha' => '2029-05-25',
        'Esmeraldas' => '2029-08-06', 'Primer Grito' => '2029-08-10', 'Guayaquil' => '2029-10-08',
        'Cuenca' => '2029-11-01', 'Difuntos' => '2029-11-02', 'Navidad' => '2029-12-25',
    ]],
    '2030' => [2030, [
        'Año Nuevo' => '2030-01-01', 'Carnaval lunes' => '2030-03-04', 'Carnaval martes' => '2030-03-05',
        'Viernes Santo' => '2030-04-19', 'Trabajo' => '2030-05-03', 'Pichincha' => '2030-05-24',
        'Esmeraldas' => '2030-08-05', 'Primer Grito' => '2030-08-09', 'Guayaquil' => '2030-10-11',
        'Difuntos' => '2030-11-01', 'Cuenca' => '2030-11-04', 'Navidad' => '2030-12-25',
    ]],
    '2031' => [2031, [
        'Año Nuevo' => '2031-01-01', 'Carnaval lunes' => '2031-02-24', 'Carnaval martes' => '2031-02-25',
        'Viernes Santo' => '2031-04-11', 'Trabajo' => '2031-05-02', 'Pichincha' => '2031-05-23',
        'Esmeraldas' => '2031-08-04', 'Primer Grito' => '2031-08-11', 'Guayaquil' => '2031-10-10',
        'Cuenca' => '2031-11-03', 'Difuntos' => '2031-11-04', 'Navidad' => '2031-12-25',
    ]],
]);

it('dos feriados seguidos siguen la Disposición General Primera', function (int $anio, string $difuntos, string $cuenca) {
    expect(($this->descansos)($anio))->toMatchArray(['Difuntos' => "{$anio}-{$difuntos}", 'Cuenca' => "{$anio}-{$cuenca}"]);
})->with([
    'lunes y martes: no se mueven'                   => [2026, '11-02', '11-03'],
    'martes y miércoles: el miércoles, al lunes'     => [2027, '11-02', '11-01'],
    'miércoles y jueves: el miércoles, al viernes'   => [2033, '11-04', '11-03'],
    'jueves y viernes: no se mueven'                 => [2028, '11-02', '11-03'],
    'viernes y sábado: el sábado, al jueves'         => [2029, '11-02', '11-01'],
    'sábado y domingo: cada uno por la regla general' => [2030, '11-01', '11-04'],
    'domingo y lunes: el domingo, al martes'         => [2031, '11-04', '11-03'],
]);

it('Navidad y Año Nuevo solo se trasladan en fin de semana', function () {
    // Miércoles los dos: se quedan. Domingo los dos, en 2033 y 2034: al lunes.
    expect(($this->descansos)(2030)['Navidad'])->toBe('2030-12-25')
        ->and(($this->descansos)(2031)['Año Nuevo'])->toBe('2031-01-01')
        ->and(($this->descansos)(2033)['Navidad'])->toBe('2033-12-26')
        ->and(($this->descansos)(2034)['Año Nuevo'])->toBe('2034-01-02');
});

it('ningún descanso cae en fin de semana en los próximos treinta años', function () {
    foreach (range(2026, 2056) as $anio) {
        foreach ((new CalendarioDeLey)->dias($this->catalogo, $anio) as $dia) {
            expect($dia->descanso->isWeekend())->toBeFalse("{$dia->nombre} de {$anio}: {$dia->descanso->toDateString()}");
        }
    }
});

it('conserva la fecha original y distingue el feriado local', function () {
    $dias = collect((new CalendarioDeLey)->dias($this->catalogo, 2027))->keyBy('nombre');

    expect($dias['Esmeraldas']->fecha->toDateString())->toBe('2027-08-05')
        ->and($dias['Esmeraldas']->tipo)->toBe(TipoDiaNoLaborable::LOCAL)
        ->and($dias['Primer Grito']->tipo)->toBe(TipoDiaNoLaborable::NACIONAL);
});

it('un 29 de febrero solo existe en los bisiestos', function () {
    $this->catalogo = [new FeriadoInstitucional(['mes' => 2, 'dia' => 29, 'descripcion' => 'Bisiesto', 'traslado' => TrasladoFeriado::NINGUNO, 'es_nacional' => true])];

    expect(($this->descansos)(2027))->toBe([])
        ->and(($this->descansos)(2028))->toBe(['Bisiesto' => '2028-02-29']);
});
