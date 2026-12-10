<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Una foto con el tamaño suficiente para leerse
 * (docs/diseno-actualizacion-documentos-identidad.md, regla 12; T7).
 *
 * La guía de captura del Portal ya lo revisa antes de enviar; esto lo vuelve
 * a revisar porque el API se puede llamar sin ella. Mide el lado largo: la
 * papeleta puede venir vertical u horizontal. Un PDF no se mide, porque el
 * servidor solo tiene GD, que no abre PDF.
 */
final class LadoLargoMinimo implements ValidationRule
{
    public function __construct(private readonly int $minimo) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! str_starts_with((string) $value->getMimeType(), 'image/')) {
            return;
        }

        $medidas = @getimagesize($value->getRealPath());

        if ($medidas === false) {
            $fail('No se pudo leer la imagen. Tome la foto de nuevo.');

            return;
        }

        $ladoLargo = max($medidas[0], $medidas[1]);

        if ($ladoLargo < $this->minimo) {
            $fail("La foto es muy pequeña para leerse ({$ladoLargo} píxeles; hacen falta {$this->minimo}). Acérquese más al documento.");
        }
    }
}
