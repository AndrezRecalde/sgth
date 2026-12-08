<?php

namespace App\Services\Pasantias;

use App\Enums\EstadoPasantia;
use App\Enums\ModalidadPasantia;
use App\Http\Resources\Pasantias\PasantiaResource;
use App\Models\Expediente\SalarioBasico;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Models\Pasantias\InstitucionEducativa;
use App\Models\Pasantias\Modalidad;
use App\Models\Pasantias\Pasante;
use App\Models\Pasantias\Pasantia;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Lo que una pasantía tiene que cumplir para guardarse, y lo que solo se avisa
 * (docs/diseno-pasantias.md, 6.2 y 6.4). Todo en un lugar: lo usan el
 * registro, la corrección y la ampliación del plazo.
 *
 * La pasantía del Ministerio del Trabajo tiene reglas que impiden guardar
 * (Acuerdo MDT-2017-0109, arts. 9 a 11). En las prácticas la jornada solo se
 * avisa (D5, 2026-12-03). Cada error va a su campo, para que el formulario lo
 * ponga donde está el dato.
 */
class ReglasPasantia
{
    public const MESES_MINIMOS = 3;
    public const MESES_MAXIMOS = 6;
    public const HORAS_DIARIAS_MINIMAS = 4;
    public const HORAS_DIARIAS_MAXIMAS = 6;
    public const HORAS_SEMANALES_MAXIMAS = 30;

    /**
     * @param  array<string, mixed>  $datos  los de la pasantía, ya validados por el request
     * @param  Pasantia|null  $actual  la que se corrige; sin ella, una nueva
     *
     * @throws ValidationException
     */
    public function validar(array $datos, Pasante $pasante, ?Pasantia $actual = null): void
    {
        $modalidad = ModalidadPasantia::from($datos['modalidad']);
        $inicio = Carbon::parse($datos['fecha_inicio'])->startOfDay();
        $fin = Carbon::parse($datos['fecha_fin_prevista'])->startOfDay();
        $errores = [];

        if ($modalidad !== $actual?->modalidad
            && ! Modalidad::where('modalidad', $modalidad->value)->where('activa', true)->exists()) {
            $errores['modalidad'] = 'Talento Humano no recibe hoy esta modalidad: actívela en Convenios.';
        }

        $institucionId = (int) $datos['institucion_educativa_id'];
        if ($institucionId !== $actual?->institucion_educativa_id
            && ! InstitucionEducativa::whereKey($institucionId)->where('activa', true)->exists()) {
            $errores['institucion_educativa_id'] = 'La institución educativa está desactivada.';
        }

        $errorConvenio = $this->errorDelConvenio($datos, $modalidad, $inicio, $fin, $actual);
        if ($errorConvenio) {
            $errores['convenio_id'] = $errorConvenio;
        }

        if ($modalidad->esPagada()) {
            $errores += $this->erroresDelMinisterio($datos, $inicio, $fin);
        }

        $errorRepresentante = $this->errorDelRepresentante($pasante, $inicio, $actual);
        if ($errorRepresentante) {
            $errores['pasante.representante_nombre'] = $errorRepresentante;
        }

        if ($this->seCruza($pasante, $inicio, $fin, $actual)) {
            $errores['fecha_inicio'] = 'El estudiante ya tiene otra pasantía en esas fechas.';
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    /**
     * Si fue menor de edad al empezar cualquiera de sus pasantías, lleva a su
     * representante. Se mide en la más temprana entre `$inicio` (la que se
     * registra o corrige) y las demás no anuladas: los datos del estudiante
     * sirven para todas, así que registrar otra no puede borrarlo (revisión
     * del #761). `$actual` es la que se corrige, que cuenta con su `$inicio`.
     */
    public function errorDelRepresentante(Pasante $pasante, ?Carbon $inicio = null, ?Pasantia $actual = null): ?string
    {
        if (filled($pasante->representante_nombre)) {
            return null;
        }

        $anterior = $pasante->primerInicio($actual);
        $esLaAnterior = $anterior !== null && ($inicio === null || Carbon::parse($anterior)->lt($inicio));
        $desde = $esLaAnterior ? Carbon::parse($anterior) : $inicio;

        if (! $desde || ! $pasante->esMenorEn($desde)) {
            return null;
        }

        return $esLaAnterior
            ? 'Era menor de edad al empezar su pasantía del '.$desde->format('d/m/Y').': registre a su representante.'
            : 'Es menor de edad al empezar: registre a su representante.';
    }

    /**
     * Lo que conviene revisar pero no impide guardar. De una registrada, todo;
     * de una cerrada o terminada, solo lo que todavía se completa: la
     * asistencia de la terminada y la salida del IESS.
     *
     * @return list<string>
     */
    public function advertencias(Pasantia $pasantia): array
    {
        if ($pasantia->estado === EstadoPasantia::TERMINADA) {
            return [...$this->avisosDeTerminada($pasantia), ...$this->avisoDeSalidaDelIess($pasantia)];
        }
        if ($pasantia->estado === EstadoPasantia::FINALIZADA) {
            return $this->avisoDeSalidaDelIess($pasantia);
        }
        if ($pasantia->estado !== EstadoPasantia::REGISTRADA) {
            return [];
        }

        $avisos = [];

        if (now()->startOfDay()->gt($pasantia->fecha_fin_prevista) && ! $pasantia->evaluacion()->exists()) {
            $avisos[] = 'Pasó su fin previsto y falta la evaluación final del tutor: sin ella no se cierra.';
        }

        if (! $pasantia->tutor_servidor_id) {
            $avisos[] = 'No tiene tutor: la unidad no tiene jefe. Designe a un servidor de la unidad.';
        } elseif (self::tutorSinVinculo($pasantia)) {
            $avisos[] = 'Su tutor, '.PasantiaResource::nombreDe($pasantia->tutor).', ya no tiene vínculo vigente: designe a otro.';
        }

        $semana = $pasantia->horasSemanales();
        if (! $pasantia->modalidad->esPagada() && $semana > self::HORAS_SEMANALES_MAXIMAS) {
            $avisos[] = "La jornada declarada suma {$this->horas($semana)} a la semana: más de ".self::HORAS_SEMANALES_MAXIMAS.'.';
        }

        if (array_intersect($pasantia->dias_jornada ?? [], [6, 7])) {
            $avisos[] = 'El horario incluye sábado o domingo: es jornada diferenciada.';
        }

        if ($pasantia->modalidad->esPagada()) {
            $anio = (int) $pasantia->fecha_inicio->year;
            if (SalarioBasico::delAnio($anio) === null) {
                $avisos[] = "No está registrado el salario básico de {$anio}: no se comprobó el mínimo del reconocimiento.";
            }
            if (blank($pasantia->certificacion_presupuestaria)) {
                $avisos[] = 'Falta el número de la certificación presupuestaria.';
            }
            if (! $pasantia->iess_entrada) {
                $avisos[] = 'Falta la fecha del aviso de entrada al IESS.';
            }
        } elseif (! $pasantia->horas_requeridas) {
            $avisos[] = 'Faltan las horas que pide la institución educativa.';
        }

        return $avisos;
    }

    /**
     * Terminó antes de tiempo: su asistencia se confirma hasta el día que se
     * fue, porque de ella sale la constancia de horas (D7). Con
     * incumplimiento no hay constancia, y no se pide.
     *
     * @return list<string>
     */
    private function avisosDeTerminada(Pasantia $pasantia): array
    {
        $asistencia = app(AsistenciaPasantia::class);
        $pasantia->loadMissing('meses');

        if (! $asistencia->esperaAsistencia($pasantia)) {
            return [];
        }

        return [
            'Confirme la asistencia hasta el '.$pasantia->fechaFin()->format('d/m/Y').': la constancia de horas sale de ella. Falta confirmar '
                .CierrePasantiaService::lista($asistencia->mesesSinConfirmar($pasantia)).'.',
            // Ya no se le designa otro tutor: la confirma Talento Humano.
            ...(self::tutorSinVinculo($pasantia)
                ? ['Su tutor, '.PasantiaResource::nombreDe($pasantia->tutor).', ya no tiene vínculo vigente: confirme usted lo que falta.']
                : []),
        ];
    }

    /**
     * Tiene tutor, pero ya no trabaja en la institución: perdió el acceso a la
     * pasantía (`PasantiaPolicy`) y nadie más se enteraba (segunda revisión del
     * #764). Decidido con el usuario: se avisa y nada se reasigna solo.
     */
    public static function tutorSinVinculo(Pasantia $pasantia): bool
    {
        return $pasantia->tutor_servidor_id !== null
            && $pasantia->tutor !== null
            && ! $pasantia->tutor->tieneVinculoVigente();
    }

    /**
     * El aviso de salida del IESS se da después del último día, así que se
     * anota también con la pasantía cerrada o terminada (revisión del #768).
     *
     * @return list<string>
     */
    private function avisoDeSalidaDelIess(Pasantia $pasantia): array
    {
        return $pasantia->modalidad->esPagada() && ! $pasantia->iess_salida
            ? ['Falta la fecha del aviso de salida del IESS: anótela en «En el GADPE».']
            : [];
    }

    /**
     * El convenio, si lo hay, es de la institución, cubre la modalidad y rige
     * en todo el período.
     *
     * Una pasantía que se corrige sin cambiar de convenio, modalidad ni
     * institución, y sin salir del período que ya tenía, no vuelve a pedirlo:
     * se validó al registrarla, el convenio ya no se puede corregir para
     * dejarla fuera, y si se terminó después, sus pasantías siguen (6.8). Así
     * se le corrige la carrera, pero no se amplía más allá de la terminación
     * (revisión del #758).
     */
    private function errorDelConvenio(
        array $datos, ModalidadPasantia $modalidad, Carbon $inicio, Carbon $fin, ?Pasantia $actual = null,
    ): ?string {
        $convenioId = $datos['convenio_id'] ?? null;

        if (! $convenioId) {
            // D3: obligatorio en la pasantía del Ministerio; en las prácticas basta el oficio.
            return $modalidad->esPagada()
                ? 'La pasantía del Ministerio del Trabajo se sustenta en un convenio vigente con la institución educativa.'
                : null;
        }

        if ($actual
            && (int) $convenioId === $actual->convenio_id
            && $modalidad === $actual->modalidad
            && (int) $datos['institucion_educativa_id'] === $actual->institucion_educativa_id
            && $inicio->gte($actual->fecha_inicio)
            && $fin->lte($actual->fecha_fin_prevista)) {
            return null;
        }

        $convenio = ConvenioInstitucionEducativa::find($convenioId);

        return match (true) {
            ! $convenio                                                              => 'El convenio no existe.',
            $convenio->institucion_educativa_id !== (int) $datos['institucion_educativa_id'] => 'El convenio es de otra institución educativa.',
            ! $convenio->cubre($modalidad)                                           => 'El convenio no cubre esta modalidad.',
            ! ConvenioInstitucionEducativa::whereKey($convenio->id)
                ->queRigenEntre($inicio->toDateString(), $fin->toDateString())->exists() => "El convenio N.º {$convenio->numero} no rige en todas las fechas de la pasantía.",
            default                                                                  => null,
        };
    }

    /**
     * Las del Instructivo del Ministerio del Trabajo: de 3 a 6 meses, de 4 a 6
     * horas al día, hasta 30 a la semana, y un reconocimiento de al menos un
     * tercio del salario básico. Sin el salario del año, no se puede comprobar
     * el mínimo: se avisa en la ficha.
     *
     * @return array<string, string>
     */
    private function erroresDelMinisterio(array $datos, Carbon $inicio, Carbon $fin): array
    {
        $errores = [];

        $minimo = $inicio->copy()->addMonthsNoOverflow(self::MESES_MINIMOS)->subDay();
        $maximo = $inicio->copy()->addMonthsNoOverflow(self::MESES_MAXIMOS)->subDay();
        if ($fin->lt($minimo) || $fin->gt($maximo)) {
            $errores['fecha_fin_prevista'] = 'La pasantía del Ministerio del Trabajo dura de 3 a 6 meses: termina entre el '
                .$minimo->format('d/m/Y').' y el '.$maximo->format('d/m/Y').'.';
        }

        $diarias = Pasantia::horasEntre($datos['hora_entrada'], $datos['hora_salida']);
        if ($diarias < self::HORAS_DIARIAS_MINIMAS || $diarias > self::HORAS_DIARIAS_MAXIMAS) {
            $errores['hora_salida'] = "La jornada es de 4 a 6 horas diarias; la declarada tiene {$this->horas($diarias)}.";
        } elseif ($diarias * count($datos['dias_jornada']) > self::HORAS_SEMANALES_MAXIMAS) {
            $errores['dias_jornada'] = 'Con ese horario pasa de 30 horas a la semana.';
        }

        $reconocimiento = $datos['reconocimiento_mensual'] ?? null;
        $basico = SalarioBasico::delAnio((int) $inicio->year);
        if ($reconocimiento === null || $reconocimiento === '') {
            $errores['reconocimiento_mensual'] = 'La pasantía del Ministerio del Trabajo lleva reconocimiento económico mensual.';
        } elseif ($basico !== null && round((float) $reconocimiento, 2) < round($basico / 3, 2)) {
            $errores['reconocimiento_mensual'] = 'Es menos de un tercio del salario básico de '.$inicio->year
                .': el mínimo es $'.number_format($basico / 3, 2, '.', ',').'.';
        }

        return $errores;
    }

    private function seCruza(Pasante $pasante, Carbon $inicio, Carbon $fin, ?Pasantia $actual): bool
    {
        if (! $pasante->exists) {
            return false;
        }

        return Pasantia::query()
            ->where('pasante_id', $pasante->id)
            ->where('estado', '!=', EstadoPasantia::ANULADA->value)
            ->when($actual, fn ($q) => $q->whereKeyNot($actual->id))
            ->whereDate('fecha_inicio', '<=', $fin->toDateString())
            // Una que terminó antes de tiempo deja libres las fechas que no usó.
            ->whereRaw('COALESCE(fecha_fin_real, fecha_fin_prevista) >= ?', [$inicio->toDateString()])
            ->exists();
    }

    private function horas(float $horas): string
    {
        $texto = rtrim(rtrim(number_format($horas, 2, '.', ''), '0'), '.');

        return $texto === '1' ? '1 hora' : "{$texto} horas";
    }
}
