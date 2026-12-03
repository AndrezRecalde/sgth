<?php

namespace App\Services\Pasantias;

use App\Exceptions\ReglaNegocioException;
use App\Models\Pasantias\Pasantia;
use App\Models\Pasantias\RegistroSemanalPasantia;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda lo que el tutor pasa de la hoja de firmas (docs/diseno-pasantias.md,
 * 6.5). Varias semanas de una vez: sin recordatorios (D12), la carga tiene que
 * ser rápida, por ejemplo a fin de mes con la hoja en la mano. Se corrige
 * hasta que Talento Humano cierra la pasantía.
 */
class RegistroSemanalService
{
    public function __construct(private AsistenciaPasantia $asistencia)
    {
    }

    /**
     * Todas o ninguna: si una semana tiene un error, no se guarda ninguna, y
     * cada error vuelve a su semana y su día (`semanas.{i}.dias.{n}`).
     *
     * @param  list<array{semana: string, dias: array, actividades?: ?string, observaciones?: ?string}>  $semanas
     */
    public function guardar(Pasantia $pasantia, array $semanas, int $userId): Pasantia
    {
        if (! $pasantia->estaRegistrada()) {
            throw new ReglaNegocioException('Esta pasantía está '.mb_strtolower($pasantia->estado->etiqueta()).': su asistencia ya no se cambia.');
        }

        $errores = [];
        $vistas = [];
        foreach ($semanas as $i => $semana) {
            $lunes = Carbon::parse($semana['semana'])->startOfDay();
            if (isset($vistas[$lunes->toDateString()])) {
                $errores["semanas.{$i}.semana"] = 'Esa semana ya va más arriba.';
                continue;
            }
            $vistas[$lunes->toDateString()] = true;

            foreach ($this->asistencia->erroresDeLaSemana($pasantia, $lunes, $semana['dias'] ?? [], $semana['actividades'] ?? null) as $campo => $mensaje) {
                $errores["semanas.{$i}.{$campo}"] = $mensaje;
            }
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        DB::transaction(function () use ($pasantia, $semanas, $userId) {
            foreach ($semanas as $semana) {
                $lunes = Carbon::parse($semana['semana'])->startOfDay();
                $dias = self::normalizar($semana['dias'] ?? []);

                RegistroSemanalPasantia::updateOrCreate(
                    ['pasantia_id' => $pasantia->id, 'semana' => $lunes->toDateString()],
                    [
                        'dias'           => $dias,
                        ...$this->asistencia->totales($pasantia, $lunes, $dias),
                        'actividades'    => filled($semana['actividades'] ?? null) ? trim($semana['actividades']) : null,
                        'observaciones'  => filled($semana['observaciones'] ?? null) ? trim($semana['observaciones']) : null,
                        'registrado_por' => $userId,
                    ],
                );
            }
        });

        return $pasantia->fresh(['semanas']);
    }

    /**
     * Los siete días, con las horas como número y la falta como texto.
     *
     * @return array<int, array{horas: ?float, falta: ?string}>
     */
    private static function normalizar(array $dias): array
    {
        $normalizados = [];
        foreach (array_keys(AsistenciaPasantia::DIAS) as $dia) {
            $valor = $dias[$dia] ?? $dias[(string) $dia] ?? [];
            $horas = isset($valor['horas']) && $valor['horas'] !== '' ? round((float) $valor['horas'], 2) : null;
            $normalizados[$dia] = ['horas' => $horas ?: null, 'falta' => $valor['falta'] ?? null];
        }

        return $normalizados;
    }
}
