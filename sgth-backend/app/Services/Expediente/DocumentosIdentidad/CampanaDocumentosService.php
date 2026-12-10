<?php

namespace App\Services\Expediente\DocumentosIdentidad;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoCampanaDocumentos;
use App\Exceptions\ReglaNegocioException;
use App\Models\Expediente\CampanaDocumentos;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Las campañas con que Talento Humano pide la cédula y la papeleta
 * (docs/diseno-actualizacion-documentos-identidad.md, 4.2 y 7.2).
 *
 * Talento Humano elige los documentos, a quién y las fechas (D9). Una
 * programada se cambia entera o se elimina; una abierta solo cambia de nombre
 * e instrucciones, se prorroga o se cierra; una cerrada no se toca.
 *
 * Un servidor nunca tiene dos pedidos abiertos del mismo documento (T2): al
 * guardar, se rechaza otra campaña viva que pida lo mismo en fechas que se
 * crucen a alguien de su alcance.
 */
final class CampanaDocumentosService
{
    /** Cambiar campañas va de a una: la revisión de cruces lee las demás. */
    private const CANDADO = 'campanas_documentos';

    public function __construct(private readonly AlcanceCampana $alcance) {}

    /** @return Collection<int, CampanaDocumentos> */
    public function listar(): Collection
    {
        return CampanaDocumentos::with('creadaPor:id,usuario_ti')
            ->orderByDesc('abre_el')
            ->orderByDesc('id')
            ->get();
    }

    /** @param array<string, mixed> $datos */
    public function crear(array $datos, User $usuario): CampanaDocumentos
    {
        $datos = $this->normalizar($datos);
        $this->exigirQueNoAbraEnElPasado($datos['abre_el']);

        return DB::transaction(function () use ($datos, $usuario) {
            $this->bloquear();
            $this->exigirSinCruces($datos);

            $campana = CampanaDocumentos::create([...$datos, 'creada_por' => $usuario->id]);

            // Abierta desde hoy: la lista se fija ya.
            $this->alcance->fijar($campana);

            return $campana->fresh('creadaPor:id,usuario_ti');
        });
    }

    /**
     * Una programada se cambia entera. Una abierta, solo el nombre y las
     * instrucciones: lo demás ya se le pidió a la gente.
     *
     * @param array<string, mixed> $datos
     */
    public function actualizar(int $id, array $datos): CampanaDocumentos
    {
        $datos = $this->normalizar($datos);

        return DB::transaction(function () use ($id, $datos) {
            $this->bloquear();
            $campana = CampanaDocumentos::lockForUpdate()->findOrFail($id);

            match ($campana->estado()) {
                EstadoCampanaDocumentos::CERRADA => throw new ReglaNegocioException('La campaña está cerrada: ya no se cambia.'),
                EstadoCampanaDocumentos::ABIERTA => $this->exigirSoloTexto($campana, $datos),
                EstadoCampanaDocumentos::PROGRAMADA => $this->exigirQueNoAbraEnElPasado($datos['abre_el']),
            };

            if ($campana->estado() === EstadoCampanaDocumentos::PROGRAMADA) {
                $this->exigirSinCruces($datos, $campana->id);
                $campana->fill($datos);
            } else {
                $campana->fill(['nombre' => $datos['nombre'], 'instrucciones' => $datos['instrucciones']]);
            }

            $campana->save();
            $this->alcance->fijar($campana);

            return $campana->fresh('creadaPor:id,usuario_ti');
        });
    }

    /** Solo una programada: todavía nadie la vio. */
    public function eliminar(int $id): void
    {
        DB::transaction(function () use ($id) {
            $campana = CampanaDocumentos::lockForUpdate()->findOrFail($id);

            if ($campana->estado() !== EstadoCampanaDocumentos::PROGRAMADA) {
                throw new ReglaNegocioException('Solo se elimina una campaña programada. Una abierta se cierra.');
            }

            $campana->delete();
        });
    }

    /** Más días para una abierta. */
    public function prorrogar(int $id, string $cierraEl): CampanaDocumentos
    {
        return DB::transaction(function () use ($id, $cierraEl) {
            $this->bloquear();
            $campana = CampanaDocumentos::lockForUpdate()->findOrFail($id);

            if ($campana->estado() !== EstadoCampanaDocumentos::ABIERTA) {
                throw new ReglaNegocioException('Solo se prorroga una campaña abierta.');
            }

            $nueva = Carbon::parse($cierraEl)->toDateString();
            if ($nueva <= $campana->cierra_el->toDateString()) {
                throw ValidationException::withMessages([
                    'cierra_el' => 'La nueva fecha de cierre tiene que ser posterior al '.$campana->cierra_el->format('d/m/Y').'.',
                ]);
            }

            $this->exigirSinCruces([
                'tipos_documento' => $campana->tipos_documento,
                'alcance'         => $campana->alcance,
                'abre_el'         => $campana->abre_el->toDateString(),
                'cierra_el'       => $nueva,
            ], $campana->id);

            $campana->forceFill(['cierra_el' => $nueva])->save();

            return $campana->fresh('creadaPor:id,usuario_ti');
        });
    }

    /**
     * La cierra antes de su fecha. Lo que está por validar se sigue
     * validando; ya no se entrega nada nuevo (D6).
     */
    public function cerrar(int $id): CampanaDocumentos
    {
        return DB::transaction(function () use ($id) {
            $campana = CampanaDocumentos::lockForUpdate()->findOrFail($id);

            if ($campana->estado() !== EstadoCampanaDocumentos::ABIERTA) {
                throw new ReglaNegocioException('Solo se cierra una campaña abierta.');
            }

            // Si nadie la miró mientras estuvo abierta, la lista se fija ahora:
            // el avance la necesita.
            $this->alcance->fijar($campana);
            $campana->forceFill(['cerrada_en' => now()])->save();

            return $campana->fresh('creadaPor:id,usuario_ti');
        });
    }

    /**
     * Lo que el formulario muestra mientras se llena (diseño, 7.2): a cuántos
     * alcanzaría, cuántos de ellos no tienen cuenta en el Portal y con qué
     * campañas se cruzaría.
     *
     * @param array<string, mixed> $datos
     * @return array{alcanzaria: int, sin_cuenta: int, cruces: list<array{id: int, nombre: string}>}
     */
    public function vistaPrevia(array $datos, ?int $exceptoId = null): array
    {
        $alcance = AlcanceCampana::normalizar($datos['alcance'] ?? []);
        $servidores = $this->alcance->servidores($alcance);

        $cruces = [];
        if (! empty($datos['tipos_documento']) && ! empty($datos['abre_el']) && ! empty($datos['cierra_el'])) {
            $cruces = $this->cruces($this->normalizar($datos), $exceptoId)
                ->map(fn (CampanaDocumentos $c) => ['id' => (int) $c->id, 'nombre' => (string) $c->nombre])
                ->values()
                ->all();
        }

        return [
            'alcanzaria' => (clone $servidores)->count(),
            'sin_cuenta' => (clone $servidores)
                ->whereDoesntHave('usuario', fn ($q) => $q->where('activo', true))
                ->count(),
            'cruces'     => $cruces,
        ];
    }

    /**
     * Las campañas vivas que le pedirían lo mismo a alguien en fechas que se
     * cruzan (T2).
     *
     * @param array{tipos_documento: list<string>, alcance: array<string, mixed>, abre_el: string, cierra_el: string} $datos
     * @return Collection<int, CampanaDocumentos>
     */
    public function cruces(array $datos, ?int $exceptoId = null): Collection
    {
        return CampanaDocumentos::vivas()
            ->when($exceptoId, fn ($q) => $q->whereKeyNot($exceptoId))
            ->whereDate('abre_el', '<=', $datos['cierra_el'])
            ->whereDate('cierra_el', '>=', $datos['abre_el'])
            ->orderBy('abre_el')
            ->orderBy('id')
            ->get()
            ->filter(fn (CampanaDocumentos $otra) => array_intersect($otra->tipos_documento ?? [], $datos['tipos_documento']) !== []
                && $this->alcance->seCruzan($otra->alcance ?? [], $datos['alcance']))
            ->values();
    }

    // ── Reglas ───────────────────────────────────────────────────

    /** @param array<string, mixed> $datos */
    private function exigirSinCruces(array $datos, ?int $exceptoId = null): void
    {
        $otra = $this->cruces($datos, $exceptoId)->first();

        if ($otra) {
            throw new ReglaNegocioException(
                "Se cruza con la campaña «{$otra->nombre}», que pide el mismo documento a las mismas personas en esas fechas. "
                    .'Cambie las fechas, el alcance o los documentos.'
            );
        }
    }

    private function exigirQueNoAbraEnElPasado(string $abreEl): void
    {
        if ($abreEl < today()->toDateString()) {
            throw ValidationException::withMessages([
                'abre_el' => 'La fecha de apertura no puede ser anterior a hoy.',
            ]);
        }
    }

    /** @param array<string, mixed> $datos */
    private function exigirSoloTexto(CampanaDocumentos $campana, array $datos): void
    {
        $cambia = $datos['tipos_documento'] !== $campana->tipos_documento
            || $datos['alcance'] !== AlcanceCampana::normalizar($campana->alcance)
            || $datos['abre_el'] !== $campana->abre_el->toDateString()
            || $datos['cierra_el'] !== $campana->cierra_el->toDateString();

        if ($cambia) {
            throw new ReglaNegocioException(
                'La campaña ya está abierta: solo se cambian el nombre y las instrucciones. Para darle más días, use «Prorrogar».'
            );
        }
    }

    private function bloquear(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(?)', [crc32(self::CANDADO)]);
    }

    /**
     * Los documentos en el orden de siempre y el alcance con su forma, para
     * comparar sin que importe el orden en que llegaron.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        $pedidos = array_map('strval', $datos['tipos_documento'] ?? []);

        return [
            'nombre'          => isset($datos['nombre']) ? trim((string) $datos['nombre']) : null,
            'instrucciones'   => filled($datos['instrucciones'] ?? null) ? trim((string) $datos['instrucciones']) : null,
            'tipos_documento' => array_values(array_filter(
                DocumentoDeIdentidad::valores(),
                fn (string $tipo) => in_array($tipo, $pedidos, true),
            )),
            'alcance'         => AlcanceCampana::normalizar($datos['alcance'] ?? []),
            'abre_el'         => isset($datos['abre_el']) ? Carbon::parse($datos['abre_el'])->toDateString() : null,
            'cierra_el'       => isset($datos['cierra_el']) ? Carbon::parse($datos['cierra_el'])->toDateString() : null,
        ];
    }
}
