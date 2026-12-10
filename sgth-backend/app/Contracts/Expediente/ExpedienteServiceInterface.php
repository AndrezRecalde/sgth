<?php

namespace App\Contracts\Expediente;

use App\Models\Expediente\DocumentoServidor;
use App\Models\Expediente\Servidor;
use Illuminate\Http\UploadedFile;

interface ExpedienteServiceInterface
{
    public function crearServidorBasico(array $datos): Servidor;

    public function actualizarServidor(int $id, array $datos): Servidor;

    public function subirDocumento(int $servidorId, array $datos, UploadedFile $archivo): DocumentoServidor;

    /**
     * @param array{tipo_documento: string, fecha_vencimiento?: ?string, descripcion?: ?string} $datos
     * @param array{nombre: string, tamanio: int, mime: string} $archivo
     */
    public function archivarDocumento(Servidor $servidor, array $datos, string $ruta, array $archivo, ?int $subidoPor): DocumentoServidor;

    public function obtenerExpedienteCompleto(int $servidorId): Servidor;

    public function listarServidores(array $filtros): mixed;

    /** @return \Illuminate\Support\Collection<int, Servidor> */
    public function buscarServidores(array $filtros, int $limite): \Illuminate\Support\Collection;

    public function servidorParaBuscador(int $servidorId): Servidor;

    public function exportarServidores(array $filtros): \Illuminate\Support\Collection;

    public function lineaDeTiempo(int $servidorId): \Illuminate\Support\Collection;
}
