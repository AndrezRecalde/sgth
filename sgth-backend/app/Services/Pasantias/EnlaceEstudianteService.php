<?php

namespace App\Services\Pasantias;

use App\Enums\EstadoPasantia;
use App\Exceptions\ReglaNegocioException;
use App\Http\Resources\Pasantias\PasantiaResource;
use App\Models\Pasantias\EmisionCertificadoPasantia;
use App\Models\Pasantias\Pasantia;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * El enlace personal del estudiante (docs/diseno-pasantias.md, 9.1; decidido
 * el 4-12-2026). Con él consulta su avance mientras está en curso y baja su
 * certificado o su constancia al cerrar, sin cuenta en el sistema (DU2).
 *
 * - El código es aleatorio, de 40 caracteres, como el de la credencial. No es
 *   la cédula, que no es secreta (DU7).
 * - Es de solo lectura. Lo genera Talento Humano, que puede anularlo o
 *   cambiarlo por otro: el anterior deja de abrir.
 * - Una pasantía anulada no abre por su enlace.
 * - Enseña lo del propio estudiante: la práctica, el horario y la asistencia
 *   confirmada mes a mes. Nada de la evaluación, de las observaciones ni de
 *   los documentos que se le piden a la institución educativa.
 */
class EnlaceEstudianteService
{
    public function __construct(
        private AsistenciaPasantia $asistencia,
        private CertificadoPasantiaService $certificados,
    ) {
    }

    /** Uno nuevo. Si ya había otro, deja de abrir. */
    public function generar(Pasantia $pasantia, int $userId): Pasantia
    {
        if ($pasantia->estado === EstadoPasantia::ANULADA) {
            throw new ReglaNegocioException('Esta pasantía está anulada: no tiene enlace.');
        }

        $habia = $pasantia->enlace_codigo !== null;
        $pasantia->update([
            'enlace_codigo'       => $this->generarCodigo(),
            'enlace_generado_por' => $userId,
            'enlace_generado_en'  => now(),
        ]);

        // Sin el código: quien lee la actividad no tiene por qué abrirlo.
        activity()->performedOn($pasantia)
            ->log($habia ? 'Enlace del estudiante cambiado por otro' : 'Enlace del estudiante generado');

        return $pasantia;
    }

    public function anular(Pasantia $pasantia): Pasantia
    {
        if ($pasantia->enlace_codigo === null) {
            throw new ReglaNegocioException('Esta pasantía no tiene un enlace vigente.');
        }

        $pasantia->update(['enlace_codigo' => null, 'enlace_generado_por' => null, 'enlace_generado_en' => null]);
        activity()->performedOn($pasantia)->log('Enlace del estudiante anulado');

        return $pasantia;
    }

    /** La pasantía que abre ese enlace. Ninguna, si la anularon. */
    public function buscar(string $codigo): ?Pasantia
    {
        return Pasantia::where('enlace_codigo', $codigo)
            ->where('estado', '!=', EstadoPasantia::ANULADA->value)
            ->with([...PasantiaService::RELACIONES, 'meses.confirmadoPor.servidor', 'meses.documento'])
            ->first();
    }

    /**
     * Lo que ve el estudiante. Las horas y el porcentaje son de los meses
     * confirmados con la hoja de firmas, calculados en vivo como en la ficha:
     * lo demás todavía no cuenta.
     *
     * @return array<string, mixed>
     */
    public function avance(Pasantia $pasantia, ?CarbonInterface $ahora = null): array
    {
        $ahora = Carbon::parse($ahora ?? now());
        $situacion = $pasantia->situacionEn($ahora);
        $resumen = $this->asistencia->resumen($pasantia, $ahora);
        $documento = $this->documento($pasantia);

        return [
            'nombre_completo'    => $pasantia->pasante->nombreCompleto(),
            'modalidad'          => $pasantia->modalidad->etiqueta(),
            'institucion'        => $pasantia->institucion?->nombre,
            'carrera'            => $pasantia->carrera,
            'nivel'              => $pasantia->nivel,
            'unidad'             => $pasantia->unidad?->nombre,
            'tutor'              => PasantiaResource::nombreDe($pasantia->tutor),
            'desde'              => $pasantia->fecha_inicio->toDateString(),
            'hasta'              => $pasantia->fechaFin()->toDateString(),
            'horario'            => CertificadoPasantiaService::horario([
                'dias_jornada' => $pasantia->dias_jornada,
                'hora_entrada' => substr((string) $pasantia->hora_entrada, 0, 5),
                'hora_salida'  => substr((string) $pasantia->hora_salida, 0, 5),
            ]),
            'situacion'          => $situacion->value,
            'situacion_etiqueta' => $situacion->etiqueta(),
            'horas'              => $resumen['horas'],
            'horas_requeridas'   => $resumen['horas_requeridas'],
            'porcentaje'         => $resumen['porcentaje'],
            'minimo'             => $resumen['minimo'],
            'meses_total'        => $resumen['meses_total'],
            'meses_confirmados'  => $resumen['meses_confirmados'],
            'meses'              => $this->meses($pasantia, $ahora),
            'documento'          => $documento ? [
                'tipo'       => $documento->tipo->value,
                'titulo'     => $documento->tipo->titulo(),
                'codigo'     => $documento->codigo,
                'emitido_en' => $documento->emitido_en->toDateString(),
            ] : null,
            // Lo que le toca y Talento Humano todavía no emite.
            'documento_por_emitir' => $documento ? null : $this->certificados->disponible($pasantia)['tipo']?->titulo(),
        ];
    }

    /**
     * El certificado o la constancia que se le entregó: la última emisión,
     * que reemplaza a las anteriores.
     */
    public function documento(Pasantia $pasantia): ?EmisionCertificadoPasantia
    {
        return in_array($pasantia->estado, [EstadoPasantia::FINALIZADA, EstadoPasantia::TERMINADA], true)
            ? $pasantia->emisiones()->first()
            : null;
    }

    /**
     * Cada mes del período y en qué punto está, con las reglas del calendario
     * de la ficha. Las cifras, solo de lo confirmado: un mes sin la hoja de
     * firmas no tiene nada que enseñar. Uno sin días del horario, en el que
     * nada se anotó, no se pide y no sale.
     *
     * - **incompleto:** se confirmó, pero una ampliación le agregó días que
     *   nadie confirmó todavía.
     *
     * @return list<array<string, mixed>>
     */
    private function meses(Pasantia $pasantia, Carbon $ahora): array
    {
        $hoy = $ahora->copy()->startOfDay()->toDateString();
        $meses = array_filter(
            $this->asistencia->calendario($pasantia, $ahora),
            fn (array $m) => ! ($m['sin_jornada'] && ! $m['confirmado'] && ! $m['incompleto']),
        );

        return array_values(array_map(function (array $m) use ($hoy) {
            $anotado = $m['confirmado'] || $m['incompleto'];

            return [
                'mes'                   => $m['mes'],
                'etiqueta'              => $m['etiqueta'],
                'estado'                => match (true) {
                    $m['confirmado']   => 'confirmado',
                    $m['incompleto']   => 'incompleto',
                    $m['pendiente']    => 'por_confirmar',
                    $m['desde'] <= $hoy => 'en_curso',
                    default            => 'por_venir',
                },
                'horas'                 => $anotado ? round((float) $m['horas_total'], 2) : null,
                'dias_asistidos'        => $anotado ? $m['dias_asistidos'] : null,
                'faltas_justificadas'   => $anotado ? $m['faltas_justificadas'] : null,
                'faltas_injustificadas' => $anotado ? $m['faltas_injustificadas'] : null,
            ];
        }, $meses));
    }

    private function generarCodigo(): string
    {
        do {
            $codigo = bin2hex(random_bytes(20));
        } while (Pasantia::where('enlace_codigo', $codigo)->exists());

        return $codigo;
    }
}
