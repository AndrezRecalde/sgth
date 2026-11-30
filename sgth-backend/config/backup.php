<?php

return [
    /*
    | Dónde está `pg_dump`. Por defecto se busca en el PATH, que es lo que
    | ocurre en el servidor; en una máquina de desarrollo Windows suele no
    | estar, y entonces hay que apuntar al ejecutable —por ejemplo
    | `C:\Program Files\PostgreSQL\18\bin\pg_dump.exe`— o a un envoltorio que
    | entre al contenedor de Docker.
    |
    | Tiene que ser de la misma versión que el servidor, o mayor: un `pg_dump`
    | más viejo se niega a volcar una base más nueva, y lo dice en su propio
    | mensaje de error, que el comando ahora muestra entero.
    */
    'pg_dump' => env('PG_DUMP_PATH', 'pg_dump'),

    /*
    | Cuántos segundos se le dan al volcado antes de matarlo. El de esta
    | institución tarda minutos, no segundos, así que el valor por defecto de
    | 60 s que trae el componente de procesos no sirve.
    */
    'tiempo_maximo' => (int) env('BACKUP_TIEMPO_MAXIMO', 3600),

    /*
    | Cuántos días se guardan los respaldos que genera la tarea diaria. Solo
    | se borran los que ella misma creó, nunca otros archivos que alguien haya
    | dejado en la carpeta.
    */
    'retencion_dias' => (int) env('BACKUP_RETENCION_DIAS', 30),
];
