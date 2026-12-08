<?php

namespace App\Services\Pasantias;

use App\Enums\EstadoPasantia;
use App\Enums\TipoDocumentoPasantia;
use App\Exceptions\ReglaNegocioException;
use App\Models\Pasantias\AsistenciaMensualPasantia;
use App\Models\Pasantias\Pasantia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Confirma un mes de asistencia con la hoja de firmas (docs/diseno-pasantias.md,
 * 6.5; decisión del 2026-12-04). Se anotan solo las excepciones; la hoja
 * escaneada es la prueba, así que la primera confirmación la exige. Se corrige
 * hasta que Talento Humano cierra la pasantía.
 */
class AsistenciaMensualService
{
    public const RELACIONES = ['meses.documento:id,nombre', 'meses.confirmadoPor.servidor:id,nombre,segundo_nombre,apellido,segundo_apellido'];

    public function __construct(
        private AsistenciaPasantia $asistencia,
        private DocumentoPasantiaService $documentos,
    ) {
    }

    /**
     * @param  string  $mes  `YYYY-MM`
     * @param  array<string, array{horas?: mixed, falta?: ?string}>  $excepciones  por fecha
     */
    public function confirmar(
        Pasantia $pasantia, string $mes, array $excepciones, ?string $actividades, ?UploadedFile $hoja, int $userId,
    ): Pasantia {
        self::exigirQueSeConfirme($pasantia);

        $primero = Carbon::createFromFormat('Y-m-d', "{$mes}-01")->startOfDay();
        $excepciones = self::normalizar($excepciones);
        $documento = null;

        try {
            DB::transaction(function () use ($pasantia, $primero, $excepciones, $actividades, $hoja, $userId, &$documento) {
                // Dos confirmaciones del mismo mes a la vez se ordenan aquí: la
                // segunda ve la primera en vez de chocar con el índice único
                // (revisión del #764). El candado del estudiante es el de
                // ampliar, cerrar y terminar, y la pasantía se relee con él: si
                // no, una ampliación a la vez dejaba guardado el período viejo
                // (segunda revisión del #764).
                PasantiaService::bloquearEstudiante($pasantia->pasante->numero_documento);
                $pasantia = Pasantia::whereKey($pasantia->id)->lockForUpdate()->firstOrFail();
                self::exigirQueSeConfirme($pasantia);
                $actual = AsistenciaMensualPasantia::where('pasantia_id', $pasantia->id)->whereDate('mes', $primero)->first();

                $errores = $this->asistencia->erroresDelMes($pasantia, $primero, $excepciones);
                $errorHoja = $this->errorDeLaHoja($pasantia, $actual, $hoja);
                if ($errorHoja) {
                    $errores['archivo'] = $errorHoja;
                }
                if ($errores) {
                    throw ValidationException::withMessages($errores);
                }

                $documentoId = $actual?->documento_id;
                if ($hoja) {
                    $documento = $this->documentos->subir(
                        $pasantia, TipoDocumentoPasantia::HOJA_ASISTENCIA, $hoja,
                        'Hoja de '.AsistenciaPasantia::etiqueta($primero), $userId,
                    );
                    $documentoId = $documento->id;
                }

                $dias = $this->asistencia->diasDelMes($pasantia, $primero, $excepciones);

                AsistenciaMensualPasantia::updateOrCreate(
                    ['pasantia_id' => $pasantia->id, 'mes' => $primero->toDateString()],
                    [
                        // Los días que cubre esta confirmación: si el plazo se
                        // amplía, los que se agreguen quedan por confirmar.
                        ...$this->asistencia->diasCubiertos($pasantia, $primero),
                        'excepciones'    => $excepciones,
                        ...$this->asistencia->totales($dias),
                        'actividades'    => filled($actividades) ? trim($actividades) : null,
                        'documento_id'   => $documentoId,
                        'confirmado_por' => $userId,
                    ],
                );
            });
        } catch (\Throwable $e) {
            // La hoja ya está en el disco: si la confirmación no quedó, no se deja suelta.
            if ($documento) {
                Storage::disk(DocumentoPasantiaService::DISCO)->delete($documento->ruta);
            }
            throw $e;
        }

        return $pasantia->fresh(self::RELACIONES);
    }

    /**
     * Una registrada, o una que terminó antes de tiempo, que todavía confirma
     * sus meses hasta el día que se fue: la constancia de horas sale de ellos
     * (PR 5).
     */
    private static function exigirQueSeConfirme(Pasantia $pasantia): void
    {
        if (! in_array($pasantia->estado, [EstadoPasantia::REGISTRADA, EstadoPasantia::TERMINADA], true)) {
            throw new ReglaNegocioException('Esta pasantía está '.mb_strtolower($pasantia->estado->etiqueta()).': su asistencia ya no se cambia.');
        }
    }

    /**
     * La hoja escaneada es la prueba: la primera confirmación la exige, y
     * también completar un mes que una ampliación dejó incompleto, porque la
     * que hay no cubre los días nuevos.
     */
    private function errorDeLaHoja(Pasantia $pasantia, ?AsistenciaMensualPasantia $actual, ?UploadedFile $hoja): ?string
    {
        return match (true) {
            $hoja !== null                                  => null,
            ! $actual?->documento_id                         => 'Suba la hoja de control firmada del mes, escaneada: es el respaldo de la confirmación.',
            ! $this->asistencia->cubierto($pasantia, $actual) => 'Suba la hoja de control del mes completo: la que hay cubre hasta el '
                .$actual->hasta->format('d/m/Y').'.',
            default                                         => null,
        };
    }

    /**
     * Solo las fechas con algo: las horas como número y la falta como texto.
     *
     * @return array<string, array{horas: ?float, falta: ?string}>
     */
    private static function normalizar(array $excepciones): array
    {
        $limpias = [];
        foreach ($excepciones as $fecha => $valor) {
            $horas = is_array($valor) && isset($valor['horas']) && $valor['horas'] !== '' ? round((float) $valor['horas'], 2) : null;
            $falta = is_array($valor) ? ($valor['falta'] ?? null) : null;
            $limpias[(string) $fecha] = ['horas' => $horas, 'falta' => $falta ?: null];
        }
        ksort($limpias);

        return $limpias;
    }
}
