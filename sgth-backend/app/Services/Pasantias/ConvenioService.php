<?php

namespace App\Services\Pasantias;

use App\Enums\SituacionConvenio;
use App\Exceptions\ReglaNegocioException;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Models\Pasantias\InstitucionEducativa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Los convenios del GADPE con las instituciones educativas
 * (docs/diseno-pasantias.md, 6.8). La situación sale de las fechas, así que el
 * filtro por situación se aplica después de leerlos: son decenas.
 */
class ConvenioService
{
    public const RELACIONES = [
        'institucion:id,nombre,siglas,tipo,activa',
        'administrador:id,nombre,segundo_nombre,apellido,segundo_apellido',
    ];

    /**
     * Los más nuevos primero.
     *
     * @param  array{institucion_educativa_id?: ?int, situacion?: ?string, buscar?: ?string}  $filtros
     * @return Collection<int, ConvenioInstitucionEducativa>
     */
    public function listar(array $filtros = []): Collection
    {
        $convenios = ConvenioInstitucionEducativa::query()
            ->with(self::RELACIONES)
            ->when(filled($filtros['institucion_educativa_id'] ?? null),
                fn (Builder $q) => $q->where('institucion_educativa_id', $filtros['institucion_educativa_id']))
            ->when(filled($filtros['buscar'] ?? null), function (Builder $q) use ($filtros) {
                $texto = '%'.mb_strtolower(trim((string) $filtros['buscar'])).'%';
                $q->where(fn (Builder $w) => $w->whereRaw('LOWER(numero) LIKE ?', [$texto])
                    ->orWhereHas('institucion', fn (Builder $i) => $i->whereRaw('LOWER(nombre) LIKE ?', [$texto])
                        ->orWhereRaw('LOWER(siglas) LIKE ?', [$texto])));
            })
            ->orderByDesc('vigente_desde')
            ->orderByDesc('id')
            ->get();

        $situacion = SituacionConvenio::tryFrom((string) ($filtros['situacion'] ?? ''));

        return $situacion
            ? $convenios->filter(fn (ConvenioInstitucionEducativa $c) => $c->situacionEn() === $situacion)->values()
            : $convenios->toBase();
    }

    /**
     * Registra o corrige un convenio. Uno terminado ya no se cambia, y no se
     * registran convenios con una institución desactivada.
     *
     * @param  array<string, mixed>  $datos
     */
    public function guardar(
        array $datos, ?UploadedFile $archivo, ?ConvenioInstitucionEducativa $convenio, int $userId,
    ): ConvenioInstitucionEducativa {
        if ($convenio?->estaTerminado()) {
            throw new ReglaNegocioException('Este convenio ya se dio por terminado: no se puede cambiar.');
        }

        $institucionId = (int) $datos['institucion_educativa_id'];
        if ($institucionId !== $convenio?->institucion_educativa_id
            && ! InstitucionEducativa::whereKey($institucionId)->where('activa', true)->exists()) {
            throw new ReglaNegocioException('La institución educativa está desactivada: actívela antes de registrarle un convenio.');
        }

        return DB::transaction(function () use ($datos, $archivo, $convenio, $userId) {
            $convenio ??= new ConvenioInstitucionEducativa(['created_by' => $userId]);
            $anterior = $convenio->documento_ruta;

            $convenio->fill([
                'institucion_educativa_id'  => (int) $datos['institucion_educativa_id'],
                'numero'                    => InstitucionEducativaService::limpiar((string) $datos['numero']),
                'objeto'                    => self::textoONulo($datos['objeto'] ?? null),
                'modalidades'               => array_values(array_unique($datos['modalidades'])),
                'fecha_suscripcion'         => $datos['fecha_suscripcion'] ?? null,
                'vigente_desde'             => $datos['vigente_desde'],
                'vigente_hasta'             => $datos['vigente_hasta'] ?? null,
                'administrador_servidor_id' => $datos['administrador_servidor_id'] ?? null,
                'observacion'               => self::textoONulo($datos['observacion'] ?? null),
                'updated_by'                => $userId,
            ]);

            if ($archivo) {
                $ruta = $archivo->store('pasantias/convenios', 'local');

                if (! $ruta) {
                    throw new ReglaNegocioException('No se pudo guardar el archivo. Inténtelo de nuevo.');
                }

                $convenio->documento_ruta = $ruta;
                $convenio->documento_nombre = $archivo->getClientOriginalName();
            }

            $convenio->save();

            // El anterior se borra después de guardar el nuevo.
            if ($archivo && $anterior && $anterior !== $convenio->documento_ruta) {
                Storage::disk('local')->delete($anterior);
            }

            return $convenio->fresh(self::RELACIONES);
        });
    }

    /**
     * Lo da por terminado antes de su fin. Desde esa fecha deja de regir; las
     * pasantías que ya se registraron con él siguen.
     */
    public function terminar(ConvenioInstitucionEducativa $convenio, string $fecha, string $motivo, int $userId): ConvenioInstitucionEducativa
    {
        if ($convenio->estaTerminado()) {
            throw new ReglaNegocioException('Este convenio ya se dio por terminado.');
        }
        if ($convenio->vigente_hasta && $convenio->vigente_hasta->lt($fecha)) {
            throw new ReglaNegocioException('El convenio vence antes de esa fecha: no hace falta terminarlo.');
        }

        $convenio->update([
            'terminado_en'       => $fecha,
            'motivo_terminacion' => trim($motivo),
            'terminado_por'      => $userId,
            'updated_by'         => $userId,
        ]);

        return $convenio->fresh(self::RELACIONES);
    }

    private static function textoONulo(mixed $valor): ?string
    {
        return filled($valor) ? trim((string) $valor) : null;
    }
}
