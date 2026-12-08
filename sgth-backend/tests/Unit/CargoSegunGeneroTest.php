<?php

/*
| Revisión de los PDF de Acciones de Personal (M3; 2026-12-08): las firmas
| salían con «Prefecto/a Provincial» y «Director/a de Talento Humano» en un
| documento firmado por una persona concreta. El cargo del catálogo se escribe
| al imprimir con el género de quien firma; sin género, queda como está.
*/

use App\Support\CargoSegunGenero;

it('escribe cada forma del catálogo para una mujer', function (string $catalogo, string $femenino) {
    expect(CargoSegunGenero::escribir($catalogo, 'femenino'))->toBe($femenino);
})->with([
    'o/a'               => ['Prefecto/a Provincial', 'Prefecta Provincial'],
    'or/a'              => ['Director/a de Talento Humano', 'Directora de Talento Humano'],
    'e/a'               => ['Jefe/a de Nómina', 'Jefa de Nómina'],
    'consonante + /a'   => ['Concejal/a', 'Concejala'],
    'dos en el mismo'   => ['Asesor/a del Viceprefecto/a', 'Asesora del Viceprefecta'],
]);

it('escribe cada forma del catálogo para un hombre', function (string $catalogo, string $masculino) {
    expect(CargoSegunGenero::escribir($catalogo, 'masculino'))->toBe($masculino);
})->with([
    ['Prefecto/a Provincial', 'Prefecto Provincial'],
    ['Director/a de Talento Humano', 'Director de Talento Humano'],
    ['Jefe/a de Nómina', 'Jefe de Nómina'],
    ['Concejal/a', 'Concejal'],
]);

it('respeta la mayúscula del cargo por omisión', function () {
    expect(CargoSegunGenero::escribir('PREFECTO/A PROVINCIAL', 'femenino'))->toBe('PREFECTA PROVINCIAL')
        ->and(CargoSegunGenero::escribir('DIRECTOR/A DE TALENTO HUMANO', 'femenino'))->toBe('DIRECTORA DE TALENTO HUMANO')
        ->and(CargoSegunGenero::escribir('DIRECTOR/A DE TALENTO HUMANO', 'masculino'))->toBe('DIRECTOR DE TALENTO HUMANO');
});

it('deja el subrogante marcado como está', function () {
    expect(CargoSegunGenero::escribir('Director/a de Talento Humano (S)', 'femenino'))
        ->toBe('Directora de Talento Humano (S)');
});

it('sin género no adivina', function (?string $genero) {
    expect(CargoSegunGenero::escribir('Prefecto/a Provincial', $genero))->toBe('Prefecto/a Provincial');
})->with([null, '', 'otro']);

it('un cargo sin «/a» no cambia', function () {
    expect(CargoSegunGenero::escribir('Analista de Talento Humano 2', 'femenino'))->toBe('Analista de Talento Humano 2')
        ->and(CargoSegunGenero::escribir('Técnico/Analista', 'femenino'))->toBe('Técnico/Analista')
        ->and(CargoSegunGenero::escribir(null, 'femenino'))->toBeNull();
});
