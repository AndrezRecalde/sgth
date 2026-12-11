<?php

namespace App\Services\Pasantias;

use App\Enums\EstadoPasantia;
use App\Enums\ModalidadPasantia;
use App\Enums\SituacionPasantia;
use App\Exceptions\ReglaNegocioException;
use App\Models\Expediente\Servidor;
use App\Models\Pasantias\Pasante;
use App\Models\Pasantias\Pasantia;
use App\Services\Estructura\ArbolUnidades;
use App\Services\Estructura\FirmanteOrganigramaService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El registro de las pasantías (docs/diseno-pasantias.md, 6.3 y 6.4): alta,
 * corrección, tutor, ampliación del plazo y anulación. Las reglas por
 * modalidad están en `ReglasPasantia`.
 */
class PasantiaService
{
    public const RELACIONES = [
        'pasante',
        'institucion:id,nombre,siglas',
        'convenio:id,numero,institucion_educativa_id',
        'unidad:id,nombre',
        'tutor:id,cedula,nombre,segundo_nombre,apellido,segundo_apellido',
    ];

    public function __construct(
        private ReglasPasantia $reglas,
        private FirmanteOrganigramaService $organigrama,
        private AsistenciaPasantia $asistencia,
    ) {
    }

    /**
     * Lo que el tutor atiende en «Mis pasantes» (docs/diseno-pasantias.md,
     * 6.5): sus pasantías registradas y las terminadas a las que todavía les
     * falta confirmar algún mes (revisión del #768). Lo usan la lista y el
     * contador que muestra el menú. Sin vínculo vigente ya no es tutor de
     * nadie, como en `PasantiaPolicy` (segunda revisión del #764).
     *
     * @param  list<string>  $relaciones
     * @return Collection<int, Pasantia>
     */
    public function delTutor(int $servidorId, array $relaciones = []): Collection
    {
        if (! Servidor::whereKey($servidorId)->whereHas('contratos', fn (Builder $q) => $q->where('estado', 'vigente'))->exists()) {
            return collect();
        }

        return Pasantia::query()
            ->where('tutor_servidor_id', $servidorId)
            ->whereIn('estado', [EstadoPasantia::REGISTRADA->value, EstadoPasantia::TERMINADA->value])
            ->with([...$relaciones, 'meses'])
            ->orderBy('fecha_inicio')
            ->orderBy('id')
            ->get()
            ->filter(fn (Pasantia $p) => $p->estaRegistrada() || $this->asistencia->esperaAsistencia($p))
            ->values();
    }

    /**
     * Lo que se sabe de un documento antes de registrar: el estudiante, si ya
     * vino; sus pasantías; y si es de un servidor con vínculo vigente, que no
     * se registra (diseño, 5.1).
     *
     * @return array{pasante: ?Pasante, servidor: ?Servidor, pasantias: Collection<int, Pasantia>}
     */
    public function buscarPorDocumento(string $numero): array
    {
        $numero = trim($numero);
        $pasante = Pasante::where('numero_documento', $numero)->first();

        return [
            'pasante'   => $pasante,
            'servidor'  => $this->servidorVigente($numero),
            'pasantias' => $pasante
                ? $pasante->pasantias()->with(self::RELACIONES)->orderByDesc('fecha_inicio')->orderByDesc('id')->get()
                : collect(),
        ];
    }

    /**
     * Las más nuevas primero. La unidad incluye las que dependen de ella, y el
     * período trae las que se cruzan con él.
     *
     * @param  array<string, mixed>  $filtros
     */
    public function listar(array $filtros): LengthAwarePaginator
    {
        return $this->consulta($filtros)->paginate(min((int) ($filtros['per_page'] ?? 15), 100));
    }

    /**
     * La consulta del listado, sin paginar: la usa también su Excel, para que
     * salgan las mismas filas que se ven con esos filtros.
     *
     * @param  array<string, mixed>  $filtros
     */
    public function consulta(array $filtros): Builder
    {
        $situacion = SituacionPasantia::tryFrom((string) ($filtros['situacion'] ?? ''));

        return Pasantia::query()
            ->with(self::RELACIONES)
            ->when($situacion, fn (Builder $q) => $q->enSituacion($situacion))
            ->when(filled($filtros['modalidad'] ?? null), fn (Builder $q) => $q->where('modalidad', $filtros['modalidad']))
            ->when(filled($filtros['institucion_educativa_id'] ?? null),
                fn (Builder $q) => $q->where('institucion_educativa_id', $filtros['institucion_educativa_id']))
            ->when(filled($filtros['convenio_id'] ?? null), fn (Builder $q) => $q->where('convenio_id', $filtros['convenio_id']))
            ->when(filled($filtros['unidad_administrativa_id'] ?? null), fn (Builder $q) => $q->whereIn(
                'unidad_administrativa_id', ArbolUnidades::conDescendientes((int) $filtros['unidad_administrativa_id'])
            ))
            ->when(filled($filtros['desde'] ?? null), fn (Builder $q) => $q->whereRaw('COALESCE(fecha_fin_real, fecha_fin_prevista) >= ?', [$filtros['desde']]))
            ->when(filled($filtros['hasta'] ?? null), fn (Builder $q) => $q->whereDate('fecha_inicio', '<=', $filtros['hasta']))
            ->when(filled($filtros['buscar'] ?? null), function (Builder $q) use ($filtros) {
                // Un «%» o un «_» se buscan tal cual, no como comodines.
                $texto = '%'.addcslashes(mb_strtolower(trim((string) $filtros['buscar'])), '%_\\').'%';
                $q->whereHas('pasante', fn (Builder $p) => $p->where(fn (Builder $w) => $w
                    ->whereRaw('LOWER(numero_documento) LIKE ?', [$texto])
                    ->orWhereRaw("LOWER(apellidos || ' ' || nombres) LIKE ?", [$texto])
                    ->orWhereRaw("LOWER(nombres || ' ' || apellidos) LIKE ?", [$texto])));
            })
            ->orderByDesc('fecha_inicio')
            ->orderByDesc('id');
    }

    /**
     * Registra la pasantía y, si el estudiante es nuevo, al estudiante. Si ya
     * vino antes, sus datos se actualizan con los de ahora. El tutor es el jefe
     * de la unidad (D13).
     *
     * @param  array<string, mixed>  $datosPasante
     * @param  array<string, mixed>  $datos
     */
    public function registrar(array $datosPasante, array $datos, int $userId): Pasantia
    {
        $numero = trim((string) $datosPasante['numero_documento']);

        if ($servidor = $this->servidorVigente($numero)) {
            throw ValidationException::withMessages([
                'pasante.numero_documento' => "Es el documento de {$this->organigrama->nombreCompleto($servidor)}, "
                    .'servidor con vínculo vigente: una práctica no se registra como pasantía. Puede pedir su certificado laboral.',
            ]);
        }

        return DB::transaction(function () use ($numero, $datosPasante, $datos, $userId) {
            // Dos registros del mismo documento a la vez: el segundo espera y ve
            // al estudiante y la pasantía que guardó el primero.
            self::bloquearEstudiante($numero);

            $pasante = Pasante::firstOrNew(['numero_documento' => $numero], ['created_by' => $userId]);
            $pasante->fill([
                ...self::datosDelPasante($datosPasante),
                'tipo_documento' => $datosPasante['tipo_documento'],
                'updated_by'     => $userId,
            ]);

            $this->reglas->validar($datos, $pasante);

            $pasante->save();

            $pasantia = new Pasantia([
                ...self::datosDeLaPasantia($datos),
                'pasante_id'        => $pasante->id,
                'tutor_servidor_id' => $this->jefeDe((int) $datos['unidad_administrativa_id'])?->id,
                'estado'            => EstadoPasantia::REGISTRADA,
                'created_by'        => $userId,
                'updated_by'        => $userId,
            ]);
            $pasantia->save();

            return $pasantia->fresh(self::RELACIONES);
        });
    }

    /**
     * Corrige los datos de la práctica mientras está registrada. Si cambia la
     * unidad, el tutor vuelve a ser el jefe de la nueva.
     *
     * @param  array<string, mixed>  $datos
     */
    public function corregir(Pasantia $pasantia, array $datos, int $userId): Pasantia
    {
        $this->exigirRegistrada($pasantia);

        return DB::transaction(function () use ($pasantia, $datos, $userId) {
            self::bloquearEstudiante($pasantia->pasante->numero_documento);
            $this->reglas->validar($datos, $pasantia->pasante, $pasantia);

            $pasantia->fill([...self::datosDeLaPasantia($datos), 'updated_by' => $userId]);

            if ($pasantia->isDirty('unidad_administrativa_id')) {
                $pasantia->fill([
                    'tutor_servidor_id'   => $this->jefeDe((int) $pasantia->unidad_administrativa_id)?->id,
                    'tutor_designado_por' => null,
                    'tutor_designado_en'  => null,
                ]);
            }

            $pasantia->save();

            return $pasantia->fresh(self::RELACIONES);
        });
    }

    /**
     * Corrige los datos del estudiante. Sirven para todas sus pasantías, así
     * que no se cambia el documento: con otro documento es otra persona.
     *
     * @param  array<string, mixed>  $datos
     */
    public function corregirPasante(Pasante $pasante, array $datos, int $userId): Pasante
    {
        $pasante->fill([...self::datosDelPasante($datos), 'updated_by' => $userId]);

        $errorRepresentante = $this->reglas->errorDelRepresentante($pasante);
        if ($errorRepresentante) {
            throw ValidationException::withMessages(['pasante.representante_nombre' => $errorRepresentante]);
        }

        $pasante->save();

        return $pasante;
    }

    /**
     * Los que pueden ser tutores: servidores con vínculo vigente en la unidad
     * de la pasantía o en las que dependen de ella (diseño, 6.4).
     *
     * @return Collection<int, Servidor>
     */
    public function tutoresPosibles(Pasantia $pasantia): Collection
    {
        return Servidor::query()
            ->select('id', 'cedula', 'nombre', 'segundo_nombre', 'apellido', 'segundo_apellido', 'unidad_administrativa_id')
            ->whereIn('unidad_administrativa_id', ArbolUnidades::conDescendientes((int) $pasantia->unidad_administrativa_id))
            ->whereHas('contratos', fn (Builder $q) => $q->vigente())
            ->with('unidadAdministrativa:id,nombre')
            ->orderBy('apellido')->orderBy('nombre')->orderBy('id')
            ->get();
    }

    /** Talento Humano designa al tutor; queda quién y cuándo (D13). */
    public function designarTutor(Pasantia $pasantia, int $servidorId, int $userId): Pasantia
    {
        $this->exigirRegistrada($pasantia);

        if (! $this->tutoresPosibles($pasantia)->contains('id', $servidorId)) {
            throw ValidationException::withMessages([
                'tutor_servidor_id' => 'El tutor tiene que ser un servidor con vínculo vigente en la unidad o en las que dependen de ella.',
            ]);
        }

        $pasantia->update([
            'tutor_servidor_id'   => $servidorId,
            'tutor_designado_por' => $userId,
            'tutor_designado_en'  => now(),
            'updated_by'          => $userId,
        ]);

        return $pasantia->fresh(self::RELACIONES);
    }

    /** Amplía la fecha de fin prevista, con las mismas reglas del registro. */
    public function ampliar(Pasantia $pasantia, string $fecha, string $motivo, int $userId): Pasantia
    {
        $this->exigirRegistrada($pasantia);

        if (Carbon::parse($fecha)->lte($pasantia->fecha_fin_prevista)) {
            throw ValidationException::withMessages([
                'fecha_fin_prevista' => 'Para ampliar el plazo, la nueva fecha tiene que ser posterior al '
                    .$pasantia->fecha_fin_prevista->format('d/m/Y').'.',
            ]);
        }

        return DB::transaction(function () use ($pasantia, $fecha, $motivo, $userId) {
            self::bloquearEstudiante($pasantia->pasante->numero_documento);

            try {
                $this->reglas->validar([...$this->datosActuales($pasantia), 'fecha_fin_prevista' => $fecha], $pasantia->pasante, $pasantia);
            } catch (ValidationException $e) {
                // El pedido solo trae la fecha: lo que la impide (el convenio que
                // no llega, otra pasantía que se cruza) va bajo ella. Con otra
                // clave, el modal no tenía dónde mostrarlo (revisión del #761).
                throw ValidationException::withMessages([
                    'fecha_fin_prevista' => collect($e->errors())->flatten()->unique()->implode(' '),
                ]);
            }

            $anterior = $pasantia->fecha_fin_prevista->toDateString();
            $pasantia->update(['fecha_fin_prevista' => $fecha, 'updated_by' => $userId]);

            activity()->performedOn($pasantia)
                ->withProperties(['anterior' => $anterior, 'nueva' => $fecha, 'motivo' => trim($motivo)])
                ->log('Plazo ampliado');

            return $pasantia->fresh(self::RELACIONES);
        });
    }

    /**
     * La fecha del aviso de salida del IESS de una pasantía pagada. Ese aviso
     * se da después del último día, así que se anota también con la pasantía
     * cerrada o terminada, que ya no se corrigen (revisión del #768).
     */
    public function anotarSalidaIess(Pasantia $pasantia, string $fecha, int $userId): Pasantia
    {
        if ($pasantia->estado === EstadoPasantia::ANULADA) {
            throw new ReglaNegocioException('Esta pasantía está anulada: ya no se cambia.');
        }
        if (! $pasantia->modalidad->esPagada()) {
            throw new ReglaNegocioException('Solo la pasantía del Ministerio del Trabajo se afilia al IESS.');
        }

        $dia = Carbon::parse($fecha)->startOfDay();
        if ($pasantia->iess_entrada && $dia->lt($pasantia->iess_entrada)) {
            throw ValidationException::withMessages([
                'iess_salida' => 'No puede ser anterior al aviso de entrada, del '.$pasantia->iess_entrada->format('d/m/Y').'.',
            ]);
        }

        $anterior = $pasantia->iess_salida?->toDateString();
        $pasantia->update(['iess_salida' => $dia->toDateString(), 'updated_by' => $userId]);

        activity()->performedOn($pasantia)
            ->withProperties(['anterior' => $anterior, 'nueva' => $dia->toDateString()])
            ->log('Salida del IESS anotada');

        return $pasantia->fresh(self::RELACIONES);
    }

    /** Un registro con error se anula, no se borra: queda quién, cuándo y por qué. */
    public function anular(Pasantia $pasantia, string $motivo, int $userId): Pasantia
    {
        $this->exigirRegistrada($pasantia);

        $pasantia->update([
            'estado'           => EstadoPasantia::ANULADA,
            'motivo_anulacion' => trim($motivo),
            'anulada_por'      => $userId,
            'anulada_en'       => now(),
            'updated_by'       => $userId,
        ]);

        return $pasantia->fresh(self::RELACIONES);
    }

    public function advertencias(Pasantia $pasantia): array
    {
        return $this->reglas->advertencias($pasantia);
    }

    /**
     * El jefe de la unidad: el titular del puesto de jefatura o, si está
     * vacante, quien lo tiene encargado hoy. Un subrogante por vacaciones no
     * se queda con los estudiantes de seis meses.
     */
    private function jefeDe(int $unidadId): ?Servidor
    {
        $jefe = $this->organigrama->jefeDeUnidadEn($unidadId, now()->toDateString());

        if (! $jefe['puesto_id']) {
            return null;
        }

        return $this->organigrama->titularDe($jefe['puesto_id']) ?? $jefe['servidor'];
    }

    /**
     * Ordena lo que toca las fechas de un mismo estudiante: el registro, la
     * corrección y la ampliación; también la confirmación de un mes, el cierre
     * y la terminación, que leen o cambian su período. Sin esto, dos registros
     * a la vez de un documento nuevo chocaban con la clave única (500), dos de
     * uno que ya vino podían dejar pasantías cruzadas (revisión del #761), y
     * confirmar mientras se ampliaba guardaba el período viejo (segunda
     * revisión del #764). Se suelta al terminar la transacción.
     */
    public static function bloquearEstudiante(string $numero): void
    {
        DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ["pasante_{$numero}"]);
    }

    private function servidorVigente(string $numero): ?Servidor
    {
        return Servidor::where('cedula', $numero)
            ->whereHas('contratos', fn (Builder $q) => $q->vigente())
            ->first();
    }

    private function exigirRegistrada(Pasantia $pasantia): void
    {
        if (! $pasantia->estaRegistrada()) {
            throw new ReglaNegocioException('Esta pasantía está '.mb_strtolower($pasantia->estado->etiqueta()).': ya no se cambia.');
        }
    }

    /** @return array<string, mixed> */
    private function datosActuales(Pasantia $pasantia): array
    {
        return [
            'modalidad'                => $pasantia->modalidad->value,
            'institucion_educativa_id' => $pasantia->institucion_educativa_id,
            'convenio_id'              => $pasantia->convenio_id,
            'fecha_inicio'             => $pasantia->fecha_inicio->toDateString(),
            'fecha_fin_prevista'       => $pasantia->fecha_fin_prevista->toDateString(),
            'dias_jornada'             => $pasantia->dias_jornada,
            'hora_entrada'             => substr((string) $pasantia->hora_entrada, 0, 5),
            'hora_salida'              => substr((string) $pasantia->hora_salida, 0, 5),
            'reconocimiento_mensual'   => $pasantia->reconocimiento_mensual,
        ];
    }

    /** @return array<string, mixed> */
    private static function datosDelPasante(array $datos): array
    {
        $discapacidad = (bool) ($datos['tiene_discapacidad'] ?? false);
        $representante = self::texto($datos['representante_nombre'] ?? null);

        // Sin el documento: con otro documento es otra persona.
        return [
            'nombres'                        => self::texto($datos['nombres']),
            'apellidos'                      => self::texto($datos['apellidos']),
            'genero'                         => $datos['genero'],
            'fecha_nacimiento'               => $datos['fecha_nacimiento'],
            'correo'                         => self::texto($datos['correo'] ?? null),
            'telefono'                       => self::texto($datos['telefono'] ?? null),
            'contacto_emergencia_nombre'     => self::texto($datos['contacto_emergencia_nombre'] ?? null),
            'contacto_emergencia_parentesco' => self::texto($datos['contacto_emergencia_parentesco'] ?? null),
            'contacto_emergencia_telefono'   => self::texto($datos['contacto_emergencia_telefono'] ?? null),
            'tiene_discapacidad'             => $discapacidad,
            'tipo_discapacidad'              => $discapacidad ? ($datos['tipo_discapacidad'] ?? null) : null,
            'porcentaje_discapacidad'        => $discapacidad ? ($datos['porcentaje_discapacidad'] ?? null) : null,
            'autoidentificacion_etnica'      => $datos['autoidentificacion_etnica'] ?? null,
            // Sin su nombre no hay representante: lo demás no se guarda suelto.
            'representante_nombre'           => $representante,
            'representante_documento'        => $representante ? self::texto($datos['representante_documento'] ?? null) : null,
            'representante_parentesco'       => $representante ? self::texto($datos['representante_parentesco'] ?? null) : null,
            'representante_telefono'         => $representante ? self::texto($datos['representante_telefono'] ?? null) : null,
        ];
    }

    /**
     * Lo de la pasantía del Ministerio del Trabajo se borra en las prácticas:
     * no se pagan ni se afilian (diseño, 5.2). Y en la del Ministerio no se
     * guardan las horas que pide la institución, porque ahí manda la duración:
     * el formulario esconde el campo, pero conservaba lo escrito antes de
     * cambiar la modalidad (revisión del #761).
     *
     * @return array<string, mixed>
     */
    private static function datosDeLaPasantia(array $datos): array
    {
        $pagada = ModalidadPasantia::from($datos['modalidad'])->esPagada();
        $dias = array_map('intval', $datos['dias_jornada']);
        sort($dias);

        return [
            'modalidad'                   => $datos['modalidad'],
            'institucion_educativa_id'    => (int) $datos['institucion_educativa_id'],
            'convenio_id'                 => $datos['convenio_id'] ?? null,
            'oficio_institucion_numero'   => self::texto($datos['oficio_institucion_numero']),
            'oficio_institucion_fecha'    => $datos['oficio_institucion_fecha'],
            'oficio_institucion_firmante' => self::texto($datos['oficio_institucion_firmante']),
            'oficio_institucion_cargo'    => self::texto($datos['oficio_institucion_cargo']),
            'carrera'                     => self::texto($datos['carrera']),
            'nivel'                       => self::texto($datos['nivel'] ?? null),
            'tutor_academico_nombre'      => self::texto($datos['tutor_academico_nombre'] ?? null),
            'tutor_academico_correo'      => self::texto($datos['tutor_academico_correo'] ?? null),
            'tutor_academico_telefono'    => self::texto($datos['tutor_academico_telefono'] ?? null),
            'unidad_administrativa_id'    => (int) $datos['unidad_administrativa_id'],
            'oficio_aceptacion_quipux'    => self::texto($datos['oficio_aceptacion_quipux'] ?? null),
            'fecha_inicio'                => $datos['fecha_inicio'],
            'fecha_fin_prevista'          => $datos['fecha_fin_prevista'],
            'dias_jornada'                => array_values(array_unique($dias)),
            'hora_entrada'                => $datos['hora_entrada'],
            'hora_salida'                 => $datos['hora_salida'],
            'horas_requeridas'            => $pagada ? null : ($datos['horas_requeridas'] ?? null),
            'actividades_planificadas'    => trim((string) $datos['actividades_planificadas']),
            'reconocimiento_mensual'      => $pagada ? ($datos['reconocimiento_mensual'] ?? null) : null,
            'certificacion_presupuestaria' => $pagada ? self::texto($datos['certificacion_presupuestaria'] ?? null) : null,
            'iess_entrada'                => $pagada ? ($datos['iess_entrada'] ?? null) : null,
            'iess_salida'                 => $pagada ? ($datos['iess_salida'] ?? null) : null,
        ];
    }

    private static function texto(mixed $valor): ?string
    {
        if (! filled($valor)) {
            return null;
        }

        return preg_replace('/\s+/u', ' ', trim((string) $valor));
    }
}
