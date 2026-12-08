<?php

namespace App\Services\Pasantias;

use App\Enums\EstadoPasantia;
use App\Enums\SituacionConvenio;
use App\Exceptions\ReglaNegocioException;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Models\Pasantias\InstitucionEducativa;
use App\Models\Pasantias\Pasantia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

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

    public const NUMERO_REPETIDO = 'Esa institución ya tiene un convenio con ese número.';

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
                // Un «%» o un «_» se buscan tal cual, no como comodines.
                $texto = '%'.addcslashes(mb_strtolower(trim((string) $filtros['buscar'])), '%_\\').'%';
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

        if ($convenio) {
            $this->exigirQueSigaCubriendoSusPasantias($convenio, $datos);
        }

        $anterior = $convenio?->documento_ruta;
        $nuevo = null;

        try {
            $guardado = DB::transaction(function () use ($datos, $archivo, $convenio, $userId, &$nuevo) {
                $convenio ??= new ConvenioInstitucionEducativa(['created_by' => $userId]);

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
                    $nuevo = $archivo->store('pasantias/convenios', 'local');

                    if (! $nuevo) {
                        throw new ReglaNegocioException('No se pudo guardar el archivo. Inténtelo de nuevo.');
                    }

                    $convenio->documento_ruta = $nuevo;
                    $convenio->documento_nombre = $archivo->getClientOriginalName();
                }

                $convenio->save();

                return $convenio->fresh(self::RELACIONES);
            });
        } catch (Throwable $e) {
            // Si no quedó guardado, el PDF que se subió no tiene dueño
            // (revisión del #758).
            if ($nuevo) {
                Storage::disk('local')->delete($nuevo);
            }

            // Dos a la vez con el mismo número: la validación no alcanzó a verlo.
            throw $e instanceof UniqueConstraintViolationException
                ? ValidationException::withMessages(['numero' => self::NUMERO_REPETIDO])
                : $e;
        }

        // El anterior se borra cuando el nuevo ya quedó guardado.
        if ($nuevo && $anterior && $anterior !== $nuevo) {
            Storage::disk('local')->delete($anterior);
        }

        return $guardado;
    }

    /**
     * Corregir el convenio no puede dejar fuera a las pasantías que se
     * sustentan en él: si cambia la institución, quita una modalidad que alguna
     * tiene o su vigencia ya no cubre sus fechas, no se guarda y se dice
     * cuáles (decidido con el usuario, 2026-12-08). Antes se guardaba, y esas
     * pasantías ya no se podían corregir ni ampliar. Las anuladas no cuentan.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    private function exigirQueSigaCubriendoSusPasantias(ConvenioInstitucionEducativa $convenio, array $datos): void
    {
        $pasantias = $convenio->pasantias()
            ->where('estado', '!=', EstadoPasantia::ANULADA->value)
            ->with('pasante:id,nombres,apellidos')
            ->orderBy('fecha_inicio')
            ->orderBy('id')
            ->get();

        if ($pasantias->isEmpty()) {
            return;
        }

        $modalidades = array_values(array_unique($datos['modalidades']));
        $desde = Carbon::parse($datos['vigente_desde'])->startOfDay();
        $hasta = filled($datos['vigente_hasta'] ?? null) ? Carbon::parse($datos['vigente_hasta'])->startOfDay() : null;

        // Cada campo, con su frase en singular y en plural.
        $casos = [
            'institucion_educativa_id' => [
                ['No se cambia la institución: la usa', 'No se cambia la institución: la usan'],
                (int) $datos['institucion_educativa_id'] !== $convenio->institucion_educativa_id ? $pasantias : collect(),
            ],
            'modalidades' => [
                ['Sin esa modalidad queda fuera', 'Sin esa modalidad quedan fuera'],
                $pasantias->filter(fn (Pasantia $p) => ! in_array($p->modalidad->value, $modalidades, true)),
            ],
            'vigente_desde' => [
                ['Con ese inicio queda fuera', 'Con ese inicio quedan fuera'],
                $pasantias->filter(fn (Pasantia $p) => $p->fecha_inicio->lt($desde)),
            ],
            'vigente_hasta' => [
                ['Con ese fin queda fuera', 'Con ese fin quedan fuera'],
                $hasta ? $pasantias->filter(fn (Pasantia $p) => $p->fechaFin()->gt($hasta)) : collect(),
            ],
        ];

        $errores = [];
        foreach ($casos as $campo => [$frases, $fuera]) {
            if ($fuera->isNotEmpty()) {
                $errores[$campo] = self::quedanFuera($frases, $fuera->values());
            }
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    /**
     * «Con ese fin queda fuera la pasantía de Quiñónez Cortez María José
     * (07/12/2026 – 26/02/2027): corríjala o anúlela primero.» Hasta tres
     * nombres; las demás, «y N más».
     *
     * @param  array{0: string, 1: string}  $frases  en singular y en plural
     * @param  Collection<int, Pasantia>  $pasantias
     */
    private static function quedanFuera(array $frases, Collection $pasantias): string
    {
        $nombres = $pasantias->take(3)->map(fn (Pasantia $p) => $p->pasante->nombreCompleto()
            .' ('.$p->fecha_inicio->format('d/m/Y').' – '.$p->fechaFin()->format('d/m/Y').')');
        $resto = $pasantias->count() - $nombres->count();
        $lista = $resto > 0 ? $nombres->implode(', ')." y {$resto} más" : $nombres->join(', ', ' y ');

        return $pasantias->count() === 1
            ? "{$frases[0]} la pasantía de {$lista}: corríjala o anúlela primero."
            : "{$frases[1]} las pasantías de {$lista}: corríjalas o anúlelas primero.";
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
