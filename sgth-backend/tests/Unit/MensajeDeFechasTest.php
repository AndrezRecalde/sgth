<?php

/*
| Hallazgo H8: los mensajes decían la regla y no el caso. Siete guardas del
| expediente comprobaban lo mismo —un fin anterior al inicio— con tres frases
| distintas, y ninguna decía qué fechas se habían puesto.
*/

use App\Support\MensajeDeFechas;
use Carbon\Carbon;

it('dice las dos fechas que se pusieron, no la regla', function () {
    $mensaje = MensajeDeFechas::finAntesDelInicio(
        'el período',
        Carbon::parse('2027-02-01'),
        Carbon::parse('2027-01-15'),
    );

    expect($mensaje)->toContain('01/02/2027')
        ->and($mensaje)->toContain('15/01/2027')
        ->and($mensaje)->toContain('el período')
        // La regla puede quedar dicha, pero no en lugar del caso.
        ->and($mensaje)->not->toContain('termina después de empezar');
});

it('cuando las dos fechas son el mismo día lo dice así, no «al revés»', function () {
    $mensaje = MensajeDeFechas::finAntesDelInicio(
        'el período',
        Carbon::parse('2027-02-01'),
        Carbon::parse('2027-02-01'),
    );

    expect($mensaje)->toContain('el mismo día')
        ->and($mensaje)->toContain('01/02/2027')
        ->and($mensaje)->not->toContain('al revés');
});

it('empieza la frase en mayúscula aunque lo fechado venga en minúsculas', function () {
    $mensaje = MensajeDeFechas::finAntesDelInicio(
        'las vacaciones',
        Carbon::parse('2027-02-01'),
        Carbon::parse('2027-02-01'),
    );

    expect($mensaje)->toStartWith('Las vacaciones');
});

it('cuenta el tiempo transcurrido en palabras, con dos partes', function () {
    expect(MensajeDeFechas::tiempoTranscurrido(Carbon::parse('2026-03-02'), Carbon::parse('2027-03-01')))
        ->toContain('11 meses')
        ->and(MensajeDeFechas::tiempoTranscurrido(Carbon::parse('2024-01-01'), Carbon::parse('2027-01-01')))
        ->toContain('3 años');
});

it('no dice «0 segundos» cuando no ha pasado un día', function () {
    expect(MensajeDeFechas::tiempoTranscurrido(Carbon::parse('2027-03-01'), Carbon::parse('2027-03-01')))
        ->toBe('menos de un día');
});

it('cuenta igual sin importar el orden en que se le dan las fechas', function () {
    $adelante = MensajeDeFechas::tiempoTranscurrido(Carbon::parse('2026-03-02'), Carbon::parse('2027-03-01'));
    $atras = MensajeDeFechas::tiempoTranscurrido(Carbon::parse('2027-03-01'), Carbon::parse('2026-03-02'));

    expect($atras)->toBe($adelante)
        // En absoluto: sin «hace» ni «dentro de», que es lo que pondría el
        // valor por defecto de Carbon y no cabe en estas frases.
        ->and($adelante)->not->toContain('hace')
        ->and($adelante)->not->toContain('dentro de');
});
