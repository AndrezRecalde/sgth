<?php

use Barryvdh\DomPDF\Facade\Pdf;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Los PDF llevan solo las letras que usan.
 *
 * Con `enable_font_subsetting` apagado en `config/dompdf.php`, cada documento
 * en DejaVu Sans embebía la fuente entera, unos 850 KB aunque tuviera una
 * hoja (hallazgo A6 de la revisión de los PDF de Acciones de Personal,
 * 2026-12-08). Encendido para todo el sistema, una acción de personal pasa de
 * cerca de 1 MB a unos 140 KB, casi todo el logo, y se ve igual.
 */
test('los PDF embeben solo el subconjunto de DejaVu Sans que usan', function () {
    $pdf = Pdf::loadHTML(
        '<html><body style="font-family: DejaVu Sans">'
        .'Acción de personal N.º AP-2026-0001 — «Ingreso» <b>QUIÑÓNEZ AÑAZCO</b>'
        .'</body></html>'
    )->setPaper('a4')->output();

    // Una fuente recortada se nombra con seis mayúsculas y un «+» delante
    // (`SUBAAB+DejaVuSans`); la entera, solo `DejaVuSans`. El diccionario de
    // la fuente no va comprimido, así que se lee en los bytes.
    expect(config('dompdf.options.enable_font_subsetting'))->toBeTrue()
        ->and($pdf)->toMatch('/\/BaseFont \/[A-Z]{6}\+DejaVuSans\b/')
        ->and($pdf)->toMatch('/\/BaseFont \/[A-Z]{6}\+DejaVuSans-Bold\b/')
        ->and($pdf)->not->toMatch('/\/BaseFont \/DejaVuSans\b/')
        ->and(strlen($pdf))->toBeLessThan(100_000);
});
