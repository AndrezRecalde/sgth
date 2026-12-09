<?php

namespace App\Services\Expediente\DocumentosIdentidad;

use App\Models\Expediente\CampanaDocumentos;
use App\Models\Expediente\Servidor;
use App\Services\Estructura\ArbolUnidades;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A quién le pide algo una campaña
 * (docs/diseno-actualizacion-documentos-identidad.md, 4.4; D3, D9, T8).
 *
 * - A todos los servidores con la ficha activa, como los comunicados.
 * - Talento Humano puede limitarla por unidad, por régimen o por las dos
 *   cosas; con las dos, entran quienes cumplen ambas.
 * - Una unidad incluye las que dependen de ella (T8).
 * - El régimen es `servidores.regimen_laboral`. Las autoridades electas no son
 *   un régimen sino un nombramiento: entran con el régimen de su ficha.
 *
 * La lista se fija el día que abre y no se recalcula: quien ingresa después
 * no cuenta como incumplido, aunque puede entregar si cumple el alcance.
 */
final class AlcanceCampana
{
    /** @var array<string, list<int>> */
    private array $expandidas = [];

    /**
     * El alcance con su forma de siempre: las dos listas, sin repetidos y en
     * orden. Vacías, alcanza a todos.
     *
     * @param array<string, mixed>|null $alcance
     * @return array{unidades: list<int>, regimenes: list<string>}
     */
    public static function normalizar(?array $alcance): array
    {
        $unidades = array_values(array_unique(array_map('intval', $alcance['unidades'] ?? [])));
        $regimenes = array_values(array_unique(array_map('strval', $alcance['regimenes'] ?? [])));
        sort($unidades);
        sort($regimenes);

        return ['unidades' => $unidades, 'regimenes' => $regimenes];
    }

    /**
     * Los servidores que alcanzaría hoy.
     *
     * @param array<string, mixed> $alcance
     * @return Builder<Servidor>
     */
    public function servidores(array $alcance): Builder
    {
        $alcance = self::normalizar($alcance);

        return Servidor::query()
            ->where('estado', true)
            ->when($alcance['unidades'] !== [], fn (Builder $q) => $q
                ->whereIn('unidad_administrativa_id', $this->expandir($alcance['unidades'])))
            ->when($alcance['regimenes'] !== [], fn (Builder $q) => $q
                ->whereIn('regimen_laboral', $alcance['regimenes']));
    }

    /** @param array<string, mixed> $alcance */
    public function cumple(array $alcance, Servidor $servidor): bool
    {
        $alcance = self::normalizar($alcance);

        if (! $servidor->estado) {
            return false;
        }

        if ($alcance['unidades'] !== []
            && ! in_array((int) $servidor->unidad_administrativa_id, $this->expandir($alcance['unidades']), true)) {
            return false;
        }

        return $alcance['regimenes'] === []
            || in_array($servidor->regimen_laboral?->value, $alcance['regimenes'], true);
    }

    /**
     * ¿Pueden dos alcances tocar a la misma persona? (T2). Se mira lo que
     * define cada uno y no quién está hoy en él: así tampoco quien ingresa
     * después puede quedar en dos campañas a la vez.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    public function seCruzan(array $a, array $b): bool
    {
        $a = self::normalizar($a);
        $b = self::normalizar($b);

        $unidades = $a['unidades'] === [] || $b['unidades'] === []
            || array_intersect($this->expandir($a['unidades']), $this->expandir($b['unidades'])) !== [];

        $regimenes = $a['regimenes'] === [] || $b['regimenes'] === []
            || array_intersect($a['regimenes'], $b['regimenes']) !== [];

        return $unidades && $regimenes;
    }

    /**
     * ¿Le pide algo a este servidor? Si estaba el día que abrió, sí, aunque
     * después haya cambiado de unidad. Si ingresó después, también, mientras
     * cumpla el alcance (diseño, 4.2).
     */
    public function alcanza(CampanaDocumentos $campana, Servidor $servidor): bool
    {
        return $campana->alcanzados()->whereKey($servidor->id)->exists()
            || $this->cumple($campana->alcance ?? [], $servidor);
    }

    /**
     * Guarda a quién alcanzaba el día que abrió. Se hace la primera vez que
     * algo lo necesita —el Portal, la bandeja, el avance—, sin tarea
     * programada; la campaña se bloquea para que dos peticiones a la vez no lo
     * hagan dos veces.
     */
    public function fijar(CampanaDocumentos $campana): void
    {
        if ($campana->alcance_fijado_en !== null || $campana->abre_el->isAfter(today())) {
            return;
        }

        DB::transaction(function () use ($campana) {
            $bloqueada = CampanaDocumentos::lockForUpdate()->findOrFail($campana->id);

            if ($bloqueada->alcance_fijado_en === null) {
                DB::table('campana_documentos_alcanzados')->insertUsing(
                    ['campana_id', 'servidor_id'],
                    $this->servidores($bloqueada->alcance ?? [])
                        ->select(DB::raw((int) $bloqueada->id.' as campana_id'), 'id')
                        ->toBase(),
                );

                $bloqueada->forceFill(['alcance_fijado_en' => now()])->save();
            }

            $campana->setRawAttributes($bloqueada->getAttributes(), true);
        });
    }

    /**
     * Las unidades elegidas y las que dependen de ellas.
     *
     * @param list<int> $unidades
     * @return list<int>
     */
    public function expandir(array $unidades): array
    {
        $clave = implode(',', $unidades);

        if (! isset($this->expandidas[$clave])) {
            $ids = [];
            foreach ($unidades as $unidad) {
                array_push($ids, ...ArbolUnidades::conDescendientes($unidad));
            }

            $this->expandidas[$clave] = array_values(array_unique($ids));
        }

        return $this->expandidas[$clave];
    }
}
