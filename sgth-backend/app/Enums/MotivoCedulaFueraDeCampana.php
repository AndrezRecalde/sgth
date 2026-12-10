<?php

namespace App\Enums;

/**
 * Por qué el servidor puede subir su cédula sin que haya una campaña
 * (docs/diseno-actualizacion-documentos-identidad.md, 4.6; D2, decidida el
 * 2026-12-09): la cédula caduca en una fecha distinta para cada persona, así
 * que no espera a que Talento Humano la pida.
 */
enum MotivoCedulaFueraDeCampana: string
{
    /** El expediente no tiene ninguna cédula. */
    case FALTA = 'falta';
    /** La tiene, pero sin fecha de caducidad (la subió Talento Humano antes). */
    case SIN_FECHA = 'sin_fecha';
    case CADUCADA = 'caducada';
    /** Caduca en los próximos 60 días. */
    case POR_CADUCAR = 'por_caducar';

    /** Lo que lee el servidor en el Portal. */
    public function mensaje(): string
    {
        return match ($this) {
            self::FALTA       => 'Su expediente no tiene una copia de su cédula.',
            self::SIN_FECHA   => 'La cédula de su expediente no tiene registrada la fecha de caducidad.',
            self::CADUCADA    => 'La cédula de su expediente ya caducó.',
            self::POR_CADUCAR => 'La cédula de su expediente caduca pronto.',
        };
    }
}
