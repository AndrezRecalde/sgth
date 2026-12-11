<?php

namespace App\Services\Pasantias;

use App\Enums\EstadoPasantia;
use App\Enums\ModalidadPasantia;
use App\Enums\SituacionConvenio;
use App\Enums\SituacionPasantia;
use App\Http\Resources\Pasantias\PasantiaResource;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Models\Pasantias\Pasante;
use App\Models\Pasantias\Pasantia;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;

/**
 * Los reportes de pasantías (docs/diseno-pasantias.md, 6.10 y anexo C): las
 * tarjetas del listado, las filas de sus Excel y los indicadores. Ninguno
 * cuenta las anuladas, que son registros con error.
 *
 * Las horas y el porcentaje salen de `AsistenciaPasantia::resumen`, la misma
 * regla del avance, el cierre y el certificado: solo lo confirmado cuenta.
 */
class ReportesPasantias
{
    private const RELACIONES = [
        'pasante', 'institucion', 'convenio:id,numero', 'unidad:id,nombre',
        'tutor:id,nombre,segundo_nombre,apellido,segundo_apellido', 'meses',
    ];

    public function __construct(private AsistenciaPasantia $asistencia)
    {
    }

    /**
     * Las tarjetas de arriba del listado: cuántas hay en cada situación que
     * pide algo de Talento Humano, cuántas no tienen tutor y los convenios que
     * vencen en los próximos 60 días.
     *
     * @return array{en_curso: int, por_iniciar: int, por_cerrar: int, sin_tutor: int, convenios_por_vencer: int}
     */
    public function tarjetas(?CarbonInterface $hoy = null): array
    {
        $dia = Carbon::parse($hoy ?? now())->toDateString();
        $cuantas = fn (SituacionPasantia $s) => Pasantia::query()->enSituacion($s, $dia)->count();

        return [
            'en_curso'             => $cuantas(SituacionPasantia::EN_CURSO),
            'por_iniciar'          => $cuantas(SituacionPasantia::POR_INICIAR),
            'por_cerrar'           => $cuantas(SituacionPasantia::POR_CERRAR),
            'sin_tutor'            => Pasantia::query()->where('estado', EstadoPasantia::REGISTRADA->value)
                ->whereNull('tutor_servidor_id')->count(),
            // Son pocos: la regla de «por vencer» vive en el modelo y se usa tal cual.
            'convenios_por_vencer' => ConvenioInstitucionEducativa::query()->get()
                ->filter(fn (ConvenioInstitucionEducativa $c) => $c->situacionEn($dia) === SituacionConvenio::POR_VENCER)
                ->count(),
        ];
    }

    /**
     * Las pasantías que se cruzan con el período, de las modalidades elegidas
     * (sin ninguna, todas), por apellidos y nombres, con el `id` de desempate.
     *
     * @param  list<string>  $modalidades
     * @return Collection<int, Pasantia>
     */
    public function delPeriodo(string $desde, string $hasta, array $modalidades = []): Collection
    {
        $orden = fn (string $columna) => Pasante::select($columna)->whereColumn('pasantes.id', 'pasantias.pasante_id');

        return Pasantia::query()
            ->with(self::RELACIONES)
            ->where('estado', '!=', EstadoPasantia::ANULADA->value)
            ->whereDate('fecha_inicio', '<=', $hasta)
            ->whereRaw('COALESCE(fecha_fin_real, fecha_fin_prevista) >= ?', [$desde])
            ->when($modalidades !== [], fn ($q) => $q->whereIn('modalidad', $modalidades))
            ->orderBy($orden('apellidos'))
            ->orderBy($orden('nombres'))
            ->orderBy('id')
            ->get();
    }

    /**
     * Las filas del listado de pasantías, en el orden de la pantalla.
     *
     * @param  Collection<int, Pasantia>  $pasantias
     * @return list<list<mixed>>
     */
    public function filasListado(Collection $pasantias, ?CarbonInterface $hoy = null): array
    {
        $pasantias->loadMissing(self::RELACIONES);

        return $pasantias->values()->map(function (Pasantia $p, int $i) use ($hoy) {
            $resumen = $this->asistencia->resumen($p);

            return [
                $i + 1,
                $p->pasante->numero_documento,
                $p->pasante->apellidos,
                $p->pasante->nombres,
                $p->modalidad->etiqueta(),
                $p->institucion?->nombre,
                $p->carrera,
                $p->unidad?->nombre,
                PasantiaResource::nombreDe($p->tutor) ?? '',
                self::fecha($p->fecha_inicio),
                self::fecha($p->fechaFin()),
                $p->situacionEn($hoy)->etiqueta(),
                $resumen['horas'],
                $resumen['porcentaje'] ?? '',
            ];
        })->all();
    }

    /**
     * Las filas de la hoja «Pasantes» del anexo C, con sus 28 columnas.
     *
     * @param  Collection<int, Pasantia>  $pasantias
     * @return list<list<mixed>>
     */
    public function filasMinisterio(Collection $pasantias, ?CarbonInterface $hoy = null): array
    {
        return $pasantias->values()->map(function (Pasantia $p, int $i) use ($hoy) {
            $e = $p->pasante;
            $pagada = $p->modalidad->esPagada();
            $resumen = $this->asistencia->resumen($p);

            return [
                $i + 1,
                $e->tipo_documento === 'cedula' ? 'Cédula' : 'Pasaporte',
                $e->numero_documento,
                $e->apellidos,
                $e->nombres,
                self::genero($e->genero),
                $e->fecha_nacimiento ? self::fecha($e->fecha_nacimiento) : '',
                $e->tiene_discapacidad ? 'Sí' : 'No',
                $e->tiene_discapacidad
                    ? trim(($e->tipo_discapacidad?->etiqueta() ?? '').($e->porcentaje_discapacidad ? ", {$e->porcentaje_discapacidad} %" : ''), ', ')
                    : '',
                $e->autoidentificacion_etnica?->etiqueta() ?? '',
                $p->institucion?->nombre,
                $p->institucion?->tipo?->etiqueta() ?? '',
                $p->carrera,
                $p->nivel ?? '',
                $p->modalidad->etiqueta(),
                $p->convenio?->numero ?? '',
                $p->unidad?->nombre,
                PasantiaResource::nombreDe($p->tutor) ?? '',
                self::fecha($p->fecha_inicio),
                self::fecha($p->fechaFin()),
                $p->horasDiarias(),
                CertificadoPasantiaService::horario([
                    'dias_jornada' => $p->dias_jornada,
                    'hora_entrada' => substr((string) $p->hora_entrada, 0, 5),
                    'hora_salida'  => substr((string) $p->hora_salida, 0, 5),
                ]),
                $pagada && $p->reconocimiento_mensual !== null ? (float) $p->reconocimiento_mensual : '',
                $pagada && $p->iess_entrada ? self::fecha($p->iess_entrada) : '',
                $pagada && $p->iess_salida ? self::fecha($p->iess_salida) : '',
                $p->situacionEn($hoy)->etiqueta(),
                $resumen['horas'],
                $resumen['porcentaje'] ?? '',
            ];
        })->all();
    }

    /**
     * Cuántos estudiantes hay en cada grupo. Se cuenta a la persona, no a la
     * pasantía: quien hizo dos en el período cuenta una vez en cada grupo.
     *
     * @param  Collection<int, Pasantia>  $pasantias
     * @return list<array{clave: string, titulo: string, filas: list<array{etiqueta: string, total: int}>}>
     */
    public function indicadores(Collection $pasantias): array
    {
        $grupos = [
            'modalidad'    => ['Modalidad', fn (Pasantia $p) => $p->modalidad->etiqueta()],
            'institucion'  => ['Institución educativa', fn (Pasantia $p) => $p->institucion?->nombre ?? 'Sin dato'],
            'unidad'       => ['Unidad administrativa', fn (Pasantia $p) => $p->unidad?->nombre ?? 'Sin dato'],
            'carrera'      => ['Carrera', fn (Pasantia $p) => trim((string) $p->carrera) ?: 'Sin dato'],
            'genero'       => ['Género', fn (Pasantia $p) => self::genero($p->pasante->genero) ?: 'Sin dato'],
            'discapacidad' => ['Discapacidad', fn (Pasantia $p) => $p->pasante->tiene_discapacidad ? 'Con discapacidad' : 'Sin discapacidad'],
            'etnia'        => ['Autoidentificación étnica', fn (Pasantia $p) => $p->pasante->autoidentificacion_etnica?->etiqueta() ?? 'Sin dato'],
        ];

        return collect($grupos)->map(fn (array $grupo, string $clave) => [
            'clave'  => $clave,
            'titulo' => $grupo[0],
            'filas'  => $pasantias
                ->groupBy($grupo[1])
                ->map(fn (Collection $deEse, int|string $etiqueta) => [
                    'etiqueta' => (string) $etiqueta,
                    'total'    => $deEse->pluck('pasante_id')->unique()->count(),
                ])
                ->sortBy([['total', 'desc'], ['etiqueta', 'asc']])
                ->values()
                ->all(),
        ])->values()->all();
    }

    /**
     * Las cinco líneas de arriba del Excel del Ministerio (anexo C): el título,
     * quién recibe, quién responde, el período con las modalidades, y quién
     * lo generó y cuándo.
     *
     * @param  list<string>  $modalidades
     * @return list<string>
     */
    public static function encabezado(string $titulo, string $desde, string $hasta, array $modalidades, ?User $usuario): array
    {
        $etiquetas = array_map(fn (string $m) => ModalidadPasantia::from($m)->etiqueta(), $modalidades);

        return [
            $titulo,
            'Institución receptora: Gobierno Autónomo Descentralizado Provincial de Esmeraldas',
            'Unidad responsable: Dirección de Talento Humano',
            'Período: del '.Carbon::parse($desde)->format('d/m/Y').' al '.Carbon::parse($hasta)->format('d/m/Y')
                .' · Modalidades: '.($etiquetas === [] ? 'todas' : implode(', ', $etiquetas)),
            self::generado($usuario),
        ];
    }

    /** «Generado el 10/12/2026 15:30 por Analista Luis». */
    public static function generado(?User $usuario): string
    {
        $quien = $usuario ? (PasantiaResource::nombreDe($usuario->servidor) ?? $usuario->name) : null;

        return 'Generado el '.now()->format('d/m/Y H:i').($quien ? " por {$quien}" : '');
    }

    /** Masculino, Femenino u Otro, como se guarda en el servidor. */
    public static function genero(?string $genero): string
    {
        return $genero ? mb_convert_case($genero, MB_CASE_TITLE, 'UTF-8') : '';
    }

    /** La fecha como número de serie de Excel, para que se ordene y filtre como fecha. */
    public static function fecha(CarbonInterface $fecha): float
    {
        return (float) FechaExcel::PHPToExcel(Carbon::parse($fecha)->startOfDay());
    }
}
