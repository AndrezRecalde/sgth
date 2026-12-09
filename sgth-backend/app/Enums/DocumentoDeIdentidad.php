<?php

namespace App\Enums;

/**
 * Los dos documentos que el servidor entrega desde el Portal
 * (docs/diseno-actualizacion-documentos-identidad.md). Los valores son los
 * mismos `tipo_documento` del expediente, así que lo validado entra a
 * `documentos_servidor` sin traducir nada.
 */
enum DocumentoDeIdentidad: string
{
    case CEDULA   = 'cedula_identidad';
    case PAPELETA = 'papeleta_votacion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::CEDULA   => 'Cédula de identidad',
            self::PAPELETA => 'Papeleta de votación',
        };
    }

    /** Para los mensajes: «Ya tiene una cédula por validar». */
    public function enMinuscula(): string
    {
        return match ($this) {
            self::CEDULA   => 'cédula',
            self::PAPELETA => 'papeleta de votación',
        };
    }

    /**
     * El tamaño mínimo de la foto, en píxeles del lado largo (regla 12; T7).
     * La cédula recortada tiene el ancho de la tarjeta; la papeleta puede
     * venir vertical u horizontal, y su texto es más chico.
     */
    public function ladoLargoMinimo(): int
    {
        return match ($this) {
            self::CEDULA   => 1000,
            self::PAPELETA => 1200,
        };
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(fn (self $d) => $d->value, self::cases());
    }
}
