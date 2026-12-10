<?php

namespace App\Console\Commands;

use App\Services\Expediente\DocumentosIdentidad\EntregaDocumentoService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Borra las fotos de la cédula y la papeleta que se rechazaron o se retiraron,
 * 30 días después del cierre de su campaña
 * (docs/diseno-actualizacion-documentos-identidad.md, D8 y sección 8). Es la
 * copia de un documento de identidad: no se guarda más de lo necesario. Queda
 * el registro de la entrega, sin sus archivos.
 */
class LimpiarEntregasDocumentoCommand extends Command
{
    protected $signature = 'sgth:documentos:limpiar-entregas {--fecha= : Fecha de corte (Y-m-d), por defecto hoy}';

    protected $description = 'Borra las fotos de las entregas de cédula y papeleta rechazadas o retiradas, 30 días después del cierre de su campaña.';

    public function handle(EntregaDocumentoService $entregas): int
    {
        $hoy = $this->option('fecha') ? Carbon::parse($this->option('fecha')) : today();
        $borradas = $entregas->borrarArchivosVencidos($hoy);

        $this->info("{$borradas} entrega(s) rechazada(s) o retirada(s) quedaron sin sus archivos al {$hoy->format('d/m/Y')}.");

        return self::SUCCESS;
    }
}
