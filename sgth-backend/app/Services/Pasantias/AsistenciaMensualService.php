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
        // Una que terminó antes de tiempo todavía confirma sus meses hasta el día
        // que se fue: la constancia de horas sale de ellos (PR 5).
        if (! in_array($pasantia->estado, [EstadoPasantia::REGISTRADA, EstadoPasantia::TERMINADA], true)) {
            throw new ReglaNegocioException('Esta pasantía está '.mb_strtolower($pasantia->estado->etiqueta()).': su asistencia ya no se cambia.');
        }

        $primero = Carbon::createFromFormat('Y-m-d', "{$mes}-01")->startOfDay();
        $excepciones = self::normalizar($excepciones);
        $errores = $this->asistencia->erroresDelMes($pasantia, $primero, $excepciones);

        $actual = AsistenciaMensualPasantia::where('pasantia_id', $pasantia->id)->whereDate('mes', $primero)->first();
        if (! $hoja && ! $actual?->documento_id) {
            $errores['archivo'] = 'Suba la hoja de control firmada del mes, escaneada: es el respaldo de la confirmación.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        DB::transaction(function () use ($pasantia, $primero, $excepciones, $actividades, $hoja, $actual, $userId) {
            $documentoId = $actual?->documento_id;
            if ($hoja) {
                $documentoId = $this->documentos->subir(
                    $pasantia, TipoDocumentoPasantia::HOJA_ASISTENCIA, $hoja,
                    'Hoja de '.AsistenciaPasantia::etiqueta($primero), $userId,
                )->id;
            }

            $dias = $this->asistencia->diasDelMes($pasantia, $primero, $excepciones);

            AsistenciaMensualPasantia::updateOrCreate(
                ['pasantia_id' => $pasantia->id, 'mes' => $primero->toDateString()],
                [
                    'excepciones'    => $excepciones,
                    ...$this->asistencia->totales($dias),
                    'actividades'    => filled($actividades) ? trim($actividades) : null,
                    'documento_id'   => $documentoId,
                    'confirmado_por' => $userId,
                ],
            );
        });

        return $pasantia->fresh(self::RELACIONES);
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
