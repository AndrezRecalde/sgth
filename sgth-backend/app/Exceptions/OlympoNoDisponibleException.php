<?php

namespace App\Exceptions;

use PDOException;
use RuntimeException;

/**
 * Olympo, el sistema financiero, no respondió a una consulta.
 *
 * No es un fallo del SGTH ni de quien pregunta: es otro servidor. Se responde
 * 503 (bootstrap/app.php) y la causa queda en el log. Se lanza desde el
 * servicio, y no se deja a la QueryException, porque un fallo al conectar
 * puede llegar como PDOException sin envolver cuando Laravel reintenta la
 * conexión, y sin el nombre de la conexión no se sabría de dónde vino.
 */
final class OlympoNoDisponibleException extends RuntimeException
{
    public function __construct(PDOException $causa)
    {
        parent::__construct('No se pudo consultar el sistema financiero (Olympo). Inténtelo más tarde.', 0, $causa);
    }
}
