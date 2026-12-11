<?php

namespace App\Http\Controllers\Pasantias;

use App\Enums\ModalidadPasantia;
use App\Enums\SituacionPasantia;
use App\Exports\Pasantias\LibroPasantiasExport;
use App\Exports\Pasantias\TablaPasantiasExport as Tabla;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\FiltrosPasantiasRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Models\Pasantias\InstitucionEducativa;
use App\Services\Pasantias\PasantiaService;
use App\Services\Pasantias\ReportesPasantias;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Los reportes de pasantías (docs/diseno-pasantias.md, 6.10): las tarjetas
 * del listado, su Excel, el Excel para el Ministerio del Trabajo (anexo C) y
 * los indicadores. Con `ver-pasantias`: el auditor también los consulta. El
 * historial por cédula es `pasantes/buscar`, que ya trae las anuladas.
 */
class ReportesPasantiasController extends Controller
{
    private const COLUMNAS_LISTADO = [
        'N.º', 'Número de documento', 'Apellidos', 'Nombres', 'Modalidad', 'Institución educativa', 'Carrera',
        'Unidad administrativa', 'Tutor institucional', 'Desde', 'Hasta', 'Situación', 'Horas cumplidas', 'Asistencia (%)',
    ];

    private const COLUMNAS_MINISTERIO = [
        'N.º', 'Tipo de documento', 'Número de documento', 'Apellidos', 'Nombres', 'Género', 'Fecha de nacimiento',
        'Discapacidad', 'Tipo y grado de discapacidad', 'Autoidentificación étnica', 'Institución educativa',
        'Tipo de institución', 'Carrera', 'Nivel o semestre', 'Modalidad', 'N.º de convenio', 'Unidad administrativa',
        'Tutor institucional', 'Fecha de inicio', 'Fecha de fin', 'Horas diarias', 'Horario',
        'Reconocimiento mensual (USD)', 'Aviso de entrada al IESS', 'Aviso de salida del IESS', 'Situación',
        'Horas cumplidas', 'Asistencia (%)',
    ];

    /** Los grupos de la hoja «Resumen» del anexo C. */
    private const GRUPOS_RESUMEN = ['modalidad', 'institucion', 'genero', 'discapacidad', 'etnia'];

    public function __construct(private ReportesPasantias $reportes, private PasantiaService $pasantias)
    {
    }

    public function tarjetas(): JsonResponse
    {
        return ApiResponse::ok($this->reportes->tarjetas(), 'Pasantías en cifras.');
    }

    /** El listado, con los filtros de la pantalla y sin paginar. */
    public function listado(FiltrosPasantiasRequest $request): BinaryFileResponse
    {
        $filtros = $request->validated();
        $pasantias = $this->pasantias->consulta($filtros)->get();

        return Excel::download(new Tabla(
            'Pasantías',
            [
                'Pasantías y prácticas preprofesionales',
                'Filtros: '.$this->describir($filtros),
                ReportesPasantias::generado($request->user()),
            ],
            self::COLUMNAS_LISTADO,
            $this->reportes->filasListado($pasantias),
            [2 => Tabla::TEXTO, 10 => Tabla::FECHA, 11 => Tabla::FECHA, 13 => Tabla::DECIMAL, 14 => Tabla::DECIMAL],
            [1 => 6, 2 => 14, 3 => 22, 4 => 22, 5 => 31, 6 => 34, 7 => 30, 8 => 36, 9 => 28, 10 => 11, 11 => 11, 12 => 14, 13 => 10, 14 => 11],
        ), 'pasantias_'.now()->toDateString().'.xlsx');
    }

    /** El listado para el Ministerio del Trabajo (anexo C): «Pasantes» y «Resumen». */
    public function ministerio(Request $request): BinaryFileResponse
    {
        ['desde' => $desde, 'hasta' => $hasta, 'modalidades' => $modalidades] = $this->periodo($request);
        $pasantias = $this->reportes->delPeriodo($desde, $hasta, $modalidades);
        $encabezado = ReportesPasantias::encabezado('Listado de pasantes y practicantes', $desde, $hasta, $modalidades, $request->user());

        $resumen = [];
        foreach ($this->reportes->indicadores($pasantias) as $grupo) {
            if (in_array($grupo['clave'], self::GRUPOS_RESUMEN, true)) {
                foreach ($grupo['filas'] as $fila) {
                    $resumen[] = [$grupo['titulo'], $fila['etiqueta'], $fila['total']];
                }
            }
        }
        if ($resumen !== []) {
            $resumen[] = ['Total', 'Estudiantes distintos', $pasantias->pluck('pasante_id')->unique()->count()];
        }

        return Excel::download(new LibroPasantiasExport([
            new Tabla('Pasantes', $encabezado, self::COLUMNAS_MINISTERIO, $this->reportes->filasMinisterio($pasantias), [
                3 => Tabla::TEXTO, 7 => Tabla::FECHA, 19 => Tabla::FECHA, 20 => Tabla::FECHA, 21 => Tabla::DECIMAL,
                23 => Tabla::DINERO, 24 => Tabla::FECHA, 25 => Tabla::FECHA, 27 => Tabla::DECIMAL, 28 => Tabla::DECIMAL,
            ], [
                1 => 6, 2 => 11, 3 => 14, 4 => 22, 5 => 22, 6 => 11, 7 => 12, 8 => 13, 9 => 24, 10 => 17, 11 => 34,
                12 => 18, 13 => 30, 14 => 16, 15 => 31, 16 => 18, 17 => 36, 18 => 28, 19 => 11, 20 => 11, 21 => 8,
                22 => 32, 23 => 13, 24 => 12, 25 => 12, 26 => 14, 27 => 10, 28 => 11,
            ], 'Ninguna pasantía se cruza con el período.'),
            new Tabla('Resumen', $encabezado, ['Grupo', 'Valor', 'Estudiantes'], $resumen,
                [3 => Tabla::ENTERO], [1 => 26, 2 => 44, 3 => 12], 'Ninguna pasantía se cruza con el período.'),
        ]), "pasantes_{$desde}_{$hasta}.xlsx");
    }

    /**
     * Cuántos estudiantes hay por modalidad, institución, unidad y carrera, y
     * por género, discapacidad y autoidentificación étnica (LOSEP, art. 59).
     */
    public function indicadores(Request $request): JsonResponse
    {
        ['desde' => $desde, 'hasta' => $hasta, 'modalidades' => $modalidades] = $this->periodo($request);
        $pasantias = $this->reportes->delPeriodo($desde, $hasta, $modalidades);

        return ApiResponse::ok([
            'desde'       => $desde,
            'hasta'       => $hasta,
            'pasantias'   => $pasantias->count(),
            'estudiantes' => $pasantias->pluck('pasante_id')->unique()->count(),
            'grupos'      => $this->reportes->indicadores($pasantias),
        ], 'Indicadores de pasantías.');
    }

    /** @return array{desde: string, hasta: string, modalidades: list<string>} */
    private function periodo(Request $request): array
    {
        $datos = $request->validate([
            'desde'         => ['required', 'date'],
            'hasta'         => ['required', 'date', 'after_or_equal:desde'],
            'modalidades'   => ['nullable', 'array'],
            'modalidades.*' => [Rule::enum(ModalidadPasantia::class)],
        ], [], ['desde' => 'desde', 'hasta' => 'hasta', 'modalidades' => 'modalidades']);

        return [
            'desde'       => Carbon::parse($datos['desde'])->toDateString(),
            'hasta'       => Carbon::parse($datos['hasta'])->toDateString(),
            'modalidades' => array_values(array_unique($datos['modalidades'] ?? [])),
        ];
    }

    /** «Situación: En curso · Modalidad: …», o «ninguno». */
    private function describir(array $filtros): string
    {
        $partes = array_filter([
            filled($filtros['buscar'] ?? null) ? 'Búsqueda: «'.trim($filtros['buscar']).'»' : null,
            filled($filtros['situacion'] ?? null) ? 'Situación: '.SituacionPasantia::from($filtros['situacion'])->etiqueta() : null,
            filled($filtros['modalidad'] ?? null) ? 'Modalidad: '.ModalidadPasantia::from($filtros['modalidad'])->etiqueta() : null,
            filled($filtros['institucion_educativa_id'] ?? null)
                ? 'Institución: '.(InstitucionEducativa::find($filtros['institucion_educativa_id'])?->nombre ?? '—') : null,
            filled($filtros['convenio_id'] ?? null)
                ? 'Convenio: '.(ConvenioInstitucionEducativa::find($filtros['convenio_id'])?->numero ?? '—') : null,
            filled($filtros['unidad_administrativa_id'] ?? null)
                ? 'Unidad: '.(UnidadAdministrativa::find($filtros['unidad_administrativa_id'])?->nombre ?? '—').' y las que dependen de ella' : null,
            filled($filtros['desde'] ?? null) ? 'Desde: '.Carbon::parse($filtros['desde'])->format('d/m/Y') : null,
            filled($filtros['hasta'] ?? null) ? 'Hasta: '.Carbon::parse($filtros['hasta'])->format('d/m/Y') : null,
        ]);

        return $partes === [] ? 'ninguno' : implode(' · ', $partes);
    }
}
