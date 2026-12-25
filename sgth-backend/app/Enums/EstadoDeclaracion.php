<?php

namespace App\Enums;

/**
 * En qué va una declaración frente a la Contraloría. No es una columna: sale
 * del envío que la lleva (docs/diseno-declaraciones-juramentadas.md, 4.4).
 */
enum EstadoDeclaracion: string
{
    /** No va en ningún archivo. */
    case POR_INFORMAR = 'por_informar';
    /** Va en un archivo que todavía no se marca como subido. */
    case EN_ARCHIVO = 'en_archivo';
    /** El archivo que la lleva ya se subió. */
    case INFORMADA = 'informada';
}
