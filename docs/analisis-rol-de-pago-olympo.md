# Rol de pago en Olympo: tablas y consulta

Análisis del 2026-12-01 sobre el respaldo `GAD_ESMERALDASV16_11262026.dump.gz` (generado el 26/11/2026 a las 22:01 UTC). Se restauró en local, en la base `olympo_analisis` del contenedor `sgth_postgres`.

Los respaldos y los dos PDF de prueba están en `C:\respaldos\olympo`, fuera del repositorio, porque traen datos personales y salariales de todo el personal.

## Qué es Olympo por dentro

- **Odoo 16 sobre PostgreSQL 16.11.** La base se llama `GAD_ESMERALDAS` y tiene 1 393 tablas. La nómina es la de Odoo, extendida por un módulo propio, `oly_hr_payroll`.
- **El PDF del rol** es el reporte QWeb `oly_hr_payroll.report_payslip`, que llama a la plantilla `oly_hr_payroll.payslip_data`. Las dos plantillas están guardadas en `ir_ui_view`.
- **El código Python no viene en el respaldo.** La función que elige qué líneas imprimir (`get_payslip_lines`) es Python. El criterio de abajo se dedujo de la plantilla y de los datos, y se comprobó contra toda la historia de roles.

## Los dos archivos recibidos

| Archivo | Qué es | ¿Sirve para el rol? |
|---|---|---|
| `.dump.gz` | `pg_dump` en formato *custom*, comprimido además con gzip | **Sí.** Es la base completa. |
| `.tar.gz` | Archivos del servidor, no la base: el *filestore* de Odoo (58 663 adjuntos), los XML de comprobantes del SRI (54 156) y la carpeta `PFX`, con certificados de firma electrónica (`.p12`/`.pfx`) y un `claves.txt` | **No.** No se abrió ni se extrajo nada. |

## Las tablas que arman el rol

| Tabla | Qué aporta | Cómo se une |
|---|---|---|
| `hr_payslip` | Un rol: un servidor, un mes y un tipo de nómina. Estado, totales, y el departamento, cargo y contrato vigentes en ese mes | — |
| `hr_payslip_line` | Una línea por regla, con su valor en `total` | `slip_id → hr_payslip.id` |
| `hr_salary_rule` | El concepto: nombre impreso (`name`), código (`code`) y si se imprime (`appears_on_confidential`) | `hr_payslip_line.salary_rule_id` |
| `hr_salary_rule_category` | Si la línea es ingreso, descuento, total o base (`category_type`) | `hr_salary_rule.category_id` |
| `hr_payslip_run` | El lote de nómina: período, tipo y observación (`notes`) | `hr_payslip.payslip_run_id` |
| `base_element` | El tipo de nómina: Mensual, Extra Rol, etc. | `hr_payslip_run.payroll_type_id` |
| `account_period` | El período (`date_start`, `date_stop`) | `hr_payslip_run.period_id` |
| `hr_employee` | Nombre, cédula (`identification_id`, o `passport_id` si no hay cédula) y correo (`work_email`) | `hr_payslip.employee_id` |
| `hr_department` | La ruta completa de la unidad (`complete_name`) | `hr_payslip.department_id` |
| `hr_job` | El cargo (`name`) | `hr_payslip.job_id` |
| `hr_contract` | La fecha de ingreso (`date_admission_institution`) | `hr_payslip.contract_id` |
| `res_company` | El nombre de la institución | `hr_payslip.company_id` |

**Opcional:** las etiquetas del servidor (`hr_employee_category`, a través de `employee_category_rel`). El PDF las imprime junto al cargo cuando existen.

**Departamento, cargo y contrato se toman del rol (`hr_payslip`), no del empleado.** Así, el rol de un mes pasado muestra la unidad y el cargo que tenía el servidor en ese mes. Además, `hr_employee.contract_id` está vacío.

**La cédula sirve de llave con el SGTH.** En `hr_employee` no hay cédulas repetidas (947 registros, 920 activos).

## Qué líneas imprime el PDF

Una línea sale en el PDF si cumple las tres condiciones:

1. su regla tiene `appears_on_confidential = true`;
2. su `total` es distinto de cero;
3. su `category_type` es de ingreso (empieza con `input`, o es `prv`) o de descuento (empieza con `out`).

Las categorías `net` (Total de ingresos, Total descuentos, Líquido a recibir) y `otr` (bases de cálculo) no se imprimen.

En el PDF, los **Totales** son la suma de las líneas impresas, y **A Pagar** es ingresos menos descuentos.

**Por qué los totales del PDF no coinciden con los de la tabla:** Olympo registra el aporte patronal dos veces, como ingreso (`INPUT_1025`) y como descuento (`OUT_3000`). Las dos líneas se anulan y ninguna se imprime, porque están marcadas como no confidenciales. Por eso `hr_payslip.total_income` y `total_discount` son mayores que los Totales del PDF. El líquido (`total_liquid`) sí coincide.

## Comprobación

- **Los dos PDF recibidos (octubre y noviembre de 2026)** cuadran con la consulta línea por línea.
- **Los 155 237 roles cerrados (`state = 'done'`)**, de diciembre de 2019 a octubre de 2026, cumplen todos que A Pagar calculado con este criterio = `total_liquid`.
- **Noviembre de 2026 estaba en borrador** cuando se sacó el respaldo: 664 roles, de los cuales 399 todavía no cuadraban porque Olympo los estaba calculando.

**Solo deben mostrarse los roles en estado `done`.** A los demás, Olympo les pone la marca de agua «DOCUMENTO NO VÁLIDO».

## Tipos de nómina

Un servidor puede tener varios roles en el mismo mes:

| `base_element.code` | Tipo | Qué trae | Cuándo | ¿Llega dinero? |
|---|---|---|---|---|
| `NM` | Mensual | Remuneración, horas extra, encargos, subrogaciones, aporte personal y descuentos. **Es el que llega hoy por correo.** | Cada mes | Sí |
| `EX` | Extra Rol | Fondos de reserva mensualizados: el 8,33 % de la base IESS del mes. En marzo y abril de 2025 trajo además retroactivos de antigüedad y alimentación, con descuento de sindicato | Cada mes | Sí, por transferencia (SPI) |
| `PR` | Provisión | La parte que se acumula del décimo tercero (1/12 de la base del mes) y del décimo cuarto (1/12 del SBU), para quien no los cobra mensualizados | Cada mes | **No.** Es un registro contable: el lote queda en estado `close` y ningún rol tiene SPI |
| `PPR` | Pago Provisión | El pago de lo acumulado: el décimo cuarto en marzo y el décimo tercero en diciembre. Puede traer el descuento de pensión alimenticia | Marzo y diciembre | Sí, por transferencia (SPI) |
| `LQ` | Liquidación | Liquidación al salir de la institución | 2 lotes en toda la historia, ninguno desde 2025 | Sí |

Los lotes también se separan por régimen, y el régimen va en el nombre del lote: `ROL EMPLEADOS`, `ROL CODIGO DE TRABAJO`, `ROL CONTRATADOS` y `ROL LOSEP JUBILADOS`.

**Desde abril de 2026 nadie tiene provisión de décimo cuarto.** En marzo la tenían 615 servidores, y de abril a octubre, ninguno. El décimo tercero sigue provisionándose. La causa está en la sección «Para Financiero».

## Consultas

Encabezado de los roles de un servidor y un mes:

```sql
select p.id                       as rol_id,
       co.name                    as institucion,
       tn.name                    as tipo_nomina,
       pe.date_start              as periodo_desde,
       pe.date_stop               as periodo_hasta,
       e.name                     as servidor,
       coalesce(e.identification_id, e.passport_id) as identificacion,
       d.complete_name            as departamento,
       e.work_email               as correo,
       j.name                     as cargo,
       ct.date_admission_institution as fecha_ingreso,
       p.state                    as estado,
       r.notes                    as observacion
from hr_payslip p
join hr_payslip_run r     on r.id  = p.payslip_run_id
join base_element tn      on tn.id = r.payroll_type_id
join account_period pe    on pe.id = r.period_id
join hr_employee e        on e.id  = p.employee_id
join res_company co       on co.id = p.company_id
left join hr_department d on d.id  = p.department_id
left join hr_job j        on j.id  = p.job_id
left join hr_contract ct  on ct.id = p.contract_id
where e.identification_id = :cedula
  and pe.date_start = :primer_dia_del_mes
  and p.state = 'done'
order by tn.id, p.id;
```

Detalle de un rol, tal como lo imprime el PDF:

```sql
select sr.name as concepto,
       case when c.category_type like 'input%' or c.category_type = 'prv' then l.total end as ingreso,
       case when c.category_type like 'out%' then l.total end as descuento
from hr_payslip_line l
join hr_salary_rule sr         on sr.id = l.salary_rule_id
join hr_salary_rule_category c on c.id  = sr.category_id
where l.slip_id = :rol_id
  and sr.appears_on_confidential
  and l.total <> 0
  and (c.category_type like 'input%' or c.category_type like 'out%' or c.category_type = 'prv')
order by l.sequence, l.id;
```

Totales: `sum(ingreso)`, `sum(descuento)`; A Pagar = la diferencia, que coincide con `hr_payslip.total_liquid`.

## Lo que no se pudo confirmar

- **La columna «Referencia».** La plantilla imprime `line['hours']`, que calcula el Python de `get_payslip_lines`. Está vacía en los dos PDF. Lo más probable es que sean las horas de las horas extra, pero para confirmarlo hace falta el PDF de un rol que tenga horas extra, o el código del módulo `oly_hr_payroll`.
- **El formato de los números.** Olympo imprime coma de miles y punto decimal (`1,212.00`).

## Decisiones (2026-12-01)

1. **Cómo llegan los datos:** por conexión directa a la base de Olympo. TIC dará más adelante la IP del servidor de base de datos de **prueba**. Mientras tanto, se desarrolla contra la base local `olympo_analisis`, que tiene el mismo esquema, así que nada espera a TIC.
2. **Qué se muestra:** el Mensual, el Extra Rol y el Pago Provisión, como roles. La Liquidación no se muestra. La Provisión iba a mostrarse como **décimos acumulados**, pero se descartó (decisión 6).
3. **Desde qué mes:** desde enero de 2024 (`hr_payslip.date_from >= '2024-01-01'`).
4. **Pantalla y PDF:** el servidor ve el rol completo en pantalla (encabezado, ingresos, descuentos y a pagar). Desde esa misma pantalla tiene un botón para descargarlo en PDF, con el estilo de la casa. Las dos cosas van juntas: verlo no obliga a descargarlo, y el PDF trae lo mismo que la pantalla.
5. **Quién ve:** en esta primera versión, solo el propio servidor.
6. **Los décimos acumulados no se muestran.** El análisis de abajo dejó ver que el valor no sale confiable de Olympo. Un valor que a veces se equivoca en plata le hace más daño al servidor que no tenerlo, y además sería que el SGTH calcule décimos, que no le toca. El plan se cierra con los PR 1 a 3.

## Por qué no hay acumulado de décimos

Cada Pago Provisión se comparó con la suma de las provisiones del mismo servidor en los 12 meses anteriores al pago. Es el ciclo legal: diciembre a noviembre para el décimo tercero y marzo a febrero para el décimo cuarto (régimen Costa).

| Décimo | Pago | Servidores | Cuadran por persona | Por contrato | Por contrato, menos lo cobrado cada mes |
|---|---|---|---|---|---|
| Tercero | dic-2024 | 580 | 473 (82 %) | 482 (83 %) | 479 (83 %) |
| Tercero | dic-2025 | 596 | 556 (93 %) | 569 (95 %) | 565 (95 %) |
| Cuarto | mar-2024 | 567 | 509 (90 %) | 516 (91 %) | 516 (91 %) |
| Cuarto | mar-2025 | 599 | 547 (91 %) | 559 (93 %) | 562 (94 %) |
| Cuarto | mar-2026 | 615 | 584 (95 %) | 604 (98 %) | 604 (98 %) |

Ninguna fórmula cuadra con todos, porque las provisiones son asientos contables y no lo que se va a pagar:

- **Cambios de contrato.** El Pago Provisión cubre solo lo provisionado con el contrato vigente. Lo del contrato anterior se liquida por otro lado.
- **Ajustes de golpe.** Quien cobraba un décimo cada mes y pasa a acumularlo recibe en un solo mes la provisión del año entero (por ejemplo, 430,83 en febrero de 2025), aunque la mayor parte ya la cobró mes a mes.
- **Casos sin explicar.** Aun con las dos cosas anteriores, quedan diferencias de hasta $1.185 que solo Financiero puede aclarar.

## Para Financiero

**La provisión del décimo cuarto está apagada desde el 4 de marzo de 2026.** Ese día, a las 09:46, el usuario de Olympo con id 21 cambió la regla `PRV_2005` («Décimo Cuarto Sueldo Provisión»): `amount_select` pasó de `code` (el cálculo en Python, que sigue escrito en la regla) a `fix`, con `amount_fix = 0.00`. Desde abril hay 4654 líneas de esa provisión, todas en cero.

Si fue a propósito, conviene saber cómo se pagará el décimo cuarto en marzo de 2027. Si no, la regla tiene que volver a `code`, y lo de abril en adelante habría que provisionarlo de nuevo. Las otras tres reglas de décimos (`PRV_2000`, `INPUT_1030` e `INPUT_1101`) siguen en `code`.

## Cómo llevarlo al SGTH (propuesta)

**Conexión.** Se repite el patrón de Sirha7:

- una conexión `olympo` (`pgsql`) en `config/database.php`, con variables `DB_OLYMPO_*` en `.env.example`;
- un usuario de solo lectura, `sgth_lectura`;
- un 503 con mensaje claro cuando Olympo no responde (`OlympoNoDisponibleException`).

Lo que hay que pedirle a TIC:

- IP, puerto y nombre de la base;
- que ejecute `sgth-backend/database/olympo/usuario_sgth_lectura.sql` en la base de Olympo. Crea `sgth_lectura` con `SELECT` **solo sobre las columnas** que arman el rol (de `hr_employee`, por ejemplo, el nombre, la cédula y el correo, y nada más), en solo lectura, con 15 segundos por consulta y 10 conexiones como máximo;
- que el servidor del SGTH pueda llegar al puerto de PostgreSQL de Olympo.

**Pruebas.** El CI no puede llegar a Olympo. En pruebas, la conexión `olympo` apunta a la base de pruebas, a un esquema propio (`olympo_pruebas`) donde se crean las 12 tablas con solo las columnas que se usan. El esquema se crea y se borra en cada prueba.

**Quién ve qué.** Solo el propio servidor, buscado por cédula:

- El backend toma la cédula del servidor vinculado a la sesión. El frontend nunca la envía.
- La busca en `hr_employee.identification_id`. En Olympo no hay cédulas repetidas, y los 786 empleados con roles desde 2024 tienen cédula de 10 dígitos.
- El detalle y el PDF de un rol se piden por su id. El backend comprueba que ese rol sea de la cédula de la sesión: sin esa comprobación, cualquiera vería el rol de otro cambiando el número.
- Si la cédula no está en Olympo, la pantalla lo dice («No encontramos roles de pago para su cédula»), en vez de mostrar una lista vacía sin explicación.

**PR propuestos:**

| PR | Qué | Depende de |
|---|---|---|
| 1 | Conexión `olympo`, servicio de lectura, esquema mínimo para pruebas y endpoints del Portal: lista por mes y detalle de un rol. Sin pantalla | — |
| 2 | Página del Portal «Mis roles de pago»: meses con sus roles (Mensual, Extra Rol, Pago Provisión) y el rol completo en pantalla (encabezado, ingresos, descuentos y a pagar) | PR 1 |
| 3 | Botón «Descargar PDF» en el rol de la pantalla: el mismo contenido, con el estilo de la casa | PR 1 y PR 2 |
| ~~4~~ | ~~Décimos acumulados (referencial)~~ — **descartado** (decisión 6) | — |

Los tres primeros son #731, #732 y #733, apilados en ese orden.

## Desarrollo local

Olympo vive en el mismo contenedor `sgth_postgres` (PostgreSQL 18), como una base aparte: `olympo_analisis`. No hace falta otro contenedor:

- PostgreSQL 18 lee un respaldo de la versión 16 sin problema, y para leer no hay diferencias.
- La base está en el volumen `sgth-dev_sgth_postgres_data`, así que sobrevive a reinicios y a que se recree el contenedor. Solo se pierde si se borra el volumen.
- El backend la alcanza por el mismo `127.0.0.1:5432`, con una segunda conexión, `olympo`.

En desarrollo, la conexión entra con un usuario local creado con el mismo script que ejecutará TIC (`database/olympo/usuario_sgth_lectura.sql`, con una contraseña local en vez de `<CONTRASENA>`). Así, si el código necesitara una columna de más, falla en local y no en el servidor de prueba. En el `.env` del backend:

```
DB_OLYMPO_HOST=127.0.0.1
DB_OLYMPO_PORT=5432
DB_OLYMPO_DATABASE=olympo_analisis
DB_OLYMPO_USERNAME=sgth_lectura
DB_OLYMPO_PASSWORD=<la contraseña local>
```

Para restaurarla de nuevo, desde Git Bash:

```bash
gzip -dc /c/respaldos/olympo/GAD_ESMERALDASV16_11262026.dump.gz | docker exec -i sgth_postgres sh -c 'cat > /tmp/olympo.dump'
docker exec sgth_postgres createdb -U postgres -E UTF8 -T template0 olympo_analisis
docker exec sgth_postgres pg_restore -U postgres -d olympo_analisis --no-owner --no-privileges -j 4 /tmp/olympo.dump
docker exec sgth_postgres rm /tmp/olympo.dump
sed "s/<CONTRASENA>/la-contraseña-local/" sgth-backend/database/olympo/usuario_sgth_lectura.sql | docker exec -i sgth_postgres psql -U postgres -d olympo_analisis
```

Tarda menos de un minuto. El usuario `sgth_lectura` es del servidor de PostgreSQL, no de la base, así que si ya existía, el último paso solo vuelve a darle los permisos.

En la base de desarrollo del SGTH (`sgth_desarrollo`), solo 1 de los 41 servidores tiene una cédula que está en Olympo: los demás son datos de prueba. Para ver la pantalla con datos hay que entrar con ese servidor.

## Base local de análisis

`olympo_analisis` en el contenedor `sgth_postgres` (1,4 GB). Hace de Olympo en desarrollo hasta que TIC dé el servidor de prueba, así que no hay que borrarla todavía. Cuando ya no haga falta:

```powershell
docker exec sgth_postgres dropdb -U postgres olympo_analisis
```
