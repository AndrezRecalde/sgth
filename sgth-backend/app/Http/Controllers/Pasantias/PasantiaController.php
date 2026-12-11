<?php

namespace App\Http\Controllers\Pasantias;

use App\Enums\ModalidadPasantia;
use App\Enums\SituacionPasantia;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\AmpliarPasantiaRequest;
use App\Http\Requests\Pasantias\AnularPasantiaRequest;
use App\Http\Requests\Pasantias\CorregirPasanteRequest;
use App\Http\Requests\Pasantias\CorregirPasantiaRequest;
use App\Http\Requests\Pasantias\RegistrarPasantiaRequest;
use App\Http\Resources\Pasantias\PasanteResource;
use App\Http\Resources\Pasantias\PasantiaDetalleResource;
use App\Http\Resources\Pasantias\PasantiaResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\Servidor;
use App\Models\Pasantias\Pasante;
use App\Models\Pasantias\Pasantia;
use App\Services\Pasantias\PasantiaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Las pasantías y sus estudiantes (docs/diseno-pasantias.md, 6.3 y 6.4). */
class PasantiaController extends Controller
{
    public function __construct(private PasantiaService $pasantias)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            ...self::reglasDeLosFiltros(),
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $pagina = $this->pasantias->listar($filtros);

        return ApiResponse::paginadoDe(
            $pagina,
            PasantiaResource::collection($pagina->getCollection())->resolve($request),
            'Pasantías.',
        );
    }

    /**
     * Los filtros del listado. Los usa también su Excel
     * (ReportesPasantiasController), para que salga lo mismo que se ve.
     *
     * @return array<string, mixed>
     */
    public static function reglasDeLosFiltros(): array
    {
        return [
            'buscar'                   => ['nullable', 'string', 'max:100'],
            'situacion'                => ['nullable', Rule::enum(SituacionPasantia::class)],
            'modalidad'                => ['nullable', Rule::enum(ModalidadPasantia::class)],
            'institucion_educativa_id' => ['nullable', 'integer'],
            'convenio_id'              => ['nullable', 'integer'],
            'unidad_administrativa_id' => ['nullable', 'integer'],
            'desde'                    => ['nullable', 'date'],
            'hasta'                    => ['nullable', 'date'],
        ];
    }

    /**
     * Lo que se sabe de un documento antes de registrar: el estudiante, si ya
     * vino, y sus pasantías. Si es de un servidor con vínculo vigente, lo dice.
     */
    public function buscarPasante(Request $request): JsonResponse
    {
        $numero = $request->validate(['numero_documento' => ['required', 'string', 'max:20']])['numero_documento'];
        $encontrado = $this->pasantias->buscarPorDocumento($numero);
        $servidor = $encontrado['servidor'];

        return ApiResponse::ok([
            'pasante'   => $encontrado['pasante'] ? (new PasanteResource($encontrado['pasante']))->resolve($request) : null,
            // Solo el nombre: basta para que Talento Humano reconozca a quién es.
            'servidor'  => $servidor instanceof Servidor ? PasantiaResource::nombreDe($servidor) : null,
            'pasantias' => PasantiaResource::collection($encontrado['pasantias'])->resolve($request),
        ], 'Estudiante.');
    }

    public function store(RegistrarPasantiaRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $pasantia = $this->pasantias->registrar($datos['pasante'], collect($datos)->except('pasante')->all(), $request->user()->id);

        return ApiResponse::ok($this->ficha($pasantia, $request), 'Pasantía registrada.', 201);
    }

    public function show(Request $request, Pasantia $pasantia): JsonResponse
    {
        return ApiResponse::ok($this->ficha($pasantia, $request), 'Pasantía.');
    }

    public function update(CorregirPasantiaRequest $request, Pasantia $pasantia): JsonResponse
    {
        $pasantia = $this->pasantias->corregir($pasantia, $request->validated(), $request->user()->id);

        return ApiResponse::ok($this->ficha($pasantia, $request), 'Pasantía corregida.');
    }

    public function corregirPasante(CorregirPasanteRequest $request, Pasante $pasante): JsonResponse
    {
        $pasante = $this->pasantias->corregirPasante($pasante, $request->validated('pasante'), $request->user()->id);

        return ApiResponse::ok((new PasanteResource($pasante))->resolve($request), 'Datos del estudiante corregidos.');
    }

    /** Los servidores que pueden ser tutores: los de la unidad y sus dependencias. */
    public function tutores(Request $request, Pasantia $pasantia): JsonResponse
    {
        $tutores = $this->pasantias->tutoresPosibles($pasantia)->map(fn (Servidor $s) => [
            'id'     => $s->id,
            'nombre' => PasantiaResource::nombreDe($s),
            'unidad' => $s->unidadAdministrativa?->nombre,
        ])->values()->all();

        return ApiResponse::ok($tutores, 'Servidores que pueden ser tutores.');
    }

    public function designarTutor(Request $request, Pasantia $pasantia): JsonResponse
    {
        $servidorId = $request->validate(
            ['tutor_servidor_id' => ['required', 'integer']],
            [],
            ['tutor_servidor_id' => 'tutor'],
        )['tutor_servidor_id'];

        $pasantia = $this->pasantias->designarTutor($pasantia, (int) $servidorId, $request->user()->id);

        return ApiResponse::ok($this->ficha($pasantia, $request), 'Tutor designado.');
    }

    public function ampliar(AmpliarPasantiaRequest $request, Pasantia $pasantia): JsonResponse
    {
        $pasantia = $this->pasantias->ampliar(
            $pasantia, $request->validated('fecha_fin_prevista'), $request->validated('motivo'), $request->user()->id,
        );

        return ApiResponse::ok($this->ficha($pasantia, $request), 'Plazo ampliado.');
    }

    /** La salida del IESS, también con la pasantía cerrada o terminada. */
    public function salidaIess(Request $request, Pasantia $pasantia): JsonResponse
    {
        $fecha = $request->validate(
            ['iess_salida' => ['required', 'date']],
            [],
            ['iess_salida' => 'aviso de salida del IESS'],
        )['iess_salida'];

        $pasantia = $this->pasantias->anotarSalidaIess($pasantia, $fecha, $request->user()->id);

        return ApiResponse::ok($this->ficha($pasantia, $request), 'Salida del IESS anotada.');
    }

    public function anular(AnularPasantiaRequest $request, Pasantia $pasantia): JsonResponse
    {
        $pasantia = $this->pasantias->anular($pasantia, $request->validated('motivo'), $request->user()->id);

        return ApiResponse::ok($this->ficha($pasantia, $request), 'Pasantía anulada.');
    }

    /** @return array<string, mixed> */
    private function ficha(Pasantia $pasantia, Request $request): array
    {
        $pasantia->loadMissing([...PasantiaService::RELACIONES, 'documentos', 'cerradaPor.servidor']);

        return (new PasantiaDetalleResource($pasantia))->resolve($request);
    }
}
