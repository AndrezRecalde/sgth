<?php

namespace App\Services\Expediente\Declaraciones;

use App\Models\Expediente\DeclaracionJuramentada;
use App\Support\CedulaEcuador;
use App\Support\NombreDelServidor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * El archivo .txt que Talento Humano sube cada mes a la Contraloría con las
 * declaraciones de todos los servidores
 * (docs/diseno-declaraciones-juramentadas.md, 4.3 y sección 5).
 *
 * El rango es por la fecha de la declaración (Talento Humano, 2026-12-24).
 */
final class ArchivoContraloria
{
    /** Los que tienen los códigos que emite la Contraloría. Es lo observado, no una regla suya. */
    private const DIGITOS_DEL_CODIGO = 8;

    /**
     * Las que siguen por informar hasta ese día, en el orden del archivo, con lo
     * que conviene revisar de cada una. Ningún aviso impide generarlo.
     *
     * Sin fecha de inicio: una registrada tarde, con la fecha de un mes que ya se
     * informó, entra en el siguiente archivo en lugar de perderse (4.3).
     *
     * @return Collection<int, DeclaracionInformada>
     */
    public function revisar(string $hasta): Collection
    {
        $filas = DeclaracionesInstitucionales::informar(
            $this->enOrden()->whereNull('envio_id')->whereDate('fecha_declaracion', '<=', $hasta)->get()
        );

        $repetidos = $this->mismoCodigo($filas);
        $deCadaServidor = DeclaracionesInstitucionales::informar(
            DeclaracionJuramentada::query()
                ->whereIn('servidor_id', $filas->map(fn (DeclaracionInformada $f) => $f->declaracion->servidor_id)->unique()->values())
                ->with('servidor')->orderBy('fecha_declaracion')->orderBy('id')->get()
        )->groupBy(fn (DeclaracionInformada $f) => $f->declaracion->servidor_id);

        return $filas->map(fn (DeclaracionInformada $f) => $f->conAvisos(array_values(array_filter([
            $this->avisoDeCedula($f),
            $this->avisoDeCodigo($f),
            $this->avisoDeRepetido($f, $repetidos->get($f->declaracion->codigo_barras, collect())),
            $this->avisoDeVinculo($f),
            $this->avisoDeDuplicado($f, $deCadaServidor->get($f->declaracion->servidor_id, collect())),
        ]))));
    }

    /**
     * El contenido: una declaración por línea, sin encabezado ni líneas vacías.
     *
     * @param  Collection<int, int>  $ids  las declaraciones que lleva
     */
    public function texto(Collection $ids): string
    {
        return DeclaracionesInstitucionales::informar($this->enOrden()->whereKey($ids)->get())
            ->map(fn (DeclaracionInformada $f) => $f->linea->texto())->implode("\n");
    }

    /**
     * Cuántas no se han informado hasta ese día: las que no van en ningún
     * archivo, las que van en uno sin marcar como subido, y desde qué fecha hay
     * de las primeras.
     *
     * @return array{por_informar: int, en_archivo: int, desde: string|null}
     */
    public function sinInformar(string $hasta): array
    {
        $hastaEseDia = fn () => DeclaracionJuramentada::query()
            ->whereHas('servidor')->whereDate('fecha_declaracion', '<=', $hasta);

        return [
            'por_informar' => $hastaEseDia()->whereNull('envio_id')->count(),
            'en_archivo'   => $hastaEseDia()->whereHas('envio', fn (Builder $q) => $q->whereNull('subido_en'))->count(),
            'desde'        => $hastaEseDia()->whereNull('envio_id')->min('fecha_declaracion'),
        ];
    }

    /** `declaraciones_01-01-2027_31-01-2027.txt`, como lo nombraba el sistema anterior. */
    public static function nombre(string $desde, string $hasta): string
    {
        return sprintf(
            'declaraciones_%s_%s.txt',
            Carbon::parse($desde)->format('d-m-Y'),
            Carbon::parse($hasta)->format('d-m-Y'),
        );
    }

    /** @return Builder<DeclaracionJuramentada> por apellidos, nombres y fecha */
    private function enOrden(): Builder
    {
        return DeclaracionJuramentada::query()
            ->select('declaraciones_juramentadas.*')
            ->join('servidores', fn ($j) => $j
                ->on('servidores.id', '=', 'declaraciones_juramentadas.servidor_id')
                ->whereNull('servidores.deleted_at'))
            ->with(['servidor', 'envio'])
            ->orderBy('servidores.apellido')->orderBy('servidores.segundo_apellido')
            ->orderBy('servidores.nombre')->orderBy('servidores.segundo_nombre')
            ->orderBy('fecha_declaracion')->orderBy('declaraciones_juramentadas.id');
    }

    /**
     * Las declaraciones de toda la institución que llevan alguno de esos
     * códigos, agrupadas por código.
     *
     * @param  Collection<int, DeclaracionInformada>  $filas
     * @return Collection<string, Collection<int, DeclaracionJuramentada>>
     */
    private function mismoCodigo(Collection $filas): Collection
    {
        return DeclaracionJuramentada::query()
            ->whereHas('servidor')->with('servidor')
            ->whereIn('codigo_barras', $filas->map(fn (DeclaracionInformada $f) => $f->declaracion->codigo_barras)->unique()->values())
            ->orderBy('id')->get()
            ->groupBy('codigo_barras');
    }

    /** @return array{codigo: string, texto: string}|null */
    private function avisoDeCedula(DeclaracionInformada $f): ?array
    {
        $cedula = $f->linea->cedula;

        return match (true) {
            preg_match('/^\d{10}$/', $cedula) !== 1 => self::aviso('cedula', 'La cédula no tiene 10 dígitos.'),
            CedulaEcuador::pareceMalEscrita($cedula) => self::aviso('cedula', 'La cédula puede estar mal escrita: el último dígito no corresponde a los nueve anteriores.'),
            default => null,
        };
    }

    /** @return array{codigo: string, texto: string}|null */
    private function avisoDeCodigo(DeclaracionInformada $f): ?array
    {
        $codigo = $f->linea->codigo;

        return match (true) {
            preg_match('/^\d+$/', $codigo) !== 1 => self::aviso('codigo', 'El código tiene algo más que números. Lo habitual son 8 dígitos.'),
            strlen($codigo) !== self::DIGITOS_DEL_CODIGO => self::aviso('codigo', 'El código tiene '.strlen($codigo).' dígitos. Lo habitual son 8.'),
            default => null,
        };
    }

    /**
     * @param  Collection<int, DeclaracionJuramentada>  $conEseCodigo
     * @return array{codigo: string, texto: string}|null
     */
    private function avisoDeRepetido(DeclaracionInformada $f, Collection $conEseCodigo): ?array
    {
        $otra = $conEseCodigo->first(fn (DeclaracionJuramentada $d) => $d->id !== $f->declaracion->id);

        return $otra
            ? self::aviso('repetido', 'El mismo código está en la declaración de '.NombreDelServidor::de($otra->servidor).'.')
            : null;
    }

    /** @return array{codigo: string, texto: string}|null */
    private function avisoDeVinculo(DeclaracionInformada $f): ?array
    {
        return match (true) {
            $f->vinculo === null     => self::aviso('vinculo', 'No tiene ningún vínculo registrado: irá sin nombramiento, contrato ni cargo.'),
            $f->linea->cargo === '' => self::aviso('vinculo', 'Su vínculo no tiene cargo: ese campo irá vacío.'),
            default                  => null,
        };
    }

    /**
     * Dos del mismo tipo y del mismo vínculo en menos de un año. Con una
     * periódica cada dos años y un solo inicio y un solo fin por vínculo, una de
     * las dos suele sobrar, o es de otro vínculo.
     *
     * @param  Collection<int, DeclaracionInformada>  $suyas
     * @return array{codigo: string, texto: string}|null
     */
    private function avisoDeDuplicado(DeclaracionInformada $f, Collection $suyas): ?array
    {
        $esta = $f->declaracion;
        $otra = $suyas->first(fn (DeclaracionInformada $s) => $s->declaracion->id !== $esta->id
            && $s->declaracion->tipo_declaracion === $esta->tipo_declaracion
            && $s->vinculo?->id === $f->vinculo?->id
            && abs($s->declaracion->fecha_declaracion->diffInDays($esta->fecha_declaracion)) < 365);

        return $otra
            ? self::aviso('duplicado', sprintf(
                'Tiene otra del mismo tipo y con el mismo vínculo, del %s.',
                $otra->declaracion->fecha_declaracion->format('d/m/Y'),
            ))
            : null;
    }

    /** @return array{codigo: string, texto: string} */
    private static function aviso(string $codigo, string $texto): array
    {
        return ['codigo' => $codigo, 'texto' => $texto];
    }
}
