<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Respaldo de la base con `pg_dump`.
 *
 * Hasta el 2026-11-29 la orden se armaba como una cadena de shell POSIX
 * —`PGPASSWORD="…" pg_dump … | gzip > archivo`— y se pasaba a `exec()`. Eso
 * tenía cuatro problemas, y los cuatro se notaban solo cuando fallaba:
 *
 *  - **No corre en Windows.** `cmd` no entiende el prefijo de variable de
 *    entorno ni tiene `gzip`, así que responde «"PGPASSWORD" no se reconoce
 *    como un comando interno o externo» y el respaldo diario de una máquina de
 *    desarrollo no existe (hallazgo N2 de la prueba de Acciones de Personal).
 *  - **La contraseña viajaba en la línea de comandos**, donde cualquier otro
 *    usuario de la máquina la ve en la lista de procesos; y si tiene una
 *    comilla, rompe la orden.
 *  - **`exec()` se queda solo con la salida estándar.** `pg_dump` escribe sus
 *    errores en la salida de errores, así que el motivo real —credenciales,
 *    versión incompatible, base inexistente— se perdía y el registro guardaba
 *    un «Código de salida: 1» que no dice nada.
 *  - **Sin tiempo máximo.** Un volcado colgado se queda colgado.
 *
 * Ahora la orden se pasa como lista de argumentos, sin shell de por medio, con
 * `PGPASSWORD` en el entorno del proceso; comprime `pg_dump` mismo con `-Z`,
 * que no necesita `gzip` instalado; y lo que diga en su salida de errores se
 * muestra y se registra tal cual.
 */
#[Signature('backup:base-datos')]
#[Description('Respalda la base de datos PostgreSQL con pg_dump, comprimida con gzip')]
class BackupBaseDatosCommand extends Command
{
    /** Lo que genera esta tarea, y lo único que su limpieza puede borrar. */
    private const PATRON = 'sgth_backup_*.sql.gz';

    public function handle(): int
    {
        $rutaDirectorio = storage_path('app/backups');

        if (! File::exists($rutaDirectorio)) {
            File::makeDirectory($rutaDirectorio, 0755, true);
        }

        $nombreArchivo = 'sgth_backup_'.now()->format('Y-m-d_H-i').'.sql.gz';
        $rutaArchivo = $rutaDirectorio.DIRECTORY_SEPARATOR.$nombreArchivo;
        $ejecutable = (string) config('backup.pg_dump', 'pg_dump');

        $resultado = Process::env(['PGPASSWORD' => (string) config('database.connections.pgsql.password')])
            ->timeout((int) config('backup.tiempo_maximo', 3600))
            ->run([
                $ejecutable,
                '--host='.config('database.connections.pgsql.host'),
                '--port='.config('database.connections.pgsql.port'),
                '--username='.config('database.connections.pgsql.username'),
                // Sin esto, unas credenciales malas dejan a `pg_dump` esperando
                // que alguien teclee la contraseña: en una tarea programada eso
                // es un proceso colgado hasta el tiempo máximo.
                '--no-password',
                // Que comprima él: así no hace falta `gzip` en el sistema ni un
                // redirector de shell, y el archivo sale igual que antes.
                '--compress=9',
                '--file='.$rutaArchivo,
                config('database.connections.pgsql.database'),
            ]);

        if ($resultado->successful() && File::exists($rutaArchivo) && File::size($rutaArchivo) > 0) {
            $peso = number_format(File::size($rutaArchivo) / 1048576, 1).' MB';

            Log::info("Backup de base de datos generado exitosamente: {$nombreArchivo} ({$peso})");
            $this->info("Backup exitoso: {$nombreArchivo} ({$peso})");

            $this->eliminarBackupsAntiguos($rutaDirectorio);

            return self::SUCCESS;
        }

        // Un volcado a medias es peor que ninguno: alguien lo tomaría por
        // bueno. Si el archivo quedó vacío o incompleto, se va.
        if (File::exists($rutaArchivo)) {
            File::delete($rutaArchivo);
        }

        $this->informarDelFallo($resultado->exitCode(), trim($resultado->errorOutput()), $ejecutable);

        return self::FAILURE;
    }

    /**
     * El motivo, tal como lo dio `pg_dump`, y qué revisar si no dijo nada.
     */
    private function informarDelFallo(?int $codigoSalida, string $errores, string $ejecutable): void
    {
        $motivo = $errores !== '' ? $errores : 'no dejó ningún mensaje de error.';

        Log::error("Falló la generación del backup de la base de datos (código {$codigoSalida}): {$motivo}");

        $this->error("Fallo al generar el backup (código {$codigoSalida}).");
        $this->line($motivo);

        // Lo más frecuente, y lo que el mensaje anterior no decía nunca: el
        // ejecutable no está donde se lo busca.
        $this->newLine();
        $this->line("Se intentó con «{$ejecutable}».");
        $this->line('Si no está instalado o no se encuentra, indique su ruta en PG_DUMP_PATH.');
    }

    /**
     * Borra los respaldos de esta tarea que pasaron de la retención.
     *
     * Solo los suyos: antes borraba **cualquier** archivo de la carpeta con más
     * de 30 días, así que un volcado que alguien hubiera dejado ahí a mano
     * —el de antes de una prueba, por ejemplo— desaparecía sin aviso.
     */
    private function eliminarBackupsAntiguos(string $rutaDirectorio): void
    {
        $dias = (int) config('backup.retencion_dias', 30);
        $limite = now()->subDays($dias)->getTimestamp();

        foreach (File::glob($rutaDirectorio.DIRECTORY_SEPARATOR.self::PATRON) as $archivo) {
            if (File::lastModified($archivo) >= $limite) {
                continue;
            }

            File::delete($archivo);
            Log::info('Backup antiguo eliminado: '.basename($archivo));
        }
    }
}
