<?php

namespace App\Services\Pasantias;

use App\Enums\EstadoPasantia;
use App\Enums\MotivoTerminacionPasantia;
use App\Enums\TipoDocumentoPasantia;
use App\Exceptions\ReglaNegocioException;
use App\Models\Pasantias\AsistenciaMensualPasantia;
use App\Models\Pasantias\Pasantia;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El cierre y la terminación antes de tiempo (docs/diseno-pasantias.md, 6.3 y
 * 6.7). Los hace Talento Humano.
 *
 * Al cerrar, lo que impide hacerlo y lo que solo se avisa:
 *
 * | Comprobación                                      | Si falla                    |
 * |---------------------------------------------------|-----------------------------|
 * | Ya llegó el fin previsto                          | No se cierra: se termina    |
 * | La evaluación del tutor está registrada (D6)      | No se cierra                |
 * | Todos los meses están confirmados (DU7)           | No se cierra                |
 * | La asistencia llega al 80 % (D5)                  | Se cierra con constancia    |
 * | Las horas llegan a las que pide la institución    | Avisa                       |
 * | Está el formato de evaluación de la institución   | Avisa                       |
 * | En la del Ministerio, el aviso de salida del IESS | Avisa                       |
 */
class CierrePasantiaService
{
    public function __construct(private AsistenciaPasantia $asistencia)
    {
    }

    /**
     * Lo que impide cerrar y lo que conviene saber antes. `documento` dice qué
     * se entregará en el PR 5: el certificado o la constancia de horas.
     *
     * @return array{puede_cerrar: bool, bloqueos: list<string>, avisos: list<string>, documento: string, resumen: array<string, mixed>}
     */
    public function revision(Pasantia $pasantia, ?Carbon $hoy = null): array
    {
        // El momento, no solo el día: el último mes se confirma desde la hora de salida.
        $ahora = ($hoy ?? now())->copy();
        $hoy = $ahora->copy()->startOfDay();
        $pasantia->loadMissing(['meses', 'evaluacion', 'documentos']);
        $resumen = $this->asistencia->resumen($pasantia, $ahora);
        $bloqueos = [];
        $avisos = [];

        if (! $pasantia->estaRegistrada()) {
            $bloqueos[] = 'Esta pasantía está '.mb_strtolower($pasantia->estado->etiqueta()).'.';
        }
        if ($hoy->lt($pasantia->fecha_fin_prevista)) {
            $bloqueos[] = 'Termina el '.$pasantia->fecha_fin_prevista->format('d/m/Y').': se cierra desde ese día. '
                .'Si el estudiante se va antes, use «Terminar antes de tiempo».';
        }
        if (! $pasantia->evaluacion) {
            $bloqueos[] = 'Falta la evaluación final del tutor.';
        }
        $sinConfirmar = $this->asistencia->mesesSinConfirmar($pasantia);
        if ($sinConfirmar) {
            $bloqueos[] = 'Falta confirmar la asistencia de '.self::lista($sinConfirmar).'.';
        }

        $alcanza = $resumen['alcanza_minimo'] === true;
        if ($resumen['porcentaje'] !== null && ! $alcanza) {
            $avisos[] = "La asistencia es de {$resumen['porcentaje']} %: no llega al ".AsistenciaPasantia::MINIMO.' %. '
                .'Se entregará la constancia de horas cumplidas, no el certificado de culminación.';
        }
        if ($pasantia->horas_requeridas && $resumen['horas'] < $pasantia->horas_requeridas) {
            $avisos[] = "Cumplió {$resumen['horas']} de las {$pasantia->horas_requeridas} horas que pide la institución educativa.";
        }
        if (! $pasantia->documentos->contains('tipo', TipoDocumentoPasantia::EVALUACION_INSTITUCION)) {
            $avisos[] = 'Falta el formato de evaluación de la institución educativa, escaneado.';
        }
        if ($pasantia->modalidad->esPagada() && ! $pasantia->iess_salida) {
            $avisos[] = 'Falta la fecha del aviso de salida del IESS.';
        }

        return [
            'puede_cerrar' => $bloqueos === [],
            'bloqueos'     => $bloqueos,
            'avisos'       => $avisos,
            'documento'    => $alcanza ? 'certificado' : 'constancia',
            'resumen'      => $resumen,
        ];
    }

    /** Finaliza la pasantía en su fecha prevista. */
    public function cerrar(Pasantia $pasantia, int $userId): Pasantia
    {
        return DB::transaction(function () use ($pasantia, $userId) {
            // El candado del estudiante, como ampliar y confirmar un mes: la
            // revisión se hace con lo que quedó guardado (segunda revisión del #764).
            PasantiaService::bloquearEstudiante($pasantia->pasante->numero_documento);
            $pasantia = Pasantia::whereKey($pasantia->id)->lockForUpdate()->firstOrFail();

            $revision = $this->revision($pasantia);
            if (! $revision['puede_cerrar']) {
                throw new ReglaNegocioException(implode(' ', $revision['bloqueos']));
            }

            $pasantia->update([
                'estado'         => EstadoPasantia::FINALIZADA,
                'fecha_fin_real' => $pasantia->fecha_fin_prevista,
                'cerrada_por'    => $userId,
                'cerrada_en'     => now(),
                'updated_by'     => $userId,
            ]);

            return $pasantia;
        });
    }

    /**
     * Termina la pasantía antes de su fin, con el día que se fue y el motivo
     * (D7). Desde ese día no corre: sus meses se confirman hasta ahí, y las
     * fechas siguientes quedan libres para otra pasantía.
     */
    public function terminar(Pasantia $pasantia, string $fecha, MotivoTerminacionPasantia $motivo, string $detalle, int $userId): Pasantia
    {
        $dia = Carbon::parse($fecha)->startOfDay();

        return DB::transaction(function () use ($pasantia, $dia, $motivo, $detalle, $userId) {
            // El candado del estudiante, como ampliar y confirmar un mes: los
            // meses confirmados se miran con lo que quedó guardado (segunda
            // revisión del #764).
            PasantiaService::bloquearEstudiante($pasantia->pasante->numero_documento);
            $pasantia = Pasantia::whereKey($pasantia->id)->lockForUpdate()->firstOrFail();

            if (! $pasantia->estaRegistrada()) {
                throw new ReglaNegocioException('Esta pasantía está '.mb_strtolower($pasantia->estado->etiqueta()).': ya no se termina.');
            }

            $error = match (true) {
                $dia->lt($pasantia->fecha_inicio)       => 'No puede terminar antes de empezar, el '.$pasantia->fecha_inicio->format('d/m/Y').'.',
                $dia->gt(now()->startOfDay())           => 'Anote el día que dejó de asistir: no puede ser una fecha futura.',
                $dia->gte($pasantia->fecha_fin_prevista) => 'Llegó a su fin previsto: ciérrela en vez de terminarla.',
                default                                 => null,
            };
            $posterior = AsistenciaMensualPasantia::where('pasantia_id', $pasantia->id)
                ->whereDate('mes', '>', $dia->copy()->startOfMonth())->orderBy('mes')->first();
            $error ??= $posterior
                ? 'Ya está confirmada la asistencia de '.AsistenciaPasantia::etiqueta($posterior->mes).', posterior a esa fecha.'
                : null;

            if ($error) {
                throw ValidationException::withMessages(['fecha_fin_real' => $error]);
            }

            $pasantia->update([
                'estado'              => EstadoPasantia::TERMINADA,
                'fecha_fin_real'      => $dia->toDateString(),
                'motivo_terminacion'  => $motivo,
                'detalle_terminacion' => trim($detalle),
                'cerrada_por'         => $userId,
                'cerrada_en'          => now(),
                'updated_by'          => $userId,
            ]);

            $this->recortarElUltimoMes($pasantia->fresh(), $dia);

            return $pasantia->fresh();
        });
    }

    /**
     * Si el mes del día que se fue ya estaba confirmado, sus totales se
     * recalculan sin los días posteriores: ya no son de la pasantía. Su
     * cobertura llega, a lo sumo, hasta ese día.
     */
    private function recortarElUltimoMes(Pasantia $pasantia, Carbon $dia): void
    {
        $mes = AsistenciaMensualPasantia::where('pasantia_id', $pasantia->id)->whereDate('mes', $dia->copy()->startOfMonth())->first();
        if (! $mes) {
            return;
        }

        $excepciones = array_filter($mes->excepciones ?? [], fn ($v, string $fecha) => $fecha <= $dia->toDateString(), ARRAY_FILTER_USE_BOTH);
        $dias = $this->asistencia->diasDelMes($pasantia, $mes->mes->copy(), $excepciones);

        $mes->update([
            'excepciones' => $excepciones,
            'hasta'       => $mes->hasta->min($dia)->toDateString(),
            ...$this->asistencia->totales($dias),
        ]);
    }

    /**
     * «enero de 2027, febrero de 2027 y marzo de 2027».
     *
     * @param list<string> $items
     */
    public static function lista(array $items): string
    {
        return count($items) > 1 ? implode(', ', array_slice($items, 0, -1)).' y '.end($items) : $items[0];
    }
}
