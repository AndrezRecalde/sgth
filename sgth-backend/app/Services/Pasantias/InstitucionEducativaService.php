<?php

namespace App\Services\Pasantias;

use App\Models\Pasantias\InstitucionEducativa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * El catálogo de instituciones educativas (docs/diseno-pasantias.md, 6.8).
 * Son pocas —decenas—, así que se listan enteras, sin páginas.
 */
class InstitucionEducativaService
{
    /**
     * @param  array{buscar?: ?string, tipo?: ?string, activa?: ?bool}  $filtros
     * @return Collection<int, InstitucionEducativa>
     */
    public function listar(array $filtros = []): Collection
    {
        return InstitucionEducativa::query()
            ->with('canton:id,nombre,provincia_id', 'canton.provincia:id,nombre')
            ->withCount('convenios')
            ->when(filled($filtros['buscar'] ?? null), function (Builder $q) use ($filtros) {
                $texto = '%'.mb_strtolower(trim((string) $filtros['buscar'])).'%';
                $q->where(fn (Builder $w) => $w->whereRaw('LOWER(nombre) LIKE ?', [$texto])
                    ->orWhereRaw('LOWER(siglas) LIKE ?', [$texto]));
            })
            ->when(filled($filtros['tipo'] ?? null), fn (Builder $q) => $q->where('tipo', $filtros['tipo']))
            ->when(isset($filtros['activa']), fn (Builder $q) => $q->where('activa', (bool) $filtros['activa']))
            ->orderBy('nombre')
            ->orderBy('id')
            ->get();
    }

    /** @param  array{nombre: string, siglas?: ?string, tipo: string, canton_id?: ?int, activa?: ?bool}  $datos */
    public function guardar(array $datos, ?InstitucionEducativa $institucion, int $userId): InstitucionEducativa
    {
        $institucion ??= new InstitucionEducativa(['created_by' => $userId]);

        $institucion->fill([
            'nombre'     => self::limpiar($datos['nombre']),
            'siglas'     => filled($datos['siglas'] ?? null) ? mb_strtoupper(self::limpiar($datos['siglas'])) : null,
            'tipo'       => $datos['tipo'],
            'canton_id'  => $datos['canton_id'] ?? null,
            'activa'     => array_key_exists('activa', $datos) ? (bool) $datos['activa'] : ($institucion->activa ?? true),
            'updated_by' => $userId,
        ])->save();

        return $institucion->fresh(['canton:id,nombre,provincia_id', 'canton.provincia:id,nombre'])
            ->loadCount('convenios');
    }

    /** Sin espacios de más: «Universidad   Técnica » es «Universidad Técnica». */
    public static function limpiar(string $texto): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }
}
