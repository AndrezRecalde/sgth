<?php

namespace App\Services\Expediente\DocumentosIdentidad;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoCampanaDocumentos;
use App\Enums\EstadoEntregaDocumento;
use App\Enums\EstadoPedidoDocumento;
use App\Enums\TipoCertificadoVotacion;
use App\Models\Expediente\CampanaDocumentos;
use App\Models\Expediente\DocumentoServidor;
use App\Models\Expediente\EntregaDocumento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cómo va una campaña (docs/diseno-actualizacion-documentos-identidad.md, 7.2):
 * de los alcanzados el día que abrió, cuántos entregaron cada documento,
 * cuántos esperan validación, cuántos tienen un rechazo sin volver a subir y
 * cuántos no entregaron nada. También por unidad, los rechazos por motivo y
 * qué tipo de papeleta presentaron.
 *
 * «Entregado» es que el expediente tenga ese documento desde que abrió la
 * campaña, venga de una entrega validada o de Talento Humano (regla 9). Así
 * un servidor que está en dos campañas del mismo documento cumple las dos con
 * una sola entrega.
 */
final class AvanceCampana
{
    public function __construct(private readonly AlcanceCampana $alcance) {}

    /**
     * Lo que dice la lista de campañas: a cuántos alcanzó y cuántos ya
     * entregaron todo lo pedido. Una programada todavía no tiene lista.
     *
     * @return array{alcanzados: int, completos: int}|null
     */
    public function resumen(CampanaDocumentos $campana): ?array
    {
        if ($campana->estado() === EstadoCampanaDocumentos::PROGRAMADA) {
            return null;
        }

        $estados = $this->estados($campana);

        return ['alcanzados' => count($estados['por_servidor']), 'completos' => $this->completos($estados['por_servidor'])];
    }

    /**
     * Cuántos entregaron todo lo pedido.
     *
     * @param array<int, array<string, EstadoPedidoDocumento>> $porServidor
     */
    private function completos(array $porServidor): int
    {
        $completos = 0;

        foreach ($porServidor as $porDocumento) {
            $faltan = array_filter($porDocumento, fn (EstadoPedidoDocumento $e) => $e !== EstadoPedidoDocumento::ENTREGADO);
            $completos += $faltan === [] ? 1 : 0;
        }

        return $completos;
    }

    /**
     * @return array{
     *     alcanzados: int,
     *     completos: int,
     *     sin_cuenta: int,
     *     por_documento: list<array{tipo_documento: string, etiqueta: string, entregados: int, por_validar: int, rechazados: int, pendientes: int}>,
     *     por_unidad: list<array{unidad_id: int|null, unidad: string, alcanzados: int, por_documento: list<array{tipo_documento: string, entregados: int, por_validar: int, rechazados: int, pendientes: int}>}>,
     *     rechazos_por_motivo: list<array{tipo_documento: string, motivo: string, cantidad: int}>,
     *     papeletas_por_tipo: list<array{tipo_certificado: string, etiqueta: string, cantidad: int}>
     * }|null
     */
    public function detalle(CampanaDocumentos $campana): ?array
    {
        if ($campana->estado() === EstadoCampanaDocumentos::PROGRAMADA) {
            return null;
        }

        $estados = $this->estados($campana);
        $documentos = $campana->documentos();

        $contar = function (array $servidorIds) use ($estados, $documentos): array {
            return array_map(function (DocumentoDeIdentidad $documento) use ($servidorIds, $estados) {
                $cuenta = ['entregados' => 0, 'por_validar' => 0, 'rechazados' => 0, 'pendientes' => 0];

                foreach ($servidorIds as $id) {
                    $cuenta[match ($estados['por_servidor'][$id][$documento->value]) {
                        EstadoPedidoDocumento::ENTREGADO   => 'entregados',
                        EstadoPedidoDocumento::POR_VALIDAR => 'por_validar',
                        EstadoPedidoDocumento::RECHAZADO   => 'rechazados',
                        EstadoPedidoDocumento::PENDIENTE   => 'pendientes',
                    }]++;
                }

                return ['tipo_documento' => $documento->value, ...$cuenta];
            }, $documentos);
        };

        $todos = array_keys($estados['por_servidor']);

        $porDocumento = array_map(
            fn (array $fila) => [
                'tipo_documento' => $fila['tipo_documento'],
                'etiqueta'       => DocumentoDeIdentidad::from($fila['tipo_documento'])->etiqueta(),
                'entregados'     => $fila['entregados'],
                'por_validar'    => $fila['por_validar'],
                'rechazados'     => $fila['rechazados'],
                'pendientes'     => $fila['pendientes'],
            ],
            $contar($todos),
        );

        $porUnidad = [];
        foreach ($estados['unidades'] as $unidadId => $unidad) {
            $porUnidad[] = [
                'unidad_id'     => $unidadId === 0 ? null : $unidadId,
                'unidad'        => $unidad['nombre'],
                'alcanzados'    => count($unidad['servidores']),
                'por_documento' => $contar($unidad['servidores']),
            ];
        }
        usort($porUnidad, fn ($a, $b) => strcmp($a['unidad'], $b['unidad']));

        return [
            'alcanzados'          => count($todos),
            'completos'           => $this->completos($estados['por_servidor']),
            'sin_cuenta'          => $estados['sin_cuenta'],
            'por_documento'       => $porDocumento,
            'por_unidad'          => $porUnidad,
            'rechazos_por_motivo' => $this->rechazosPorMotivo($campana),
            'papeletas_por_tipo'  => $this->papeletasPorTipo($campana),
        ];
    }

    /**
     * Quienes todavía no entregaron algo de lo pedido, para el Excel que
     * Talento Humano reparte a las unidades (diseño, 7.2): uno por persona y
     * documento, por unidad y apellido, con el motivo del último rechazo. Lo
     * que se haga con ellos lo decide Talento Humano fuera del sistema (D6).
     *
     * @return list<array{cedula: string, nombre: string, unidad: string, regimen: string|null, documento: string, estado: EstadoPedidoDocumento, motivo_rechazo: string|null, con_cuenta: bool}>
     */
    public function incumplidos(CampanaDocumentos $campana): array
    {
        if ($campana->estado() === EstadoCampanaDocumentos::PROGRAMADA) {
            return [];
        }

        $estados = $this->estados($campana);
        $filas = [];

        foreach ($estados['por_servidor'] as $id => $porDocumento) {
            foreach ($porDocumento as $documento => $estado) {
                if ($estado === EstadoPedidoDocumento::ENTREGADO) {
                    continue;
                }

                $filas[] = [
                    ...$estados['personas'][$id],
                    'documento'      => DocumentoDeIdentidad::from($documento)->etiqueta(),
                    'estado'         => $estado,
                    'motivo_rechazo' => $estados['motivos'][$documento][$id] ?? null,
                ];
            }
        }

        usort($filas, fn (array $a, array $b) => [$a['unidad'], $a['nombre'], $a['documento']]
            <=> [$b['unidad'], $b['nombre'], $b['documento']]);

        return $filas;
    }

    /**
     * El estado de cada alcanzado frente a cada documento, sus unidades y
     * cuántos no tienen cuenta activa en el Portal.
     *
     * @return array{
     *     por_servidor: array<int, array<string, EstadoPedidoDocumento>>,
     *     unidades: array<int, array{nombre: string, servidores: list<int>}>,
     *     sin_cuenta: int,
     *     personas: array<int, array{cedula: string, nombre: string, unidad: string, regimen: string|null, con_cuenta: bool}>,
     *     motivos: array<string, array<int, string>>
     * }
     */
    private function estados(CampanaDocumentos $campana): array
    {
        $this->alcance->fijar($campana);

        $alcanzados = DB::table('campana_documentos_alcanzados as a')
            ->join('servidores as s', 's.id', '=', 'a.servidor_id')
            ->leftJoin('unidades_administrativas as u', 'u.id', '=', 's.unidad_administrativa_id')
            ->where('a.campana_id', $campana->id)
            ->orderBy('s.id')
            ->get([
                's.id', 's.cedula', 's.nombre', 's.segundo_nombre', 's.apellido', 's.segundo_apellido',
                's.regimen_laboral', 's.unidad_administrativa_id', 'u.nombre as unidad',
            ]);

        $ids = $alcanzados->pluck('id')->map(fn ($id) => (int) $id)->all();
        $desde = $campana->abre_el->copy()->startOfDay();

        $porServidor = [];
        $unidades = [];
        $motivos = [];
        foreach ($alcanzados as $fila) {
            $unidadId = (int) ($fila->unidad_administrativa_id ?? 0);
            $unidades[$unidadId] ??= ['nombre' => $fila->unidad ?? 'Sin unidad', 'servidores' => []];
            $unidades[$unidadId]['servidores'][] = (int) $fila->id;
            $porServidor[(int) $fila->id] = [];
        }

        foreach ($campana->documentos() as $documento) {
            $entregados = $ids === [] ? [] : array_flip(DocumentoServidor::whereIn('servidor_id', $ids)
                ->where('tipo_documento', $documento->value)
                ->where('created_at', '>=', $desde)
                ->distinct()
                ->pluck('servidor_id')
                ->map(fn ($id) => (int) $id)
                ->all());

            $porValidar = $ids === [] ? [] : array_flip(EntregaDocumento::whereIn('servidor_id', $ids)
                ->where('tipo_documento', $documento->value)
                ->where('estado', EstadoEntregaDocumento::POR_VALIDAR)
                ->pluck('servidor_id')
                ->map(fn ($id) => (int) $id)
                ->all());

            // La última entrega de cada uno desde que abrió: si es un
            // rechazo, todavía no volvió a subir.
            $ultimas = [];
            if ($ids !== []) {
                EntregaDocumento::whereIn('servidor_id', $ids)
                    ->where('tipo_documento', $documento->value)
                    ->where('estado', '!=', EstadoEntregaDocumento::RETIRADA)
                    ->where('created_at', '>=', $desde)
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->get(['servidor_id', 'estado', 'motivo_rechazo'])
                    ->each(function (EntregaDocumento $entrega) use (&$ultimas) {
                        $ultimas[(int) $entrega->servidor_id] = $entrega;
                    });
            }

            foreach ($ids as $id) {
                $porServidor[$id][$documento->value] = match (true) {
                    isset($entregados[$id])                                    => EstadoPedidoDocumento::ENTREGADO,
                    isset($porValidar[$id])                                    => EstadoPedidoDocumento::POR_VALIDAR,
                    ($ultimas[$id] ?? null)?->estado === EstadoEntregaDocumento::RECHAZADA => EstadoPedidoDocumento::RECHAZADO,
                    default                                                    => EstadoPedidoDocumento::PENDIENTE,
                };

                if ($porServidor[$id][$documento->value] === EstadoPedidoDocumento::RECHAZADO) {
                    $motivos[$documento->value][$id] = (string) $ultimas[$id]->motivo_rechazo;
                }
            }
        }

        $conCuenta = $ids === [] ? [] : array_flip(User::whereIn('servidor_id', $ids)
            ->where('activo', true)
            ->distinct()
            ->pluck('servidor_id')
            ->map(fn ($id) => (int) $id)
            ->all());

        $personas = [];
        foreach ($alcanzados as $fila) {
            $personas[(int) $fila->id] = [
                'cedula'     => (string) $fila->cedula,
                'nombre'     => trim(implode(' ', array_filter([
                    $fila->apellido, $fila->segundo_apellido, $fila->nombre, $fila->segundo_nombre,
                ]))),
                'unidad'     => $fila->unidad ?? 'Sin unidad',
                'regimen'    => $fila->regimen_laboral,
                'con_cuenta' => isset($conCuenta[(int) $fila->id]),
            ];
        }

        return [
            'por_servidor' => $porServidor,
            'unidades'     => $unidades,
            'sin_cuenta'   => count($ids) - count($conCuenta),
            'personas'     => $personas,
            'motivos'      => $motivos,
        ];
    }

    /** @return list<array{tipo_documento: string, motivo: string, cantidad: int}> */
    private function rechazosPorMotivo(CampanaDocumentos $campana): array
    {
        return EntregaDocumento::where('campana_id', $campana->id)
            ->where('estado', EstadoEntregaDocumento::RECHAZADA)
            ->select('tipo_documento', 'motivo_rechazo', DB::raw('count(*) as cantidad'))
            ->groupBy('tipo_documento', 'motivo_rechazo')
            ->orderByDesc('cantidad')
            ->orderBy('motivo_rechazo')
            ->orderBy('tipo_documento')
            ->toBase()
            ->get()
            ->map(fn ($fila) => [
                'tipo_documento' => (string) $fila->tipo_documento,
                'motivo'         => (string) $fila->motivo_rechazo,
                'cantidad'       => (int) $fila->cantidad,
            ])
            ->all();
    }

    /** @return list<array{tipo_certificado: string, etiqueta: string, cantidad: int}> */
    private function papeletasPorTipo(CampanaDocumentos $campana): array
    {
        if (! $campana->pide(DocumentoDeIdentidad::PAPELETA)) {
            return [];
        }

        $cuentas = EntregaDocumento::where('campana_id', $campana->id)
            ->where('tipo_documento', DocumentoDeIdentidad::PAPELETA)
            ->where('estado', EstadoEntregaDocumento::VALIDADA)
            ->select('tipo_certificado', DB::raw('count(*) as cantidad'))
            ->groupBy('tipo_certificado')
            ->toBase()
            ->pluck('cantidad', 'tipo_certificado');

        return array_map(fn (TipoCertificadoVotacion $tipo) => [
            'tipo_certificado' => $tipo->value,
            'etiqueta'         => $tipo->etiqueta(),
            'cantidad'         => (int) ($cuentas[$tipo->value] ?? 0),
        ], TipoCertificadoVotacion::cases());
    }
}
