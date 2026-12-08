<?php

namespace App\Services\Comunicados;

use App\Contracts\Comunicados\ComunicadoServiceInterface;
use App\Enums\AudienciaComunicado;
use App\Enums\EstadoComunicado;
use App\Enums\EstadoSubrogacion;
use App\Enums\TipoComunicado;
use App\Enums\TipoSubrogacion;
use App\Exceptions\ReglaNegocioException;
use App\Models\Comunicados\Comunicado;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Subrogacion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * El comunicado que avisa a todos los servidores de una subrogación o un
 * encargo (pedido del 2026-12-08).
 *
 * Decisiones del usuario:
 *
 * - Sale cuando la subrogación queda aprobada: al registrarse su Acción de
 *   Personal. Antes es un borrador que puede anularse. Si empieza más
 *   adelante, el aviso sale igual ese día y dice desde cuándo.
 * - Es un comunicado oficial, con el número de la acción (AP-… o AU-…) como
 *   referencia y sin confirmación de lectura.
 * - Se publica solo, a todos, sin pasar por Talento Humano.
 * - Se ve tres días como máximo —el de la publicación y los dos siguientes—,
 *   o menos si la subrogación termina antes.
 *
 * No dice por qué falta el titular: entre las ausencias están el reposo médico
 * y la enfermedad, y eso no se publica a toda la institución.
 *
 * Si la subrogación se cancela, termina antes o cambia su fin mientras el
 * aviso está a la vista, el aviso se retira; si sigue en pie con otras
 * fechas, se publica otro con las nuevas. Lo llama `SubrogacionObserver`.
 *
 * Nada de esto detiene el trámite: si el aviso no se puede publicar —nadie lo
 * recibiría—, la acción se registra igual y queda una línea en el log.
 */
class AvisoDeSubrogacionService
{
    /** El de la publicación y los dos siguientes. */
    public const DIAS_A_LA_VISTA = 3;

    public function __construct(private readonly ComunicadoServiceInterface $comunicados) {}

    /**
     * Registrada la acción de una subrogación o un encargo, publica su aviso.
     * La acción llega a medio registrar: su número ya está puesto, pero
     * todavía no se guarda.
     */
    public function alRegistrarseLaAccion(MovimientoPersonal $accion): ?Comunicado
    {
        $subrogacion = Subrogacion::with(['subrogante', 'subrogado', 'puestoSubrogado.cargo',
            'puestoSubrogado.grupoOcupacional', 'unidadAdministrativa'])
            ->where('movimiento_personal_id', $accion->id)
            ->whereIn('estado', [EstadoSubrogacion::PENDIENTE->value, EstadoSubrogacion::ACTIVA->value])
            ->first();

        if (! $subrogacion) {
            return null;
        }

        return $this->publicar($subrogacion, $accion->codigo_registro);
    }

    /**
     * Lo que le pasó a la subrogación, visto desde su aviso. Solo importa
     * mientras el aviso está a la vista: después ya quedó en el archivo con lo
     * que decía cuando se publicó.
     */
    public function alCambiar(Subrogacion $subrogacion): void
    {
        $cambioEstado = $subrogacion->wasChanged('estado');
        $cambioFin = $subrogacion->wasChanged('fecha_fin');

        if (! $cambioEstado && ! $cambioFin) {
            return;
        }

        $avisos = $this->avisosALaVista($subrogacion);

        if ($avisos->isEmpty()) {
            return;
        }

        $figura = ucfirst($subrogacion->tipo->conArticulo());

        if ($subrogacion->estado === EstadoSubrogacion::CANCELADA) {
            $this->retirar($avisos, "{$figura} se canceló.");

            return;
        }

        if ($subrogacion->estado === EstadoSubrogacion::FINALIZADA) {
            $this->retirar($avisos, "{$figura} terminó"
                .($subrogacion->fecha_fin ? " el {$subrogacion->fecha_fin->format('d/m/Y')}" : '').'.');

            return;
        }

        // Sigue en pie con otro fin: el aviso decía otras fechas. Se retira y
        // sale otro, que se ve hasta donde se iba a ver el primero.
        if ($cambioFin) {
            $hasta = $avisos->max('publicado_hasta');
            $nuevoFin = $subrogacion->fecha_fin?->format('d/m/Y') ?? 'la designación del titular';
            $this->retirar($avisos, "Cambió la fecha de fin: termina el {$nuevoFin}.");
            $this->publicar($subrogacion->fresh(['subrogante', 'subrogado', 'puestoSubrogado.cargo',
                'puestoSubrogado.grupoOcupacional', 'unidadAdministrativa', 'movimientoPersonal']),
                $subrogacion->movimientoPersonal?->codigo_registro, $hasta);
        }
    }

    /**
     * @param  Carbon|null  $tope  hasta dónde puede verse, si ya hubo un aviso
     */
    private function publicar(Subrogacion $subrogacion, ?string $referencia, ?Carbon $tope = null): ?Comunicado
    {
        $hasta = $this->hastaCuando($subrogacion, $tope);

        // Terminó antes de que se aprobara: no hay nada que avisar.
        if ($hasta === null) {
            return null;
        }

        $usuario = auth()->user();
        $usuario = $usuario instanceof User ? $usuario : null;

        try {
            // Una sola transacción para crear y publicar: si no se puede
            // publicar, no queda un borrador huérfano en la lista de TH.
            return DB::transaction(function () use ($subrogacion, $referencia, $hasta, $usuario) {
                $comunicado = $this->comunicados->crear([
                    ...$this->contenido($subrogacion),
                    'tipo'                  => TipoComunicado::COMUNICADO->value,
                    'referencia'            => $referencia,
                    'audiencia'             => AudienciaComunicado::TODOS->value,
                    'publicado_hasta'       => $hasta->toDateString(),
                    'requiere_confirmacion' => false,
                    'fijado'                => false,
                ], $usuario);

                $comunicado->subrogacion_id = $subrogacion->id;
                $comunicado->save();

                return $this->comunicados->publicar($comunicado, $usuario);
            });
        } catch (ReglaNegocioException $e) {
            Log::warning('No se publicó el aviso de la subrogación', [
                'subrogacion_id' => $subrogacion->id,
                'motivo'         => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Tres días a la vista —hoy y los dos siguientes—, sin pasar del fin de la
     * subrogación ni del tope de un aviso anterior. Null si ya terminó.
     */
    private function hastaCuando(Subrogacion $subrogacion, ?Carbon $tope): ?Carbon
    {
        $hoy = Carbon::today();
        $hasta = $hoy->copy()->addDays(self::DIAS_A_LA_VISTA - 1);

        if ($subrogacion->fecha_fin && $subrogacion->fecha_fin->lt($hasta)) {
            $hasta = $subrogacion->fecha_fin->copy()->startOfDay();
        }

        if ($tope && $tope->copy()->startOfDay()->lt($hasta)) {
            $hasta = $tope->copy()->startOfDay();
        }

        return $hasta->lt($hoy) ? null : $hasta;
    }

    /**
     * Asunto, resumen y texto. Sin el motivo de la ausencia: puede ser de
     * salud.
     *
     * @return array{titulo: string, resumen: string, cuerpo: string}
     */
    private function contenido(Subrogacion $subrogacion): array
    {
        $quien = $subrogacion->subrogante?->nombre_completo ?: 'quien fue designado';
        $titular = $subrogacion->subrogado?->nombre_completo;
        $cargo = $subrogacion->puestoSubrogado?->cargo?->nombre ?? 'el puesto';
        $unidad = $subrogacion->unidadAdministrativa?->nombre;
        $desde = $subrogacion->fecha_inicio->format('d/m/Y');
        $fin = $subrogacion->fecha_fin?->format('d/m/Y');
        $encargo = $subrogacion->tipo === TipoSubrogacion::ENCARGO;
        $porLey = (bool) $subrogacion->puestoSubrogado?->esDignidadDeEleccionPopular();

        $periodo = match (true) {
            $fin !== null                        => "del {$desde} al {$fin}",
            $subrogacion->fecha_inicio->isFuture() => "a partir del {$desde}, hasta la designación del titular",
            default                              => "desde el {$desde}, hasta la designación del titular",
        };
        $dondeTexto = $unidad ? ", de {$unidad}," : '';
        $dondeResumen = $unidad ? " ({$unidad})" : '';

        $titulo = ($encargo ? 'Encargo' : 'Subrogación')." del puesto de {$cargo}";

        $resumen = $encargo
            ? "{$quien} queda a cargo del puesto de {$cargo}{$dondeResumen}, {$periodo}."
            : "{$quien} subroga".($titular ? " a {$titular}" : '')." en el puesto de {$cargo}{$dondeResumen}, {$periodo}.";

        $base = match (true) {
            $porLey   => 'conforme al COOTAD, Art. 52 núm. 1',
            $encargo  => 'por encontrarse vacante, conforme a la LOSEP, Art. 127',
            default   => 'por ausencia temporal de su titular, conforme a la LOSEP, Art. 126',
        };

        $principal = $encargo
            ? '<strong>'.e($quien).'</strong> queda a cargo del puesto de <strong>'.e($cargo).'</strong>'
                .e($dondeTexto).' '.e($base).', '.e($periodo).'.'
            : '<strong>'.e($quien).'</strong> subroga'.($titular ? ' a '.e($titular) : '')
                .' en el puesto de <strong>'.e($cargo).'</strong>'.e($dondeTexto).' '.e($base).', '.e($periodo).'.';

        $cuerpo = '<p>Talento Humano comunica que '.$principal.'</p>'
            .'<p>Durante ese período, los asuntos a cargo de ese puesto se atienden con '.e($quien).'.</p>';

        return [
            'titulo'  => Str::limit($titulo, 150, '…'),
            'resumen' => Str::limit($resumen, 300, '…'),
            'cuerpo'  => $cuerpo,
        ];
    }

    /** @return \Illuminate\Support\Collection<int, Comunicado> */
    private function avisosALaVista(Subrogacion $subrogacion)
    {
        return Comunicado::where('subrogacion_id', $subrogacion->id)
            ->where('estado', EstadoComunicado::PUBLICADO->value)
            ->where('publicado_hasta', '>=', Carbon::now())
            ->orderBy('id')
            ->get();
    }

    /** @param  \Illuminate\Support\Collection<int, Comunicado>  $avisos */
    private function retirar($avisos, string $motivo): void
    {
        $usuario = auth()->user();
        $usuario = $usuario instanceof User ? $usuario : null;

        foreach ($avisos as $aviso) {
            $this->comunicados->retirar($aviso, $motivo, $usuario);
        }
    }
}
