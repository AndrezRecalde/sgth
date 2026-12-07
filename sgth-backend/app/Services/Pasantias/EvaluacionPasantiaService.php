<?php

namespace App\Services\Pasantias;

use App\Exceptions\ReglaNegocioException;
use App\Models\Pasantias\EvaluacionPasantia;
use App\Models\Pasantias\Pasantia;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * La evaluación final del tutor (docs/diseno-pasantias.md, 6.6; D6). Se
 * registra desde 10 días antes del fin y se corrige hasta el cierre.
 */
class EvaluacionPasantiaService
{
    /** Cuántos días antes del fin se puede evaluar. */
    public const DIAS_ANTES = 10;

    /** Desde cuándo se puede evaluar. */
    public function abreEl(Pasantia $pasantia): Carbon
    {
        return $pasantia->fecha_fin_prevista->copy()->subDays(self::DIAS_ANTES);
    }

    public function habilitada(Pasantia $pasantia, ?Carbon $hoy = null): bool
    {
        return $pasantia->estaRegistrada() && ($hoy ?? now())->copy()->startOfDay()->gte($this->abreEl($pasantia));
    }

    /**
     * @param  array{criterios: array<string, int>, resultado: string, fortalezas?: ?string, por_mejorar?: ?string}  $datos
     */
    public function guardar(Pasantia $pasantia, array $datos, User $usuario): EvaluacionPasantia
    {
        if (! $pasantia->estaRegistrada()) {
            throw new ReglaNegocioException('Esta pasantía está '.mb_strtolower($pasantia->estado->etiqueta()).': su evaluación ya no se cambia.');
        }
        if (! $this->habilitada($pasantia)) {
            throw new ReglaNegocioException('La evaluación se registra desde el '.$this->abreEl($pasantia)->format('d/m/Y')
                .', diez días antes del fin de la pasantía.');
        }

        $criterios = array_map('intval', array_intersect_key($datos['criterios'], EvaluacionPasantia::CRITERIOS));

        return EvaluacionPasantia::updateOrCreate(['pasantia_id' => $pasantia->id], [
            'criterios'   => $criterios,
            'puntaje'     => EvaluacionPasantia::puntajeDe($criterios),
            'resultado'   => $datos['resultado'],
            'fortalezas'  => filled($datos['fortalezas'] ?? null) ? trim($datos['fortalezas']) : null,
            'por_mejorar' => filled($datos['por_mejorar'] ?? null) ? trim($datos['por_mejorar']) : null,
            // El evaluador es siempre el tutor, que firma el informe, aunque lo
            // pase Talento Humano desde el papel. Quién lo registró va en `evaluado_por`.
            'evaluador_servidor_id' => $pasantia->tutor_servidor_id,
            'evaluado_por'          => $usuario->id,
        ]);
    }
}
