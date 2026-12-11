<?php

namespace App\Mail\Concerns;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Un aviso que sale por la cola y no detiene a quien hizo el trámite
 * (plan de correcciones de Tecnologías, PR 1).
 *
 * Antes se mandaba en el momento: con el servidor de correo lento o caído,
 * asignar o resolver un ticket dejaba la pantalla cargando ~30 s, aunque el
 * paso ya estaba guardado. Ahora se encola después del commit —un paso que se
 * deshace no avisa—, se reintenta al minuto y a los cinco, y si no sale queda
 * en el registro como antes. Sin el worker de la cola no sale nada: está en
 * docs/go-live-checklist.md, «COLAS Y SCHEDULER».
 *
 * Quien lo usa implementa `ShouldQueue`, llama a `$this->afterCommit()` en su
 * constructor y dice qué anotar con `contextoDelAviso()`.
 */
trait AvisoEnCola
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** Lo que se anota si el aviso no sale: el folio y el tipo de aviso. */
    abstract protected function contextoDelAviso(): array;

    /** Lo llama la cola cuando se agotaron los intentos. */
    public function failed(Throwable $e): void
    {
        Log::warning('No salió un aviso por correo', [
            'correo' => class_basename(static::class),
            ...$this->contextoDelAviso(),
            'motivo' => $e->getMessage(),
        ]);
    }
}
