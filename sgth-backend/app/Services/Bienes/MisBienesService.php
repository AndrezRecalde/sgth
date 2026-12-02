<?php

namespace App\Services\Bienes;

use App\Contracts\InventarioTi\CustodiaServiceInterface;
use App\Exceptions\OlympoNoDisponibleException;
use App\Models\Expediente\Servidor;
use App\Models\InventarioTi\AsignacionBien;
use App\Services\Bienes\Olympo\BienesOlympo;
use App\Services\Bienes\Olympo\BienOlympo;
use Illuminate\Support\Facades\Log;

/**
 * «Mis bienes» del Portal (docs/diseno-bienes-olympo.md, 5.1): lo que Olympo
 * tiene a nombre del servidor, cruzado con el inventario TIC del SGTH. Esta
 * pantalla reemplaza a «Mis equipos» (D1), así que conserva sus acciones.
 *
 * El cruce es por el código institucional, sin los ceros a la izquierda:
 * Olympo escribe «001774» y el Excel de TIC pudo guardar «1774».
 *
 * - Un bien de Olympo cuyo código está entre los equipos que TIC le asignó o
 *   que usa trae el equipo, para «Reportar un problema», y la custodia de TIC
 *   si allí también es su custodio, para el acta.
 * - Lo que no cruza va aparte, en los equipos de TIC (D11): los que usa sin
 *   ser custodio y los que TIC le asignó sin respaldo en Olympo.
 * - Si Olympo no responde, la pantalla no se queda vacía: van todos los
 *   equipos de TIC, como en «Mis equipos».
 */
final class MisBienesService
{
    public function __construct(
        private readonly BienesOlympo $olympo,
        private readonly CustodiaServiceInterface $custodia,
    ) {}

    public function de(Servidor $servidor): MisBienes
    {
        $asignaciones = $this->custodia->deServidor($servidor->id);

        try {
            // Sin cédula no se consulta: en Olympo hay empleados sin ella.
            $bienes = blank($servidor->cedula) ? [] : $this->olympo->deLaCedula($servidor->cedula);
        } catch (OlympoNoDisponibleException $e) {
            Log::error('Olympo no respondió: '.$e->getPrevious()?->getMessage());

            return new MisBienes(
                aSuCargo: null,
                equiposTic: $asignaciones
                    ->map(fn (AsignacionBien $a) => self::equipo($a, $servidor->id, sinRespaldoEnOlympo: false))
                    ->values()->all(),
            );
        }

        $cruzadas = [];
        $aSuCargo = array_map(function (BienOlympo $bien) use ($asignaciones, $servidor, &$cruzadas) {
            $delCodigo = $asignaciones->filter(
                fn (AsignacionBien $a) => ! isset($cruzadas[$a->id])
                    && self::mismoCodigo($a->bien?->codigo_institucional, $bien->codigo),
            );
            // Si el código está dos veces, primero la custodia, que trae el acta.
            $asignacion = $delCodigo->first(fn (AsignacionBien $a) => self::esCustodio($a, $servidor->id))
                ?? $delCodigo->first();

            if ($asignacion) {
                $cruzadas[$asignacion->id] = true;
            }

            return new MiBienACargo(
                bien: $bien,
                bienInformaticoId: $asignacion?->bien_informatico_id,
                asignacionTicId: $asignacion && self::esCustodio($asignacion, $servidor->id) ? $asignacion->id : null,
            );
        }, $bienes);

        return new MisBienes(
            aSuCargo: $aSuCargo,
            equiposTic: $asignaciones
                ->reject(fn (AsignacionBien $a) => isset($cruzadas[$a->id]))
                ->map(fn (AsignacionBien $a) => self::equipo($a, $servidor->id, sinRespaldoEnOlympo: self::esCustodio($a, $servidor->id)))
                ->values()->all(),
        );
    }

    private static function equipo(AsignacionBien $asignacion, int $servidorId, bool $sinRespaldoEnOlympo): MiEquipoTic
    {
        $bien = $asignacion->bien;

        return new MiEquipoTic(
            asignacionId: $asignacion->id,
            bienInformaticoId: $asignacion->bien_informatico_id,
            codigo: $bien?->codigo_institucional,
            tipo: $bien?->tipo?->nombre,
            marca: $bien?->marca?->nombre,
            modelo: $bien?->modelo,
            serie: $bien?->numero_serie,
            esCustodio: self::esCustodio($asignacion, $servidorId),
            sinRespaldoEnOlympo: $sinRespaldoEnOlympo,
        );
    }

    private static function esCustodio(AsignacionBien $asignacion, int $servidorId): bool
    {
        return (int) $asignacion->servidor_id === $servidorId;
    }

    /** «001774», «1774» y « 1774 » son el mismo código; «000000» es «0». */
    private static function mismoCodigo(?string $tic, string $olympo): bool
    {
        $normalizar = fn (string $codigo): string => ltrim(trim($codigo), '0') ?: '0';

        return $tic !== null && trim($tic) !== '' && $normalizar($tic) === $normalizar($olympo);
    }
}
