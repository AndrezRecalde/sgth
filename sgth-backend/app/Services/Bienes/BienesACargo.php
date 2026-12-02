<?php

namespace App\Services\Bienes;

use App\Enums\EstadoPrestamo;
use App\Exceptions\OlympoNoDisponibleException;
use App\Models\InventarioTi\AsignacionBien;
use App\Models\InventarioTi\PrestamoEquipo;
use App\Services\Bienes\Olympo\BienesOlympo;
use App\Services\Bienes\Olympo\BienOlympo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Lo que una persona tiene que devolver al salir (docs/diseno-bienes-olympo.md,
 * 5.3): sus custodias del Inventario TI, sus préstamos de TIC en curso y los
 * bienes que Olympo tiene a su nombre.
 *
 * Lo de Olympo se guarda por cédula mientras dura la petición: la bandeja de
 * salidas recalcula todas las abiertas y luego pinta la página, y sin esto le
 * preguntaba a Olympo dos veces por persona. `precargarOlympo()` las pide todas
 * en una consulta.
 *
 * Se guarda en los atributos de la petición y no en este objeto: Laravel
 * conserva el controlador en la ruta, y con él este servicio, así que entre
 * dos peticiones del mismo proceso (las pruebas, Octane) lo de la anterior
 * seguía valiendo.
 *
 * Tres casos distintos con Olympo:
 * - sin conexión configurada (el CI, o antes de que TIC dé el acceso, D10):
 *   no se le pregunta, y la salida no lo espera;
 * - configurado y no responde: `olympo()` devuelve null, y el paso de los
 *   bienes queda pendiente, porque no se sabe;
 * - configurado y responde: la lista, vacía si no tiene nada.
 */
final class BienesACargo
{
    /** Dónde se guarda, en la petición: array<cédula, list<BienOlympo>|null>, null = no respondió. */
    private const MEMORIA = 'bienes_a_cargo.olympo';

    public function __construct(private readonly BienesOlympo $registro) {}

    public function olympoConfigurado(): bool
    {
        return BienesOlympo::configurado();
    }

    /**
     * Sus custodias vigentes del Inventario TI, con el equipo.
     *
     * @return Collection<int, AsignacionBien>
     */
    public function tic(int $servidorId): Collection
    {
        return AsignacionBien::where('servidor_id', $servidorId)
            ->where('estado', AsignacionBien::ESTADO_ACTIVA)
            ->whereNull('fecha_devolucion')
            ->with('bien.tipo:id,nombre', 'bien.marca:id,nombre')
            ->orderBy('id')
            ->get();
    }

    /**
     * Los equipos de préstamo que se llevó y no han vuelto (TIC, fase 2.4):
     * no son custodia, pero también los devuelve antes de salir.
     *
     * @return Collection<int, PrestamoEquipo>
     */
    public function prestamos(int $servidorId): Collection
    {
        return PrestamoEquipo::where('servidor_id', $servidorId)
            ->where('estado', EstadoPrestamo::EN_CURSO)
            ->with('items.bien:id,codigo_institucional')
            ->orderBy('fin_previsto')
            ->get();
    }

    /**
     * Lo que Olympo tiene a nombre de la cédula. Null si no respondió; vacío
     * si no tiene nada. Sin conexión configurada, vacío: no se le pregunta.
     *
     * @return list<BienOlympo>|null
     */
    public function olympo(?string $cedula): ?array
    {
        $cedula = trim((string) $cedula);

        if ($cedula === '' || ! $this->olympoConfigurado()) {
            return [];
        }

        if (! array_key_exists($cedula, $this->memoria())) {
            $this->precargarOlympo([$cedula]);
        }

        return $this->memoria()[$cedula];
    }

    /**
     * Lo de Olympo que no es también una custodia del Inventario TI: un equipo
     * en los dos registros se cuenta una vez, como equipo de TIC, que es donde
     * se registra su devolución. Null si Olympo no respondió.
     *
     * @param  Collection<int, AsignacionBien>  $asignaciones
     * @param  list<BienOlympo>|null  $deOlympo
     * @return list<BienOlympo>|null
     */
    public function sinLosDeTic(Collection $asignaciones, ?array $deOlympo): ?array
    {
        if ($deOlympo === null) {
            return null;
        }

        $codigosTic = $asignaciones->map(fn (AsignacionBien $a) => $a->bien?->codigo_institucional)->filter();

        return array_values(array_filter(
            $deOlympo,
            fn (BienOlympo $b) => ! $codigosTic->contains(fn (string $c) => CodigoInstitucional::iguales($c, $b->codigo)),
        ));
    }

    /**
     * Pide a Olympo, en una consulta, las cédulas que todavía no se tienen. Si
     * no responde, quedan todas como «no respondió», y no se vuelve a intentar
     * en la misma petición.
     *
     * @param  iterable<?string>  $cedulas
     */
    public function precargarOlympo(iterable $cedulas): void
    {
        if (! $this->olympoConfigurado()) {
            return;
        }

        $memoria = $this->memoria();
        $faltan = collect($cedulas)
            ->map(fn (?string $c) => trim((string) $c))
            ->filter(fn (string $c) => $c !== '' && ! array_key_exists($c, $memoria))
            ->unique()->values()->all();

        if ($faltan === []) {
            return;
        }

        try {
            $porCedula = $this->registro->deLasCedulas($faltan);
        } catch (OlympoNoDisponibleException $e) {
            Log::error('Olympo no respondió: '.$e->getPrevious()?->getMessage());
            $porCedula = null;
        }

        foreach ($faltan as $cedula) {
            $memoria[$cedula] = $porCedula === null ? null : ($porCedula[$cedula] ?? []);
        }
        request()->attributes->set(self::MEMORIA, $memoria);
    }

    /** @return array<string, list<BienOlympo>|null> */
    private function memoria(): array
    {
        return request()->attributes->get(self::MEMORIA, []);
    }
}
