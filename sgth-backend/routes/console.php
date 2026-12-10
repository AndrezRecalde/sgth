<?php

use App\Jobs\Asistencia\VencerPermisosJob;
use App\Jobs\Dispensario\VerificarAlertasInventarioJob;
use App\Jobs\GenerarPeriodosAnualesJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tarea 8: Alertas Dispensario
Schedule::job(new VerificarAlertasInventarioJob)->dailyAt('06:00');

// El SLA de la mesa de ayuda (TIC, fase 3.2): la alerta de por vencer, el
// escalamiento de los vencidos y el cierre automático de los resueltos sin
// respuesta. Reemplaza al job que escribía un estado `escalado` inexistente.
Schedule::command('sgth:helpdesk:seguimiento')
    ->everyFifteenMinutes()
    ->onOneServer()
    ->withoutOverlapping();

// Generación automática de reportes LOTAIP Art. 7 — APAGADA a propósito.
//
// Publica en `storage/app/public/lotaip/`, que se sirve por URL directa y sin
// autenticación, y no todos los reportes que arma están construidos: la
// estructura orgánica todavía trae dos filas de ejemplo. Publicar eso como
// información de transparencia es peor que no publicar nada. La nómina
// consolidada ya no está entre ellos: desde el 2026-10-20 el SGTH no calcula la
// nómina.
//
// El distributivo de sueldos sí está hecho: dejó de cortarse en diez y de
// consultar columnas que no existen, y desde el 2026-11-17 lee de la masa
// salarial, con la remuneración de cada vínculo (docs/diseno-masa-salarial.md,
// D10). Eso no la enciende: volver a encenderla debe ser una decisión, no el
// efecto secundario de arreglar un reporte.
//
// Schedule::command('lotaip:generar-reportes')->dailyAt('01:00');

// Plazos del Art. 183 del Código del Trabajo en los trámites de visto bueno.
// `onOneServer()` como sus cinco vecinos: solo escribe avisos en el log, pero
// con dos máquinas corriendo el planificador los escribía dos veces.
Schedule::command('sgth:visto-bueno:control-plazos')
    ->weekdays()
    ->dailyAt('07:00')
    ->onOneServer();

// Plazos procesales del sumario administrativo (LOSEP): notificación dentro de
// 3 días hábiles de la apertura, resolución dentro de 10 desde el informe.
//
// El comando existía desde el primer sprint del módulo y nunca se programó, así
// que el control solo corría cuando alguien lo lanzaba a mano: en producción
// ningún sumario avisaba jamás de haber caducado, y la caducidad de un sumario
// es la que deja sin efecto la sanción. Es el mismo caso de `VencerPermisosJob`
// anotado más abajo.
//
// En días laborables porque los plazos se cuentan en días hábiles: un sábado no
// vence nada y no hay nada que revisar. A las 07:15 para no pisarse con el de
// visto bueno.
Schedule::command('sgth:disciplinario:control-plazos')
    ->weekdays()
    ->dailyAt('07:15')
    ->onOneServer();

// El motor de efectos con fecha (fase 1.6): lo registrado que rige hoy surte
// efecto al empezar el día, antes que los demás comandos lean el vínculo. La
// fecha ya venía autorizada en la Acción de Personal: no hay nada que revisar.
Schedule::command('sgth:acciones:aplicar-vigentes')
    ->dailyAt('00:30')
    ->onOneServer();

// Las credenciales (Comunicación Social, fase 3.1): vencen con la fecha de fin
// del contrato. Después del motor de efectos, para que lea el vínculo de hoy;
// lo demás —la foto, el cese— ya las puso al día en el momento.
Schedule::command('sgth:credenciales:conciliar')
    ->dailyAt('00:45')
    ->onOneServer();

// Vencimiento de contratos de Servicios Profesionales y, desde la fase 2.1, de
// servicios ocasionales: genera la cesación en borrador para que Talento Humano
// la revise. Nada se da de baja sin aprobación.
Schedule::command('sgth:contratos:detectar-vencidos')
    ->dailyAt('05:00')
    ->onOneServer();

// Cierre de subrogaciones y encargos cuyo plazo venció. Aquí no se genera nada
// para revisar —a diferencia de los contratos vencidos—: la fecha de fin ya
// venía autorizada en la Acción de Personal.
Schedule::command('sgth:subrogaciones:caducar')
    ->dailyAt('05:30')
    ->onOneServer();

// Vacaciones aprobadas que ya terminaron pasan a gozada. Como las
// subrogaciones, no hay nada que revisar: las fechas venían aprobadas.
Schedule::command('sgth:vacaciones:marcar-gozadas')
    ->dailyAt('05:45')
    ->onOneServer();

// Turnos del Dispensario que quedaron esperando el día anterior: pasan a «no
// se presentó». Nada los cerraba y se quedaban en la cola para siempre. Pasada
// la medianoche, para que la cola del día empiece limpia; los que quedaron «en
// consulta» no se tocan.
Schedule::command('sgth:dispensario:cerrar-turnos-vencidos')
    ->dailyAt('00:10')
    ->onOneServer();

// Las fotos de la cédula y la papeleta que se rechazaron o se retiraron se
// borran 30 días después del cierre de su campaña: es la copia de un documento
// de identidad y no se guarda más de lo necesario (diseño de la actualización
// de documentos de identidad, D8). Queda el registro de la entrega.
Schedule::command('sgth:documentos:limpiar-entregas')
    ->dailyAt('04:15')
    ->onOneServer();

// Tarea 8: Backup Automático Diario
Schedule::command('backup:base-datos')
    ->dailyAt('02:00')
    ->onOneServer();

// Los tokens del API caducan a las 24 horas (config/sanctum.php), pero Sanctum
// solo los rechaza: siguen en `personal_access_tokens` hasta que alguien los
// borre. `--hours=24` deja un día de margen desde que caducaron, así que se van
// los emitidos hace más de dos días.
Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('03:30')
    ->onOneServer();

// Viáticos: llegada la salida pasan a «en comisión»; llegado el regreso, a
// «pendiente de liquidación», que es cuando empieza el plazo de 4 días hábiles
// para liquidar. Dependía de un botón que nadie estaba obligado a pulsar. Cada
// hora, porque el viaje empieza y termina a una hora concreta y el servidor
// debe ver su liquidación abierta el mismo día que vuelve.
Schedule::command('sgth:viaticos:avanzar-estados')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping();

// Las 72 horas laborables del Art. 33 de la LOSEP: el permiso cuyo respaldo
// físico no llegó a Recepción dentro del plazo pasa a falta injustificada.
//
// El job existía desde el primer sprint del módulo y nunca se programó, así
// que la regla solo corría dentro de su propio test: en producción ningún
// permiso caducaba jamás y todos quedaban «pendientes» para siempre. Se corre
// en días laborables porque el plazo se cuenta en días hábiles; un sábado no
// vence nada y no hay nada que revisar.
Schedule::job(new VencerPermisosJob)
    ->weekdays()
    ->dailyAt('06:15')
    ->onOneServer();

Schedule::call(function () {
    GenerarPeriodosAnualesJob::dispatch(now()->year);
})->yearlyOn(1, 1, '00:00')
  ->name('generar-periodos-vacaciones')
  ->withoutOverlapping()
  // `withoutOverlapping()` solo impide que se pise consigo misma en la MISMA
  // máquina. Sin esto, con más de un servidor corriendo el planificador, cada
  // uno abriría los períodos de la plantilla entera el 1 de enero. El de
  // permisos ya lo lleva.
  ->onOneServer();


// Préstamo de equipos de TIC (fase 2.4): la reserva que no se retiró dentro del
// margen libera su horario, y salen el recordatorio de devolución y el aviso de
// vencido. Cada quince minutos, porque los préstamos son por horas.
Schedule::command('sgth:prestamos:seguimiento')
    ->everyFifteenMinutes()
    ->onOneServer()
    ->withoutOverlapping();
