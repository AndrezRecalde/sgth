# Diseño del subsistema de TIC: Mesa de Ayuda, Inventario y Préstamo de Equipos Informáticos

**SGTH — GAD Provincial de Esmeraldas** · Versión 2, 13 de octubre de 2026 · Base: `main` en `3ba9c2e1`

Estado: **diseño decidido**. Todas las decisiones de la sección 9 están tomadas: D1, D2, D12 y D13 con respuestas propias de TIC y las demás aceptando la propuesta (13-10-2026). El cuestionario del 16-10-2026 (fase 5.4 y puesta en producción) también está respondido: TIC aceptó todas las propuestas, y la única pregunta abierta es el dominio (sección 9.1).

Marcas que usa el documento:

- **[Hoy]**: lo que existe en `main`.
- **[Excel]**: lo que sale del archivo *Inventario P2026 Actual1.xlsm*, pestaña «Equipos».
- **[Propuesta]**: lo que se plantea construir.
- **[Dn]**: decisión de la Unidad de TIC (sección 9).

---

## 1. Resumen

1. **El subsistema no parte de cero.** El backend ya tiene un **Módulo 12 (Inventario TI)** y un **Módulo 13 (Helpdesk)** hechos en mayo de 2026, en buena parte generados por scripts. Tienen tablas, modelos, servicios, rutas y algunas pruebas, pero **las tablas están vacías, no hay ni una pantalla** y una parte importante del código es simulada o está rota (sección 3). El trabajo consiste en **rediseñar y terminar** eso, no en construir al lado.
2. **Se propone un cuarto subsistema, «Tecnologías» (`/tic`)**, junto a Talento Humano, Dispensario y Portal. Hoy el rol `tecnico-dtic` entra al Dispensario por error.
3. **El servidor público usa la Mesa de Ayuda desde el Portal**, con «Mis tickets» (el enlace ya está en el menú y lleva a una página que no existe). También ve sus equipos en «Mis equipos».
4. **El inventario se carga desde el Excel** con un comando que primero simula y entrega un informe de coincidencias. Lo que no se pueda emparejar con seguridad (funcionario, área, piso) queda marcado para revisar a mano.
5. **Los dos módulos se enlazan.** Un ticket de hardware se abre sobre un equipo concreto y, al resolverse, deja su mantenimiento en la ficha del equipo. Eso es lo que hoy hace a mano la columna «SOPORTE» del Excel.
6. **Préstamo de equipos (agregado el 13-10-2026).** TIC presta proyectores, parlantes, auriculares y otros equipos por horas o días. Queda registrada la fecha y la hora de entrega y de devolución, y el servidor ve desde el Portal si cada equipo está libre u ocupado (sección 4.6).
7. **Plan:** 6 fases y 19 PRs, más 5 opcionales (sección 8). Primero los cimientos y el inventario; después los préstamos; luego la mesa de ayuda, que arranca en 2027; al final el tablero y los reportes.

---

## 2. Lo que dice el Excel

### 2.1 La pestaña «Equipos»

Es la tabla `Computadoras`, con **376 equipos** y 33 columnas, de las cuales 13 están ocultas. Las columnas se agrupan en bloques, uno por cada encabezado combinado de la fila 1.

| Bloque | Columnas | Lo que es | Cómo queda en el sistema |
|---|---|---|---|
| Ubicación | `PISO` | 1ER…6TO y PB (edificio matriz); SM (San Mateo), DM (Dispensario), UNAMY (UNAMYDESC). Vacío en 25 filas. Una observación dice «Equipo en Quinindé». | Catálogo **ubicaciones**: sede + piso |
| Código GADPE | `ANTERIOR` | Código contable del bien: `007-01-010-NNNNN` (computadores, 132), `007-01-028-NNNNN` (portátiles, 28), `007-01-005` (3). Hay 179 llenos y 15 con basura («MEMO 012», «NOVEDAD», «KARELIZ UTILIZA»). | `codigo_anterior` |
| | `TERREMOTO` | Columna vacía y oculta. | Se descarta |
| | `ACTUAL` | **Código institucional vigente**, único y presente en las 376 filas. Tres valores no son números: «OJO», «005578» y «revisado con el Inventario». | `codigo_institucional`, la llave del equipo |
| Funcionario | `ASIGNADO` | Nombre de quien lo usa, en texto libre y con mayúsculas mezcladas. Vacío en 16 filas. | Asignación vigente a un **servidor** |
| Departamento | `AREA`, `PROCESO` | 24 áreas con siglas propias (TTHH, DASIP, FODEPRO, CRD, GACIT…) y 31 procesos. | Unidad administrativa del SGTH, con una tabla de equivalencias |
| Tipo de bien | `TIPO`, `SUBTIPO` | COMPUTADOR (309) y PORTÁTIL (66). Subtipos: TODO EN UNO (190), COMPLETO (83), CPU (34), PORTÁTIL (66), MAC (2). | Tipo y subtipo de bien |
| Detalle | `Marca`, `Modelo`, `Serie`, `Fecha de Compra` | 18 marcas (DELL, HP, HURRICANE, LENOVO, ARI…) y 53 modelos (26 dicen «S/N»). La serie es única salvo dos «S/N». Fechas de compra de 2007 a 2026. | Ficha del equipo; la serie admite vacío |
| Mantenimiento preventivo | `Mantenimiento SOFTWARE 2025`, `TÉCNICO MANTENIMIENTO 2025` | Número de soporte y técnico (Loor, Ayoví, Apráez, Vasco, Delgado). 156 equipos. | Mantenimientos del equipo |
| | `NOMBRE EQUIPO`, `USUARIO` | Nombre en la red (`LEG-EZATIZABAL`) y cuenta del dominio (`ezatizabal`). 108 equipos. | Datos de red del equipo |
| | `MANTENIMIENTO / VIGENCIA TECNOLÓGICA` | Texto del contrato con el proveedor: proceso (`SIE-GADPE-018-2021`), cronograma («julio 2024, 2025, 2026») y administrador del contrato (Carlos Batioja, José Luis Mina, Jean Loor). En otras 118 filas trae solo un número de soporte. | **Contrato de vigencia tecnológica** enlazado al equipo |
| | `CUSTODIA ADMINISTRATIVO` | Un segundo nombre en 20 equipos, distinto del de quien lo usa. | [D3] |
| Cambio a SSD | `TIPO DE DISCO DURO`, `SOPORTE` | SSD o HDD, con su soporte. 11 equipos. | Repotenciación (un tipo de mantenimiento) y el disco en las características |
| Traspaso de custodio | `SOPORTE.`, `Memorando Nº … GADPE-HAP-GTIC-AAAA`, `USUARIO ANTERIOR` | 58 traspasos con su soporte, su memorando y la persona anterior. | Historial de asignaciones |
| Dado de baja | `SOPORTES`, `Memorando…3` | Bajas **parciales**: «MONITOR DADO DE BAJA», «TECLADO… MEMO 547». | Baja de un componente |
| Terremoto abril/2025 | `SOPORTE TERREMOTO`, `TÉCNICO` | 2 equipos. La pestaña TERREMOTO trae 55. | Evento o incidente masivo [D9] |
| Novedades | `OBSERVACIÓN`, `Novedades Dominio`, `ESTADO EQUIPO` | Texto libre. Estado: BUENO (55) y REGULAR (19), más 5 frases sueltas. | Condición física y observaciones |

### 2.2 Reglas de negocio que se desprenden

1. **Un equipo se identifica por su código institucional** (`ACTUAL`). El código anterior y la serie son datos de búsqueda, no la llave.
2. **El equipo está asignado a una persona y está físicamente en un lugar.** La unidad sale de la persona, salvo en equipos sin asignar (en bodega de TIC, en un área común o compartidos).
3. **Todo lo que le pasa al equipo deja un número de «SOPORTE».** Esos enteros (unos 32 000 a 48 800) **no son fechas**: son números de atención de un sistema de soporte. 237 de los 376 equipos tienen al menos uno. Salen de un sistema antiguo que no se puede exportar. La Mesa de Ayuda nueva arranca en 2027 con su propia numeración, y desde entonces cada evento del equipo nace de un ticket o queda enlazado a uno. Los números viejos se conservan solo como referencia en el historial del equipo (D1, resuelta en la sección 7).
4. **El traspaso de custodio lleva un memorando de TIC** (`Memorando Nº NNN GADPE-HAP-GTIC-AAAA`) y conserva al usuario anterior.
5. **Un equipo «COMPLETO» son varias piezas** (CPU, monitor, teclado, mouse), y cada pieza puede tener su propio código («INCLUYE MONITOR: 1736 - 007-01-010-03767»). Se dan de baja por separado: en la pestaña «Dado de baja» aparece «solo queda el monitor». Se propone que **los componentes con código sean equipos propios, enlazados al principal**.
6. **La vigencia tecnológica es un contrato con su cronograma.** Cubre a todos los equipos de un mismo proceso de compra, tiene un administrador y fija fechas de mantenimiento.
7. **El mantenimiento preventivo se planifica por campaña.** La pestaña «Planificador de proyectos» lo hace por piso, con un técnico, número de equipos, fechas y porcentaje de avance.
8. **Calidad de datos:** hay nombres en texto libre, siglas de área propias, estados escritos como frases, memorandos escritos en la columna de códigos y 3 códigos que no lo son. **La carga no puede ser ciega** (sección 7).

### 2.3 Las otras pestañas

No son el foco pedido, pero el modelo las debe admitir sin rediseño:

- **IMPRESORAS (86), MONITORES (24) y SCANER (28)** usan el mismo esquema: código anterior y nuevo, clase, marca, modelo, serie, custodio, departamento y estado. Impresoras agrega IP o conexión y el consumible.
- **MANTENIMIENTO** es la lista de impresoras con contrato de mantenimiento.
- **tONERSSS, Hoja1, Hoja5, Hoja6, Hoja7, TBC y TBD** son el control de **consumibles** (tóner y tinta): adquisiciones, entregas y saldo por impresora. Es un módulo aparte, que se propone para la fase 5.
- **DADO DE BAJA (144)** es el registro de bajas, con soporte, memorando y lo que quedó del equipo.
- **Dashboar** es una tabla dinámica de equipos por área. Pasa a ser el tablero.

---

## 3. Auditoría del código actual

### 3.1 Lo que existe

| Capa | Inventario TI (Módulo 12) | Helpdesk (Módulo 13) |
|---|---|---|
| Tablas | `bienes_informaticos`, `asignaciones_bien`, `mantenimientos_bien`, `tipos_bien`, `marcas`, `origenes_bien`. **Las seis vacías.** | `tickets`, `comentarios_ticket`, `categorias_ticket`, `slas`, `areas_dtic`, `tecnicos_dtic`, `encuestas_satisfaccion`, `base_conocimiento`. **Todas vacías.** |
| Modelos | `app/Models/InventarioTi/*`, varios minificados en una línea | `app/Models/Helpdesk/*`, la mayoría minificados en una línea |
| Servicio | `InventarioTiService` (357 líneas) con su interfaz | `HelpdeskService` y `SlaService` con sus interfaces; `EnviarAlertaSlaJob` cada 15 minutos |
| Rutas | `routes/api.php:1063-1105`, prefijo `inventario`, protegidas con `role:` | `routes/api.php:1107-1174`, prefijo `helpdesk`, con `role:` y partes sin protección |
| Pruebas | `tests/Feature/InventarioTi/` (3 archivos) | `tests/Feature/Helpdesk/` (2 archivos, llaman al servicio y no a la API) |
| Frontend | Nada | Solo la entrada «Mis Tickets» del Portal (`nav.ts:534`), que apunta a una página inexistente |

### 3.2 Lo que sirve

- **Asignar, devolver y el acta de entrega-recepción en PDF** (`InventarioTiService.php:198-310`, `resources/views/pdf/inventario/acta-entrega.blade.php`). Se arregló en septiembre (#28, #34, #35) y tiene pruebas.
- **La desvinculación ya consume el inventario**: el paso «devolución de bienes» lee `AsignacionBien` (`DesvinculacionService.php:335-343, 544-561`). **No se puede romper.**
- La estructura de tablas sirve como base: equipo, asignación (custodia con fecha de entrega y devolución) y mantenimiento con `ticket_id`.
- Roles `tecnico-dtic` y `admin-ti` (`app/Enums/Rol.php:33-35`). Permisos ya declarados en `app/Enums/Permiso.php:137-150`, aunque **nadie los usa**. El agrupador «TI y Helpdesk» de la pantalla de permisos ya existe (`PermisoController.php:162-168`).
- La estructura orgánica **ya tiene la Unidad de TIC y sus subunidades**: Soporte Técnico, Infraestructura y Redes, Desarrollo de Software y Seguridad de la Información. También existe **Activos Fijos y Bodega** y **Guardalmacén**, a quienes va la baja.

### 3.3 Lo que está mal

**Helpdesk:**

- `TicketController::index` devuelve **todos los tickets a cualquier usuario** y precarga una relación que no existe (`bien_informatico`).
- `TicketController::store` no llena `solicitante_id` ni `tipo_ticket`, que son obligatorios, así que **crear un ticket da 500**. Además valida un campo `prioridad` que no tiene columna.
- `TicketController::asignar` escribe en una columna que no existe (`tecnico_dtic_id`).
- `cambiarEstado` acepta cualquier texto: no hay máquina de estados. `SlaService` escribe `escalado` y `ReporteriaService` filtra por `cancelado`; **ninguno de los dos está en el enum**.
- Los comentarios **no comprueban que el ticket sea del usuario**.
- `escalarTicket`, las encuestas y la carga de trabajo son **simulados**.
- El folio es `TIC-` + `uniqid()`, sin orden ni año.
- `TicketCerradoMail` apunta a una vista `view.name` que no existe.
- Las rutas de tickets y comentarios **no tienen middleware**.
- `areas_dtic` duplica la estructura orgánica, que ya tiene las subunidades de TIC.

**Inventario:**

- `MantenimientoBienController` y el `index`/`show` de asignaciones son stubs que devuelven listas vacías.
- `registrarAuditoriaFisica` es simulado, y `escanear` pasa un código a un método que espera un id.
- `procesarBaja` solo cambia el estado: **no deja registro de la baja** ni produce un acta.
- `codigo_qr` es un texto (`código-QR`): no hay imagen QR.
- Al modelo le faltan respecto del Excel: código anterior, ubicación, nombre en red, cuenta de dominio, componentes, vigencia tecnológica, subtipo y unidad. Además, `numero_serie` es obligatoria y única, cuando el Excel trae «S/N», y `origen_bien_id` es obligatorio, cuando el Excel no lo trae.

**Comunes:**

- **No hay policies** para ninguno de los dos módulos, y todas las rutas van por rol y no por permiso. Las reglas del proyecto piden lo contrario.
- `tecnico-dtic` está en `ROLES_SALUD` (`nav.ts:586`), así que un técnico de TIC entra al Dispensario.
- Quedan los scripts generadores en la raíz del backend: `generate_m12.php`, `generate_m13.php`, `refactor_m12.php` y `refactor_categorias.php`.
- `AdminTiSeeder.php` trae una contraseña inicial en claro para una cuenta institucional real. No es parte de este plan, pero se debe corregir.

### 3.4 Lo que se reutiliza del resto del sistema

| Necesidad | Pieza existente |
|---|---|
| Máquina de estados con historial | `ViaticoEstadoService` (`TRANSICIONES`) + `ViaticoHistorialEstado` + `ViaticoHistorialCard` (línea de tiempo) |
| Folio por año sin huecos | `PermisoService::siguienteFolio()` (`pg_advisory_xact_lock`, formato `PER-AAAA-00001`) |
| Días hábiles para el SLA | `app/Helpers/DiasHabilesHelper.php` (lee el calendario de feriados) |
| Anulación | Columnas `anulado_en`/`anulado_por`/`motivo_anulacion` + `MotivoModal` |
| PDF con membrete | dompdf + `public/images/membrete-gadpe.jpg`, como el memorando de «Mis actividades» y el acta de entrega |
| QR | `simplesoftwareio/simple-qrcode` (`CertificadoLaboralService.php:163`) y la página pública `/verificar` |
| Adjuntos | Patrón de `VistoBuenoService` (disco `local`, descarga autorizada) + `ZonaArchivo.tsx` en el frontend |
| Correo | Mailables + `AvisoNotificacionService` (enviar, registrar y no romper si falla) |
| Exportar a Excel | `maatwebsite/excel`, `ReporteGenericoExport` |
| Jefe de una unidad | `FirmanteOrganigramaService::jefeDeUnidadEn()` |
| Bitácora | `spatie/laravel-activitylog` (`LogsActivity` o el trait `RegistraActividadSso`) |
| Frontend | `PageShell`, `PageHeader`, `SgthTable`, `TableActions`, `StatCard`, `StatusBadge`, `DetailList`, `FormModal`, `SgthDrawer`, `BuscadorServidor`, `useUnidades`, ECharts con `useEChartsColors`, `lib/archivo.ts` |

---

## 4. Arquitectura propuesta

### 4.1 Backend

Se conservan los espacios de nombres y prefijos existentes, para no romper la desvinculación ni los tipos generados:

```
app/
  Http/Controllers/InventarioTi/   (prefijo /api/v1/inventario)
  Http/Controllers/Helpdesk/       (prefijo /api/v1/helpdesk)
  Http/Controllers/InventarioTi/   PrestamoEquipoController, DisponibilidadPrestamoController
  Http/Controllers/Autoservicio/   MisTicketsController, MisEquiposController, MisPrestamosController  (/api/v1/autoservicio)
  Services/InventarioTi/           BienService, CustodiaService, MantenimientoService, BajaService, ImportacionInventarioService,
                                   PrestamoService, PrestamoEstadoService, DisponibilidadPrestamoService
  Services/Helpdesk/               TicketService, TicketEstadoService, SlaService, AsignacionTicketService
  Contracts/…                      una interfaz por servicio, enlazada en AppServiceProvider
  Policies/InventarioTi/, Policies/Helpdesk/
  Http/Requests/…, Http/Resources/…   un Store y un Update por recurso
  Enums/  EstadoBien, CondicionFisica, TipoMantenimiento, EstadoTicket (corregido), PrioridadTicket, CanalTicket
  Console/Commands/CargarInventarioExcelCommand.php   (inventario:cargar-excel --simular)
```

Las reglas son las de siempre: controlador delgado, `ApiResponse`, `ReglaNegocioException`, enums comparados por `->value`, `America/Guayaquil`.

**Se reescriben** los controladores y servicios de los dos módulos. Se mantienen las firmas que usa `DesvinculacionService` (asignaciones vigentes y `devolverBien`). **Las tablas se ajustan con migraciones nuevas**: están vacías, así que se pueden cambiar sin migrar datos, pero las migraciones originales ya pueden haber corrido en producción y no se reescriben.

### 4.2 Modelo de datos

```
ubicaciones ─┐                    contratos_vigencia (proceso, proveedor, administrador, desde/hasta)
             │                         │ 1─n  cronograma_vigencia (fechas de mantenimiento)
tipos_bien ─ subtipos_bien             │
marcas ──────┤                         │
             ▼                         ▼
        bienes_informaticos  ◄── bien_padre_id (componentes: monitor, teclado…)
             │ 1─n asignaciones_bien    (servidor, desde, hasta, motivo, memorando, acta)
             │ 1─n mantenimientos_bien  (tipo, ticket_id, técnico, fecha, detalle, contrato_vigencia_id)
             │ 1─n bajas_bien           (informe técnico, aprobación o rechazo, memorando, entrega a Activos Fijos)
             │ 1─n verificaciones_bien  (campaña de constatación física, resultado)
             ▼
          tickets ──► servidores (solicitante), users (técnico), unidades (área de TIC)
             │ 1─n comentarios_ticket (+ adjuntos, es_interno)
             │ 1─n historial_estados_ticket
             │ 1─1 encuestas_satisfaccion
```

**Cambios en `bienes_informaticos`:**

- Se agregan: `codigo_anterior`, `subtipo_bien_id`, `ubicacion_id`, `unidad_administrativa_id` (solo para equipos sin persona asignada), `fecha_compra`, `nombre_red`, `usuario_dominio`, `direccion_ip`, `bien_padre_id`, `contrato_vigencia_id` y `observaciones`.
- `numero_serie` pasa a ser opcional, con índice único parcial (solo sobre las series no vacías).
- `origen_bien_id` pasa a ser opcional. El origen (compra pública, donación nacional o internacional, comodato) sigue sirviendo para lo que entra donado o comprado, pero el Excel no lo trae para lo histórico.
- **`codigo_institucional` sigue siendo obligatorio y único [D2, D12, resueltas el 13-10-2026].** Todo bien, sea comprado o donado por cualquier entidad o persona, entra por Activos Fijos, que le asigna el código. TIC registra el equipo cuando ya tiene código, así que no hay estado «pendiente de código» ni códigos internos de TIC. `codigo_anterior` es complementario: en el Excel, ningún equipo, impresora, monitor ni baja tiene solo el código anterior.
- **`prestable`** (booleano) marca los equipos que forman el grupo de préstamo (sección 4.6).

**Estados del equipo.** Se separan dos cosas que el Excel mezcla:

- **Estado del equipo:** `en_uso`, `disponible` (en bodega de TIC), `en_mantenimiento`, `en_garantia` (con el proveedor), `dado_de_baja`, `extraviado`.
- **Condición física:** `bueno`, `regular`, `malo`.

**Hecho en la fase 1.1** (migración `2026_10_18_000000_modelo_de_datos_del_inventario_ti`):

- **Estados.** `en_uso` y `disponible` no se eligen: salen de la custodia. Entregar un equipo lo pone en uso y devolverlo lo deja disponible. Al editar, pedir cualquiera de los dos significa «vuelve al servicio». `dado_de_baja` solo lo pone la baja, y un equipo de baja ya no cambia de estado. Los estados viejos se convierten así:
  - `activo` pasa a `en_uso` si el equipo tiene custodio y a `disponible` si no;
  - `robado` y `perdido` pasan a `extraviado`.
- **Custodia.** Un equipo tiene un solo custodio a la vez. No se entrega si está dado de baja, extraviado o en el grupo de préstamo, y un equipo con custodio no se marca como prestable.
- **Componentes.** Un componente cuelga de un equipo principal, y solo un nivel. Un equipo con componentes no se borra.
- **Únicos sin distinguir mayúsculas.** El código institucional, la serie y los nombres de catálogo no cuentan las fichas borradas: una ficha registrada por error se puede volver a registrar bien. Se comparan sin mayúsculas, porque «DELL» y «Dell» son la misma marca.
- **Catálogos de partida.** `InventarioTiCatalogoSeeder` siembra 10 tipos con sus subtipos del Excel. Las ubicaciones las siembra desde D18 la migración `2026_10_28`, y las marcas las crea la carga del Excel (1.4).
- **Pendiente de TIC: los años de vida útil de cada tipo.** Quedan en 0 hasta que TIC los fije desde Configuración. Sin ese dato no se calcula el fin de la vida útil.

**Mesa de ayuda:**

- `tickets` gana `prioridad`, `canal` (portal o registrado por TIC), `unidad_tic_id` (subunidad de TIC que atiende, en lugar de `areas_dtic`), `nivel`, `solucion`, `pausado_desde` y `reabierto_veces`.
- `areas_dtic` se retira y `tecnicos_dtic` pasa a apuntar a la unidad. [D6]

### 4.3 Estados del ticket

```
            asignar                 atender
abierto ───────────► asignado ───────────► en_proceso ──────► resuelto ──► cerrado
   │                     ▲  │                 │  ▲                │  ▲   (el usuario confirma,
   │                     │  └── escalar ──────┘  │                │  │    o cierre automático
   │                     │      (nivel 2 o 3)     │                │  │    a los N días hábiles)
   │                     │              pendiente_usuario ◄────────┘  │
   │                     │              (pausa el SLA)                │
   │                     └──────────── reabrir ◄──────────────────────┘ (dentro del plazo)
   └──► anulado (duplicado o mal registrado, con motivo)
```

- Las transiciones viven en `TicketEstadoService::TRANSICIONES`, como en Viáticos, y cada una deja historial: quién, cuándo y de qué estado a cuál.
- **El SLA se cuenta en horas hábiles** y se pausa en `pendiente_usuario`. El SLA depende de la categoría y la prioridad.
- **El folio es `TIC-AAAA-00001`**, con bloqueo consultivo de Postgres, como en Permisos.
- **Al resolver un ticket de hardware con equipo vinculado**, se registra el mantenimiento correctivo en la ficha. El equipo vuelve a `en_uso`, o pasa a `en_garantia` o a baja.

**Hecho en la fase 3.1** (migración `2026_10_25_000000_mesa_de_ayuda_tickets`):

- **Datos:**
  - `tickets` gana la prioridad, el canal (Portal o registrado por TIC), la subunidad de TIC que atiende (D6), el nivel, la solución con quién y cuándo, las reaperturas, la anulación y quién lo registró;
  - `historial_estados_ticket` anota cada cambio;
  - los comentarios llevan un archivo en el disco privado en lugar de un enlace suelto;
  - se agrega el estado `anulado`.
- **Categorías:** `categorias_ticket` gana la subunidad que la atiende por defecto, y la migración siembra las siete de D7 si no hay ninguna. Las subunidades salen de la unidad `GADPE-15` (`config/helpdesk.php`).
- **El trámite es una acción por paso**, con `TicketEstadoService::TRANSICIONES`:
  - **asignar** (el jefe, con técnico, subunidad y prioridad);
  - **tomar** (el técnico: queda en proceso a su nombre);
  - **pedir información** (la pregunta va a la conversación; la respuesta del solicitante devuelve el ticket a en proceso);
  - **resolver** (con la solución; si es de hardware y tiene equipo, registra el correctivo en su ficha con el estado en que queda el equipo);
  - **confirmar** y calificar, o **reabrir** (el solicitante);
  - **escalar** a nivel 2 o 3, con otro técnico o de vuelta a la cola;
  - **anular** (el solicitante solo mientras está abierto; el jefe, mientras no esté resuelto).
- **Al abrir el ticket:**
  - **desde el Portal**, a nombre de quien lo abre: no elige la prioridad, y el equipo tiene que ser uno que tiene a su cargo o usa;
  - **desde TIC**, a nombre del servidor que llamó, con su prioridad.
- **El folio** es `TIC-AAAA-00001`.
- **El mantenimiento** ya no se registra al abrir un ticket de hardware sino al resolverlo.
- **El SLA** (sigue opcional), las encuestas agregadas y los técnicos por subunidad quedan para 3.2 y 3.5.

**Hecho en la fase 3.2** (migración `2026_10_26_000000_sla_de_la_mesa_de_ayuda`):

- **Horas hábiles** (`CalendarioHabil`): de lunes a viernes, de 08:00 a 17:00 (`config('helpdesk.jornada')`), sin los feriados institucionales.
- **El plazo**:
  - sale de la tabla `slas` por categoría y prioridad: una fila con categoría afina la general;
  - si no hay ninguna fila, rige `config('helpdesk.sla')`: urgente 1/4 h, alta 2/9, media 4/18, baja 9/45 (respuesta/resolución), mientras TIC entrega la suya (D7);
  - cada ticket guarda sus horas al abrirse; cambiar la tabla no mueve los plazos en curso, salvo que cambie la prioridad.
- **La primera respuesta** se marca al tomarlo, pedir información, resolverlo o escribirle al usuario.
- **En espera del usuario el reloj se detiene**: lo pausado se acumula y el vencimiento se corre esas horas hábiles.
- **Reabrir** corre un plazo nuevo desde ese momento.
- **`sgth:helpdesk:seguimiento`, cada quince minutos** (reemplaza al `SlaService` y su job, que escribían un estado `escalado` inexistente):
  - **por vencer**: al técnico (o a quien reparte), una vez, cuando queda la cuarta parte del plazo;
  - **vencido**: sube un nivel (hasta el 3) y avisa al técnico y a quien reparte, una vez, sin cambiar el estado;
  - **cierre automático** del resuelto sin respuesta a los 3 días hábiles.
- **El ticket dice cómo va su SLA**: en plazo, por vencer, vencido, pausado, cumplido o incumplido.
- **El listado** tiene la vista `vencidos`.

**Hecho en la fase 3.3** (Portal):

- **`/portal/mis-tickets`:** los tickets propios en curso, por confirmar y cerrados.
  - El estado se dice desde quien lo abrió: «Recibido», «En atención», «Esperando su respuesta», «Resuelto: confírmelo».
  - «Pedir ayuda» pide la categoría (con su descripción), el asunto, qué pasa, uno de sus equipos y una captura.
- **`/portal/mis-tickets/[id]`:**
  - la conversación con los archivos, y responder;
  - el aviso cuando TIC pregunta;
  - con el ticket resuelto, la solución con «Confirmar la solución» (y calificar de 1 a 5) o «Sigue sin funcionar» (reabre con motivo);
  - «Ya no lo necesito» mientras nadie lo atiende;
  - quién lo atiende, el área de TIC, el equipo y el seguimiento, sin los detalles internos.
- **«Mis equipos»** gana «Reportar un problema», que abre el ticket con el equipo y la categoría de hardware ya elegidos.
- El enlace «Mis Tickets» del menú del Portal, que no llevaba a ninguna página, ya funciona.

**Hecho en la fase 3.4** (TIC):

- **`/tic/tickets` (Mesa de ayuda › Bandeja):**
  - pestañas Sin asignar, Mis tickets, En curso, Vencidos, Por confirmar y Cerrados, con sus contadores (`GET helpdesk/tickets/resumen`);
  - filtros por área de TIC, categoría, prioridad y técnico (este, para quien ve todos), y búsqueda por folio, asunto o servidor;
  - cada fila con el solicitante y su unidad, la prioridad, quién lo atiende con el área y el nivel, el SLA con su vencimiento y el estado.
- **«Registrar ticket»:** a nombre de quien llamó o vino, con la prioridad y cualquier equipo del inventario.
- **`/tic/tickets/[id]`:**
  - **el paso principal** como botón (Tomar o Resolver), y en «Más»: asignar o reasignar, pedir información, escalar, vincular o cambiar el equipo y anular, según el estado y el permiso;
  - **la conversación con notas internas**;
  - **los datos y el SLA**: la primera respuesta, la resolución y la pausa;
  - **el historial completo**, con sus detalles;
  - **resolver**: si el ticket tiene equipo, permite registrar el correctivo y en qué estado queda el equipo.

**Hecho en la fase 3.5** (correos y configuración):

- **`areas_dtic` se retira [D6].** `tecnicos_dtic.unidad_tic_id` apunta a una subunidad de la unidad de TIC (`HELPDESK_UNIDAD_TIC_CODIGO`, por defecto `GADPE-15`). La migración no traslada filas: las dos tablas estaban vacías.
- **Los correos del trámite** (`TicketAvisoMail`), que se envían después de confirmar el paso:
  - al técnico: cuando se le asigna, se le escala y cuando el usuario reabre;
  - al solicitante, a su correo de usuario o al personal: cuando TIC le pregunta (con la pregunta) y cuando se resuelve (con la solución).
  - Si un correo no sale, queda en el log y el paso sigue en pie.
  - Los del SLA (alerta y vencido) ya salían desde 3.2.
- **En `/tic/configuracion`, tres pestañas nuevas**, cada una visible con su permiso:
  - **Categorías de tickets** (`configurar-sla`): nombre, descripción, si lleva equipo y la subunidad que la atiende por defecto. Una categoría no se elimina, se desactiva, y desde entonces no se ofrece al abrir un ticket.
  - **SLA** (`configurar-sla`): el plazo general de cada prioridad, el que fijó TIC o el de `config/helpdesk.php` («Por defecto»), y debajo los plazos que afinan una categoría.
  - **Técnicos** (`gestionar-tecnicos`): la subunidad y si atiende ahora. Solo se ofrecen usuarios con `gestionar-tickets`, que da el rol en Usuarios. Un técnico pausado no se ofrece al asignar.
- **Al asignar y al escalar**, los técnicos se ven agrupados por subunidad y, para quien reparte, con lo que tienen en curso.
- **El nivel es del ticket, no del técnico** (2026-12-16). El técnico tuvo un nivel del 1 al 3, pero solo se mostraba junto a su nombre: no decidía a quién va un ticket, ni los permisos, ni los plazos. Desde la centralización, el coordinador reparte y quien escala se lo devuelve a él, así que se quitó (migración 2027_01_28).

**Hecho en la fase 4.1** (tablero de Inicio):

- **`GET tic/tablero`** entrega tres bloques, cada uno con su permiso; un bloque sin permiso llega en `null`:
  - **mesa de ayuda** (`gestionar-tickets` o `ver-tickets-todos`):
    - lo que espera: sin asignar, en la cola de quien mira, por vencer y vencidos;
    - lo que hay en curso, por estado y por categoría;
    - la cola propia, primero lo que vence antes;
    - las cifras del mes: abiertos, resueltos, porcentaje dentro del plazo, tiempo promedio de resolución y satisfacción. Son de toda la mesa para el jefe y de su cola para el técnico.
  - **inventario** (`ver-inventario-ti` o `gestionar-inventario-ti`):
    - los equipos principales por estado;
    - por unidad, la de quien lo tiene o, si nadie lo tiene, la del equipo;
    - por antigüedad, en años desde la compra;
    - la vida útil cumplida y las bajas por resolver (estas, solo para quien las resuelve);
    - los contratos de vigencia que terminan en 90 días y las ventanas de mantenimiento del proveedor de los próximos 30.
  - **préstamos** (los del inventario o `gestionar-prestamos`): por aprobar, por entregar hoy, en curso y vencidos, con la lista de los que no se devolvieron y la de las entregas de hoy.
- **`MetricasTickets`** calcula las cifras de un período: el tiempo de resolución en horas hábiles y sin la espera del usuario, como el SLA. Lo usan el tablero, los indicadores del tablero general (que tenían el tiempo de resolución fijo en 3.5 h y contaban como vencidos los tickets en pausa) y la carga de trabajo del técnico (`helpdesk/tecnicos/{id}/carga-trabajo`, que devolvía 5, 20 y 2.5 para cualquiera).
- **`/tic`** deja de ser una pantalla vacía y pinta los bloques que llegan.

**Hecho en la fase 4.2** (reportes):

- **`/tic/reportes`** (Administración › Reportes): cuatro reportes, cada uno en pantalla, en Excel y en PDF (A4 horizontal, con el membrete del inventario). Los tres formatos salen de la misma consulta: `GET tic/reportes/{reporte}` con `formato=excel|pdf`.
  - **Inventario por unidad o por ubicación** (`ver-inventario-ti` o `gestionar-inventario-ti`):
    - los equipos principales en servicio, agrupados como la tabla dinámica «Dashboar» del Excel;
    - la unidad es la de quien tiene el equipo y, si nadie lo tiene, la del propio equipo;
    - se filtra por tipo.
  - **Obsolescencia** (mismos permisos):
    - por tipo: cuántos equipos ya cumplieron la vida útil, cuántos la cumplen en 12 meses y cuántos no tienen fin de vida útil calculable (sin fecha de compra o con su tipo todavía en 0 años);
    - la lista de los que hay que reemplazar, con su edad y los correctivos del último año.
  - **Mesa de ayuda por técnico y categoría** (`ver-tickets-todos`), en un rango de hasta un año:
    - para cada técnico y cada categoría: recibidos, resueltos, porcentaje dentro del plazo, tiempo de resolución, reabiertos y satisfacción;
    - los técnicos registrados que no tuvieron tickets aparecen con cero.
  - **Satisfacción** (`ver-tickets-todos`): el promedio, cuántas encuestas hubo de cada nota, el promedio por técnico y por categoría, y los comentarios.
- `encuestas-satisfaccion/resultados` deja de devolver un 4.5 fijo: es el reporte de satisfacción, por defecto del mes en curso.
- El uso de los equipos de préstamo (2.4) conserva su pantalla propia.

**Hecho después de la fase 4: las ubicaciones** [D18]

- **Catálogo.** La migración `2026_10_28` siembra las sedes que fijó TIC: Edificio Central (sin piso, planta baja y pisos 1 a 6), Dispensario Médico y San Mateo. También renombra lo que dejaba la carga del Excel («Edificio principal · PB» pasa a «Edificio Central · Planta baja», y «· 3» a «· Piso 3») y retira UNAMYDESC si ningún equipo está allí. TIC puede agregar sedes y pisos desde Configuración; Quinindé se conserva (D8).
- **Ubicación habitual de cada unidad** (Configuración › Ubicaciones). Solo se propone: al registrar un equipo, cuando se elige su unidad y todavía no tiene ubicación; al entregarlo o traspasarlo, la de la unidad del custodio. Cambiarla no mueve ningún equipo.
- **Mudanza en lote.** Para cuando una unidad cambia de piso. Primero se ven los equipos que se moverían: los principales en servicio de la unidad que están en la ubicación de origen, contando la unidad de quien tiene el equipo o, si nadie lo tiene, la del equipo. Después se mueven con sus componentes, y la unidad queda con la nueva ubicación habitual. Los que estaban en otra parte (prestados, en la bodega) no se tocan.
- **Historial.** Cada cambio de ubicación queda en `movimientos_ubicacion_bien` y en la ficha del equipo, sea al editarla, al entregar o traspasar la custodia o en una mudanza. Los componentes que estaban con su equipo lo acompañan.

**Hecho en la fase 5.3** (equipos por tipo y registro en serie) [D11]

- **Ficha de cada tipo.** Cada tipo de equipo dice qué características pide: computador, impresora, monitor, escáner o general (`tipos_bien.ficha`, migración `2026_10_29`). Se elige al crear o editar el tipo en Configuración. La migración la deduce del nombre de los tipos que ya existen (Computador y Portátil, Impresora, Monitor, Escáner); los demás quedan en general.
- **El formulario del equipo muestra los campos de su ficha.** Se siguen guardando en `caracteristicas_tecnicas`, sin columnas nuevas.
  - **computador:** nombre en la red, usuario del dominio, IP, procesador, memoria, sistema operativo y disco;
  - **impresora:** nombre en la red, IP, conexión (red, Wi-Fi, USB o compartida), consumible (texto libre, por ejemplo «Tóner HP 85A», hasta la 5.4) y si imprime a color;
  - **monitor:** pulgadas y entradas de video;
  - **escáner:** IP, alimentación de hojas y conexión.
- Si se cambia el tipo de un equipo, al guardar se quedan solo las características de la ficha nueva.
- **Registro en serie:**
  - «Registrar y agregar otro» guarda el equipo y deja el formulario con lo común del lote (tipo, marca, modelo, compra, ubicación, unidad, contrato y características), con los códigos, la serie y la red en blanco. La página lleva la cuenta de los registrados en la tanda.
  - «Registrar otro igual», en la ficha de un equipo, abre el formulario con lo suyo.
- Monitores y escáneres van como equipos propios, no como componentes (respuesta de TIC).

**Hecho en la fase 5.2** (constatación física por QR) [D11]

- **La constatación** (`constataciones`, `constatacion_items`, migración `2026_10_30`). TIC la abre para una ubicación —un piso, una sede— y elige si recorre el piso entero o solo algunas unidades. Lo esperado son los equipos principales en servicio que el sistema tiene en esa ubicación. Con unidades, solo los de esas unidades y sus subunidades, contando la de quien tiene el equipo o, sin custodio, la del equipo.
  - Desde el 2026-12-17 (migración `2027_01_29`, tabla `constatacion_unidades`) se eligen una o varias direcciones (nivel 2), nunca una subunidad suelta ni la institución. En el GADPE se constata la dirección entera, a veces dos del mismo piso a la vez. Antes había una sola unidad opcional, de cualquier nivel, que se comparaba exacta: una dirección no traía los equipos de quien está en una de sus subunidades, y esos nunca salían «no encontrados».
  - El acta y la ficha las nombran («Gestión Administrativa y Gestión de TIC, con sus subunidades»); sin ninguna, «Todas». Una constatación ya abierta con una dirección pasa a esperar también lo de sus subunidades; las cerradas no cambian, porque sus equipos quedaron guardados.
- **Escanear**, desde `/tic/inventario/constataciones/{id}`:
  - con la cámara del celular (`qr-scanner`, que usa el lector nativo del navegador cuando lo hay; la cámara exige HTTPS) o escribiendo el código institucional;
  - la etiqueta trae la URL de la ficha, y el sistema la reconoce;
  - cada equipo queda en uno de cuatro resultados:
    - **en su lugar**;
    - **registrado en otra ubicación**: «Moverlo aquí» lo pasa a esta ubicación con sus componentes y deja el movimiento en el historial, con el motivo «Constatación física»;
    - **registrado en sitio**: dado de alta durante la constatación;
    - **estaba dado de baja**.
  - un código que no está en el inventario se registra ahí mismo, con el código y la ubicación ya puestos; al guardar vuelve a la constatación, ya escaneado.
- **Cerrar.** Lo esperado que no se escaneó queda como **no encontrado** y la constatación ya no cambia. El estado de esos equipos no se toca: decidir si están extraviados es de TIC, desde la ficha.
- **Acta de constatación física en PDF**, agrupada por resultado y con las firmas de quien constató y del jefe de TIC (y, desde la 5.2b, la de Activos Fijos y Bodega cuando participa).
- Solo TIC escanea, mueve y cierra (`gestionar-inventario-ti`); el auditor consulta y descarga el acta.
- Se retiran las rutas `inventario/auditoria/*` y su controlador, que eran simulados.

**Hecho en la fase 5.1** (plan de mantenimiento preventivo por campaña) [D11]

- **La campaña** (`campanias_mantenimiento`, `campania_equipos`, migración `2026_10_31`), como el «Planificador de proyectos» del Excel de TIC. Lleva nombre, qué se hace en cada equipo, ubicación (y unidad, si se quiere: desde el 2026-12-17, solo una dirección, que trae los equipos de sus subunidades), técnico responsable (alguien con `registrar-mantenimiento`) y período.
- **Los equipos.** Al crearla entran los principales en servicio del lugar, con la misma regla que lo esperado en la constatación (`UbicacionesBienService::principalesEn`). Después se agregan equipos de cualquier lugar (no componentes, que van con su equipo, ni dados de baja) o se quitan los no atendidos.
- **Marcar como hechos**, uno o varios a la vez:
  - a cada equipo se le registra un mantenimiento preventivo hecho por TIC en su ficha;
  - la fecha va desde el inicio de la campaña hasta hoy;
  - el técnico es el de la campaña, salvo que se elija otro;
  - la descripción es la de la campaña, con la observación si la hay.
  - Si ese mantenimiento se anula desde la ficha, el equipo vuelve a pendiente y la campaña lo avisa.
- **Omitir** con su motivo (no estaba, estaba prestado…). Un omitido se puede marcar como hecho después.
- **Situación**, deducida de las fechas: programada, en curso, atrasada (pasó el fin y sigue abierta) o cerrada. Al cerrarla, lo pendiente se ve como **no realizado** y ya no cambia.
- **Permisos.** Planificar, ajustar los equipos y cerrar es de `gestionar-inventario-ti`. Marcar lo hecho u omitido es de `registrar-mantenimiento`. El auditor consulta.
- **Pantallas:** `/tic/inventario/preventivo`, con la lista de campañas y su avance, y el detalle de cada una con la selección de equipos (Inventario › Plan preventivo).

### 4.4 Roles y permisos

Las rutas van **por permiso**, y el alcance de cada ticket lo decide `TicketPolicy`. El middleware `permission:` de Spatie usa `canAny`, que pasa por `Gate::before`, así que `admin-ti` entraría de todos modos; aun así recibe los permisos de forma explícita, para que la pantalla de Usuarios muestre lo que puede hacer. El que no pasa por `Gate::before` es el middleware `role:`.

Hecho en el PR 0.2: el rol `jefe-tic` [D5], el permiso `registrar-mantenimiento` y las rutas por permiso. Se conservan los nombres que ya existían en el enum: `gestionar-tickets` es «atender tickets», y la configuración de la mesa de ayuda se reparte entre `gestionar-tecnicos` y `configurar-sla`. Los permisos de las filas marcadas «(fase N)» se crean con su PR, no antes.

| Permiso | Servidor (todos) | Técnico TIC | Jefe de TIC | Auditor |
|---|---|---|---|---|
| `crear-ticket`, `ver-ticket-propio` | ✓ | ✓ | ✓ | ✓ |
| «Mis equipos» del Portal: con `acceso-autoservicio`, que ya tienen todos (1.3; un permiso base nuevo habría obligado a tocar las migraciones de roles sin agregar control) | ✓ | ✓ | ✓ | ✓ |
| `gestionar-tickets`: atender la cola propia y los tickets sin asignar | | ✓ | ✓ | |
| `ver-tickets-todos`, `asignar-ticket` | | | ✓ | |
| `gestionar-tecnicos`, `configurar-sla` | | | ✓ | |
| `gestionar-base-conocimiento` | | ✓ | ✓ | |
| `ver-inventario-ti` | | ✓ | ✓ | ✓ (solo lectura) |
| `gestionar-inventario-ti`: registrar, editar, custodia | | ✓ | ✓ | |
| `registrar-mantenimiento` | | ✓ | ✓ | |
| Proponer una baja: con `gestionar-inventario-ti` (1.6) | | ✓ | ✓ | |
| `dar-baja-bien`: aprobar o rechazar la baja, su memorando y la entrega a Activos Fijos | | | ✓ | |
| Pedir un préstamo y ver la disponibilidad en el Portal: con `acceso-autoservicio`, que ya tienen todos (2.1; igual que «Mis equipos», sin permiso base nuevo) | ✓ | ✓ | ✓ | ✓ |
| Consultar la bandeja y la agenda de préstamos: con `ver-inventario-ti` o `gestionar-prestamos` | | ✓ | ✓ | ✓ (solo lectura) |
| `gestionar-prestamos` (fase 2.1): aprobar, rechazar, cancelar, entregar, recibir, préstamo directo y las reglas | | ✓ | ✓ | |

`admin-ti` tiene todo lo del jefe de TIC. Activos Fijos no tiene rol propio; si necesita consultar el inventario, se le da `ver-inventario-ti` desde Usuarios.

Cada permiso nuevo va en el enum, en `RolPermisoSeeder` y en una **migración** con `Permission::firstOrCreate`, como `2026_10_17_000000_crear_rol_jefe_tic_y_permisos_tic.php`.

### 4.5 Frontend

- **Nuevo subsistema `tic`** en `src/app/(tic)/tic/`, con un color propio.
- Archivos que toca:
  - el tipo `Subsistema` (`routes.ts:140` y las uniones de `nav.ts`);
  - `subsistemas.ts`;
  - `NAV_TIC` y `ROLES_TIC`;
  - `tokens.css`;
  - `design.tokens.ts`;
  - `mantine.theme.ts`;
  - la lista de colores permitidos en `eslint.config.mjs`;
  - el glob de la regla `pagina-con-pageshell`.
- `tecnico-dtic` sale de `ROLES_SALUD`.
- El código va en `features/inventario-ti/` y `features/helpdesk/`, siguiendo el patrón componente → hook → servicio, con esquemas Zod `zod/v4`. Las páginas son delgadas y renderizan una `…View`.
- **Portal:** se crean `portal/mis-tickets` (la entrada del menú ya existe) y `portal/mis-equipos`, que es nueva.

### 4.6 Préstamo de equipos

TIC tiene un grupo de equipos que no están asignados a nadie (proyectores, parlantes, auriculares, portátiles de préstamo, adaptadores) y que presta por horas o días a quien lo pide. El préstamo **no es una custodia**: la custodia es indefinida y lleva acta, mientras que el préstamo tiene una hora de entrega y una de devolución previstas, y otras dos reales.

**Qué se presta.** Los equipos del inventario marcados como **prestables** (`bienes_informaticos.prestable`). Mientras están en el grupo de préstamo, su custodio es la Unidad de TIC y su estado es `disponible`. Así, el préstamo aprovecha la ficha, el historial, el mantenimiento y la baja sin duplicar nada.

- **Todo lo que se presta tiene código institucional**, incluidos los auriculares, adaptadores y punteros, porque todo entra por Activos Fijos [D12]. Marcar o desmarcar un equipo como prestable lo hace TIC desde la ficha del equipo.
- **El servidor elige los equipos concretos que necesita** entre los disponibles, uno o varios en la misma solicitud. Por ejemplo, el proyector 002104 y el parlante 005130 de 09:00 a 12:00 [D13]. TIC entrega exactamente esos.

**Modelo:**

```
prestamos_equipo         folio PRE-AAAA-00001, servidor (responsable), unidad, motivo, lugar de uso,
                         inicio_previsto, fin_previsto, estado,
                         aprobado_por/en, motivo_rechazo,
                         entregado_por, entregado_en, recibido_por, devuelto_en, observaciones
  1─n prestamo_items     bien, periodo (rango de fecha y hora), accesorios entregados,
                         condición a la entrega, condición a la devolución, novedad
```

- **Un equipo no se puede comprometer dos veces en el mismo horario.** No basta con revisarlo en el servicio: lo garantiza la base de datos con una restricción de exclusión de Postgres sobre el ítem (`EXCLUDE USING gist (bien_id WITH =, periodo WITH &&)`, solo mientras el préstamo está activo). Dos personas que piden el mismo proyector al mismo tiempo no pueden quedar las dos aprobadas.
- **Al entregar y al devolver se registran la fecha y la hora reales**, quién entrega o recibe por TIC y en qué condición sale y vuelve cada equipo. Si vuelve con daño, desde la devolución se registra el mantenimiento (o se abre el ticket, cuando exista la Mesa de Ayuda).

**Estados:**

```
solicitado ──aprobar──► reservado ──entregar──► en_curso ──recibir──► devuelto
    │                      │                       │
    ├──rechazar──► rechazado   ├──cancelar (el servidor o TIC)──► cancelado
    └──cancelar───► cancelado  └──no retirado a tiempo──► no_retirado (automático)
```

- **«Vencido» no es un estado**: es un préstamo `en_curso` cuya hora prevista de devolución ya pasó. Se marca en la bandeja y en el Portal, y dispara los avisos.
- **El préstamo directo** cubre al servidor que llega al mostrador: TIC lo registra y lo entrega en el mismo paso, sin pasar por `solicitado`.

**Disponibilidad en el Portal.** Para cada equipo prestable, el servidor ve:

- el estado **ahora**: disponible, prestado hasta las 15:00, reservado desde las 10:00, o en mantenimiento;
- una **agenda** por día y por semana con los bloques ocupados, para elegir un horario libre al pedir.

El servidor no ve quién tiene el equipo; TIC sí. [D15]

**Hecho en la fase 2.1** (migración `2026_10_23_000000_prestamo_de_equipos`):

- **Tablas:** `prestamos_equipo` (folio `PRE-AAAA-00001`), `prestamo_items` (el horario de cada equipo, sus accesorios y su condición a la entrega y a la devolución), `historial_estados_prestamo` y `reglas_prestamo` (una fila).
- **Sin solapes:** `EXCLUDE USING gist (bien_informatico_id WITH =, periodo WITH &&) WHERE (bloquea)`. `periodo` es un `tsrange` semiabierto generado desde `inicio` y `fin`, así que un préstamo que termina a las 12:00 no choca con uno que empieza a las 12:00. `bloquea` es verdadero mientras el préstamo está reservado o en curso. La migración crea la extensión `btree_gist`, que desde PostgreSQL 13 es de confianza y no pide superusuario.
- **La solicitud no ocupa el horario:** dos servidores pueden pedir el mismo proyector a la misma hora. Al aprobar una, la otra ya no se aprueba, y desde el Portal ese horario ya no se puede pedir. El mismo servidor no pide dos veces el mismo equipo para el mismo horario.
- **Reglas (D16), configurables:** plazo máximo en días hábiles (el día de la entrega cuenta como el primero; se descuentan fines de semana y feriados institucionales), anticipación mínima, horario de atención (por defecto de 08:00 a 17:00), préstamo en fin de semana y feriados, bloqueo con un préstamo vencido y margen para retirar. Los errores de horario salen en su campo.
- **Lo que se presta:** solo lo prestable que esté en TIC. No sale lo que está en mantenimiento, en garantía, extraviado o dado de baja, ni lo que sigue fuera en un préstamo vencido, aunque su horario previsto ya haya pasado.
- **Entregar y recibir** piden la fecha y hora reales (no futuras ni anteriores al paso previo) y la condición de cada equipo del préstamo. La condición con que vuelve pasa a la ficha del equipo.
- **Guardas en el inventario:** un equipo reservado o prestado no sale del grupo de préstamo, no pasa a mantenimiento ni a garantía y no se da de baja hasta que se reciba o cancele ese préstamo.
- **Disponibilidad:** consulta de hasta 31 días. El Portal ve el estado ahora y los bloques ocupados; TIC ve además el folio y quién tiene el equipo.
- El paso automático a `no_retirado`, los avisos por correo y el bloqueo en la desvinculación van en la 2.4.

**Hecho en la fase 2.3:** la bandeja `/tic/prestamos` con las pestañas Por aprobar, Reservados (todas las reservas, de la más próxima a la más lejana; la cabecera avisa cuántas se retiran hoy), En curso, Vencidos e Historial, cada una con su contador. Aprobar se confirma; rechazar y cancelar piden motivo; entregar y recibir piden la hora real y la condición de cada equipo, con sus accesorios a la salida y la novedad a la vuelta. El préstamo directo elige al servidor y los equipos que están en TIC ahora. El detalle `/tic/prestamos/[id]` dice quién pidió y quién hizo cada paso, con los botones del paso que toca. La agenda `/tic/prestamos/agenda` es la del Portal con el folio y el nombre en cada bloque. Las reglas se editan en Configuración › Préstamos (`gestionar-prestamos`); el auditor las ve como lista. El acta en PDF (D17) se imprime desde la entrega, para los préstamos que la necesiten.

**Hecho en la fase 2.4:**

- **Correos al servidor** (`PrestamoEquipoMail`, a la dirección institucional o, si no tiene, la personal): cuando TIC aprueba, rechaza o cancela; en la entrega y en la devolución (D17), con las novedades; una hora antes de la devolución prevista; cuando vence, y cuando la reserva no se retiró. Si cancela el propio servidor, no se le escribe. Un correo que no sale no deshace el paso.
- **A TIC**, a quienes tienen `gestionar-prestamos`: el préstamo vencido, una vez.
- **`sgth:prestamos:seguimiento`**, cada quince minutos: la reserva cuyo inicio pasó hace más que el margen de la regla, sin entregarse, pasa a `no_retirado` y libera el horario; salen el recordatorio y el aviso de vencido, cada uno una sola vez (`recordatorio_enviado_en`, `aviso_vencido_en`).
- **Desvinculación:** el paso «Devolución de los bienes» queda pendiente mientras el servidor tenga un préstamo en curso, y los lista; la devolución la registra TIC en Préstamos.
- **Reporte de uso** (`/tic/prestamos/reporte`, y en Excel): por equipo, los préstamos entregados en el rango, las horas fuera, las devoluciones tarde y las reservas no retiradas.

---

## 5. Pantallas y navegación

### 5.1 Subsistema «Tecnologías» (`/tic`)

```
Tecnologías
├─ Inicio                          tablero: tickets por estado, vencidos de SLA, mi cola,
│                                  equipos por estado y unidad, vigencias por vencer
├─ Mesa de ayuda
│  ├─ Bandeja                      pestañas: Sin asignar · Mis tickets · Todos (jefe) · Vencidos
│  ├─ Registrar ticket             a nombre de un servidor (llamada o visita)
│  └─ /tic/tickets/[folio]         conversación, notas internas, estado, asignación,
│                                  escalamiento, equipo vinculado, línea de tiempo
├─ Inventario
│  ├─ Equipos                      filtros: tipo, unidad, ubicación, estado, custodio, vigencia
│  ├─ Registrar equipo
│  ├─ /tic/equipos/[codigo]        pestañas: Datos · Custodia · Mantenimientos · Tickets ·
│  │                               Componentes · Documentos
│  ├─ Mantenimientos               correctivos y preventivos; plan por campaña (fase 5)
│  ├─ Bajas                        informes técnicos y su estado
│  └─ Constatación física          campaña por piso o unidad, escaneo del QR (fase 5)
├─ Préstamos
│  ├─ Bandeja                      pestañas: Por aprobar · Por entregar hoy · En curso · Vencidos · Historial
│  ├─ Agenda                       ocupación de cada equipo prestable por día y semana
│  ├─ Préstamo directo             entrega en el mostrador, sin solicitud previa
│  └─ /tic/prestamos/[folio]       detalle: equipos, horas previstas y reales, condición, novedades
├─ Reportes                        inventario por unidad o ubicación (Excel), obsolescencia,
│                                  tickets por categoría, técnico y SLA, satisfacción
└─ Configuración                   tipos y subtipos, marcas, ubicaciones, contratos de vigencia,
                                   categorías de ticket, SLA, técnicos por unidad,
                                   reglas de préstamo (plazo máximo, horario, anticipación)
```

### 5.2 Portal del servidor

```
Portal › Soporte
├─ Mis tickets          crear (categoría, asunto, descripción, equipo opcional, captura),
│                       seguir, responder, confirmar la solución y calificar
├─ Mis equipos          los equipos a mi cargo, con «Reportar un problema»
│                       (abre un ticket con el equipo ya elegido)
└─ Préstamo de equipos
   ├─ Disponibilidad    cada equipo prestable con su estado ahora y su agenda;
   │                    «Solicitar» desde un horario libre
   └─ Mis préstamos     solicitudes y préstamos: estado, horas previstas y reales,
                        cancelar mientras no se haya entregado
```

**Hecho en la fase 2.2:** `/portal/prestamos` («Préstamo de equipos») muestra cada equipo prestable con su estado ahora y su horario, por día (la barra del horario de atención, con las horas) o por semana (una barra chica por día; cinco, o siete si TIC presta en fin de semana). Se marcan varios equipos y se piden juntos, o se hace clic en un horario libre de la barra: el formulario se abre con ese equipo, esa hora (redondeada a la media hora) y una hora de duración. Lo ocupado sale pintado, en rojo si el préstamo en curso está vencido, y al pasar el cursor dice de qué hora a qué hora. Si el horario choca, el aviso cae en el campo «Equipos». `/portal/mis-prestamos` lista las solicitudes y los préstamos con su estado, el horario previsto y el real, el detalle con la línea de tiempo, y cancelar mientras no se haya entregado. Las dos páginas van en el grupo «Soporte» del Portal.

### 5.3 Flujos principales

**Ticket**

1. El servidor lo abre desde el Portal y queda `abierto`.
2. La mesa lo asigna a una subunidad o técnico y queda `asignado`, con correo al técnico.
3. El técnico lo toma y queda `en_proceso`.
4. Si le falta información, lo pone en `pendiente_usuario` y el SLA se pausa.
5. Lo resuelve con la solución escrita. Si es de hardware, queda el mantenimiento en el equipo.
6. El servidor recibe un correo, confirma y califica. Si no responde en N días hábiles, el ticket se cierra solo.

**Alta y custodia**

1. TIC registra el equipo: códigos, serie, compra y vigencia.
2. Lo asigna a un servidor y queda el acta de entrega-recepción en PDF.
3. Para un **traspaso**, se devuelve el equipo y se hace una nueva asignación, con el número de memorando GTIC y una nueva acta. El historial conserva al usuario anterior.
4. Si el servidor sale de la institución, la desvinculación exige la devolución. Ese paso ya existe.

**Baja**

1. El técnico propone la baja desde la ficha (desde un ticket, en la fase 3) con su **informe técnico**: motivo, diagnóstico de al menos 20 caracteres y recomendación. El informe (`IB-000001`) sale en PDF para la firma. Un equipo tiene como mucho una baja propuesta o aprobada (índice parcial).
2. El jefe de TIC (`dar-baja-bien`) la aprueba con la fecha y el número del memorando de Quipux, o la rechaza con su motivo. Una baja rechazada queda en el historial y se puede volver a proponer.
3. Al aprobarla, si alguien tiene el equipo en custodia se registra la devolución; el equipo queda `dado_de_baja` y sale del grupo de préstamo. Después se adjunta el PDF del memorando y se anota la entrega a Activos Fijos y Bodega.
4. El jefe marca qué componentes salen con el equipo: cada uno lleva su propia baja, enlazada a la del principal. Los demás se desenlazan y siguen en servicio.
5. Una ficha con una baja, aunque rechazada, ya no se puede borrar como «registrada por error».

**Etiqueta QR (1.6).** El QR lleva la dirección de la ficha del equipo en el SGTH, y el código va escrito al lado para quien no tenga lector. Sale una etiqueta de 70 × 40 mm desde la ficha, o las del filtro del listado en hojas A4 de 3 × 8, hasta 240 de una vez.

**Préstamo**

1. El servidor mira la disponibilidad en el Portal, elige uno o varios equipos y un horario libre, y escribe el motivo y el lugar. El préstamo queda `solicitado`.
2. TIC aprueba (queda `reservado` y el horario se bloquea) o rechaza con motivo. El servidor recibe un correo en los dos casos.
3. Cuando el servidor retira el equipo, TIC registra la entrega con **fecha y hora reales**, los accesorios y la condición del equipo. El préstamo queda `en_curso`.
4. Antes de la hora prevista de devolución, el servidor recibe un recordatorio. Si la hora pasa, el préstamo aparece como **vencido** y se avisa al servidor y a TIC.
5. Cuando el servidor devuelve el equipo, TIC registra la **fecha y hora reales**, quién recibe y la condición en que vuelve. El préstamo queda `devuelto` y el equipo vuelve a estar disponible. Si vuelve dañado, se registra la novedad y el mantenimiento.
6. Si el servidor no retira el equipo dentro del margen configurado, la reserva pasa sola a `no_retirado` y libera el horario.

---

## 6. Integraciones

- **Expediente o desvinculación:** sigue leyendo las asignaciones vigentes. Se agrega, opcionalmente, la pestaña «Equipos a su cargo» en la ficha del servidor. **Un préstamo en curso también bloquea el paso de devolución de bienes**, igual que una custodia.
- **Estructura:** las áreas del Excel se mapean a unidades administrativas, y las subunidades de TIC hacen de áreas de atención.
- **Correo:** al asignar, al pedir información, al resolver y en las alertas de SLA; en préstamos, al aprobar o rechazar, el recordatorio de devolución y el aviso de vencido. Todos con el patrón de `AvisoNotificacionService`.
- **Reportería:** se corrige el KPI de tickets del tablero general (`ReporteriaService.php:107-122`).

---

## 7. Carga inicial desde el Excel

**Hecho en la fase 1.4.** El comando es `php artisan inventario:cargar-excel "archivo.xlsm" --simular`. Se corre **en producción**, donde están los servidores reales (en local hay 13 servidores de prueba). Funciona así:

- **Con `--simular`** hace la carga entera, la deshace y deja el informe en `storage/app/private/inventario/cargas/`.
- **Sin `--simular`** pide `--responsable`, que queda en la bitácora.
- **Se puede repetir:** los códigos que ya están en el inventario se omiten.
- **No hace falta un permiso** `importar-inventario-ti`: es un comando de consola y no una pantalla.

1. **Lee la pestaña «Equipos».**
   - Las columnas se leen por posición, porque hay dos «SOPORTE» y dos «Memorando Nº 0xx». Antes de leer comprueba que PISO, ACTUAL, ASIGNADO, Serie y Fecha de Compra sigan en su sitio; si alguien movió una, se detiene.
   - La llave es `ACTUAL` **completado a seis dígitos** (1774 → `001774`), como escribe Activos Fijos; Excel guardó los códigos como números y perdió los ceros.
   - Las filas con un código que no es un número («OJO», «revisado con el Inventario») se informan y no se cargan.
2. **Empareja el funcionario con un servidor.** Coinciden si todas las palabras del Excel, sin tildes ni mayúsculas, están en su nombre completo e incluyen su primer apellido.
   - Si encajan varios, no se elige ninguno: el Excel suele omitir el segundo nombre.
   - Un servidor inactivo tampoco se asigna.
   - Todo eso queda **sin custodio y en el informe**.
   - Si hay «CUSTODIA ADMINISTRATIVO», ese es el custodio y el «ASIGNADO» es quien usa el equipo (D3).
3. **Mapea el área a una unidad** con la tabla de `config/inventario.php` (`carga.areas`), que TIC revisa. Solo se usa para los equipos sin custodio. «SAN MATEO» no tiene equivalencia: es una sede, y sale en el informe.
4. **Mapea el piso a una ubicación:** 1ER…6TO y PB son pisos del «Edificio principal»; SM, DM y UNAMY son otras sedes.
5. **Crea los catálogos** que falten, sin distinguir mayúsculas: tipos, subtipos y marcas («DELL » y «DELL» son la misma).
6. **Convierte las columnas de eventos en historial, sin inventar fechas.** El Excel no dice cuándo:
   - el mantenimiento de software de 2025 y los números de la columna de vigencia → mantenimiento preventivo **sin fecha**, con su técnico y su número de soporte;
   - el cambio a SSD → repotenciación sin fecha;
   - el traspaso → la custodia actual lleva su memorando y su soporte, y anota quién la tuvo antes. No se crea una custodia anterior: no hay fechas para ella;
   - la custodia queda con la fecha de la carga y la nota «la fecha real de entrega no consta»;
   - las bajas parciales, el terremoto, las novedades del dominio y los textos sueltos → observaciones del equipo.

**Los números del sistema antiguo [D1, resuelta el 12-10-2026].** El sistema antiguo no se puede exportar, y la Mesa de Ayuda nueva empieza en 2027 con su propia numeración (`TIC-2027-00001`). Por eso:

- **Los números viejos no se convierten en tickets** ni se mezclan con la numeración nueva. No hay datos de ellos más allá del número.
- **Viven en el evento del equipo que respaldan**, en una columna de texto `soporte_anterior` en `mantenimientos_bien`, `asignaciones_bien` y `bajas_bien`. Esas mismas tablas tienen `ticket_id`, que apunta a la Mesa de Ayuda nueva. Un evento tiene uno de los dos, o ninguno (por ejemplo, un preventivo de campaña).
- **En la ficha del equipo** se muestran en la línea de tiempo como «Soporte N.º 45062 (sistema anterior)», sin enlace, y el buscador de equipos también busca por ese número. Sirven para cruzar con los memorandos y con lo que pida Control de Bienes o Contraloría.
- **El período de transición:** el inventario estará en uso antes que la Mesa de Ayuda, así que hasta el arranque de 2027 los técnicos siguen atendiendo con el sistema antiguo. Mientras tanto, al registrar un mantenimiento, traspaso o baja a mano se puede escribir el número viejo. **Cuando la Mesa de Ayuda arranca, ese campo deja de pedirse** y queda de solo lectura (con una fecha de corte configurable); desde entonces lo que va es el ticket.
**La vigencia tecnológica pasa a contratos** a partir del texto: el proceso (`SIE-GADPE-018-2021`), el administrador y las ventanas de mantenimiento («1.- JULIO - 2024…», «Entre el 15 y 30 de octubre del 2022 / 2023 / 2024»). Con el Excel actual salen 6 contratos; los que no traen proceso se llaman «Por revisar N: …» y TIC los corrige desde Configuración.

**El informe** es un Excel con cuatro pestañas: el resumen, cada equipo con su resultado y sus avisos, los nombres que no se emparejaron y por qué, y los contratos creados. Con el informe revisado, se corre sin `--simular`.

---

## 8. Plan de trabajo

Cada punto es un PR con sus pruebas Pest y, si hay pantalla, revisión en el navegador. El orden propuesto deja algo usable al cierre de cada fase.

### Fase 0: Cimientos

| PR | Contenido |
|---|---|
| 0.1 | Subsistema `tic` en el frontend (shell, color, navegación, inicio vacío) y `tecnico-dtic` fuera del Dispensario |
| 0.2 | Permisos y policies de los dos módulos (enum, seeder, migración), rutas por permiso y retiro de los scripts generadores |

### Fase 1: Inventario

| PR | Contenido |
|---|---|
| 1.1 | Modelo de datos: migraciones de ajuste, catálogos (ubicaciones, subtipos), contratos de vigencia, enums de estado, servicios y recursos reescritos |
| 1.2 | Pantallas de equipos: listado con filtros, ficha con pestañas, registrar y editar, catálogos en Configuración |
| 1.3 | Custodia: asignar, traspasar y devolver, con acta en PDF y memorando; historial; «Mis equipos» en el Portal |
| 1.4 | Importador del Excel con simulación e informe |
| 1.5 | Mantenimientos: correctivo, preventivo y repotenciación, ligados al contrato de vigencia y al ticket |
| 1.6 | Bajas: informe técnico en PDF, aprobación, componentes que quedan; etiqueta QR imprimible por equipo |

### Fase 2: Préstamo de equipos

Depende solo de la fase 1 (1.1 y 1.2). No necesita la Mesa de Ayuda, así que puede estar en uso antes de 2027.

| PR | Contenido |
|---|---|
| 2.1 | Backend: equipos prestables, préstamos e ítems, estados con historial, folio `PRE-AAAA-00001`, restricción de no solapamiento, reglas (plazo, horario, anticipación), permisos y policies |
| 2.2 | Portal: «Disponibilidad» (estado ahora y agenda por día y semana), solicitar, «Mis préstamos» y cancelar |
| 2.3 | `/tic/prestamos`: bandeja, aprobar o rechazar, entregar y recibir con fecha, hora y condición, préstamo directo, agenda de ocupación |
| 2.4 | Avisos (aprobado, rechazado, recordatorio, vencido), paso automático a `no_retirado`, bloqueo en la desvinculación y reporte de uso por equipo |

### Fase 3: Mesa de ayuda

| PR | Contenido |
|---|---|
| 3.1 | Backend de tickets reescrito: estados con historial, folio, prioridad, alcance por policy, comentarios con adjuntos |
| 3.2 | SLA en horas hábiles con pausa, alertas reales, escalamiento por nivel y cierre automático |
| 3.3 | Portal «Mis tickets»: crear, seguir, responder, confirmar y calificar |
| 3.4 | Bandeja y detalle del ticket en `/tic`: asignar, atender, notas internas, equipo vinculado → mantenimiento |
| 3.5 | Correos (asignado, pendiente de usted, resuelto, SLA) y configuración de categorías, SLA y técnicos |

### Fase 4: Tablero y reportes

| PR | Contenido |
|---|---|
| 4.1 | Tablero de Inicio (tickets, SLA, equipos por estado, unidad y antigüedad, vigencias por vencer, préstamos en curso y vencidos) |
| 4.2 | Reportes en Excel y PDF: inventario por unidad o ubicación, obsolescencia, tickets por técnico y categoría, satisfacción |

### Fase 5: Ampliaciones

En el orden acordado [D11]. TIC llenará el inventario a mano: la carga del Excel queda disponible, pero ya no se planifica.

| Orden | PR | Contenido |
|---|---|---|
| 1 | 5.3 | Impresoras, monitores y escáneres a mano: la ficha de características por tipo y el registro en serie |
| 2 | 5.2 | Constatación física por QR desde el celular, con alta en sitio de lo que no esté registrado; la hace solo TIC |
| 3 | 5.1 | Plan de mantenimiento preventivo por campaña (piso, técnico, avance), como el «Planificador» |
| 4 | 5.4 | Consumibles (tóner, tinta y repuestos): pedido a Bodega, entregas por impresora y saldo de lo que guarda TIC. Se divide en 5.4a–5.4d (abajo) |
| 5 | 5.5 | Base de conocimiento, a mediados de 2027, con tickets reales |

Además, dos ajustes a lo ya construido, que salen del cuestionario del 16-10-2026 (sección 9.1):

| PR | Contenido |
|---|---|
| 5.1b | Una campaña de preventivo puede ser **del proveedor**: se elige el contrato de vigencia tecnológica, y cada equipo hecho queda como mantenimiento del proveedor (`MantenimientoBien::POR_PROVEEDOR`, con `contrato_vigencia_id`), contado contra ese contrato [P12] |
| 5.2b | El acta de constatación física suma una tercera firma, la de **Activos Fijos y Bodega**, cuando participa en el recorrido. Se marca al abrir la constatación [P13] |

#### 5.4 Consumibles (decidida el 16-10-2026)

El diseño detallado está en `docs/Diseno_Consumibles_TIC.docx`. Las respuestas de TIC lo ajustan así (las marcas [Pn] son las preguntas de la sección 9.1):

- **Catálogo único** de tóner, tinta, cartuchos, cintas, unidades de imagen, kits de mantenimiento y repuestos informáticos, cada uno con su tipo [P9], el código de bodega (opcional y sin repetirse) [P8] y la compatibilidad **por modelo** de impresora [P1].
- **Saldo solo de lo que guarda TIC** [P4]. Cada consumible dice si lo guarda TIC:
  - si lo guarda TIC: apertura a mano [P7], ingresos con su documento (egreso de bodega, acta o memorando) [P8], entregas y ajustes; el saldo es la suma de los movimientos, es un **saldo único** sin lotes [P2], y lo que baja del mínimo se ve **solo en el tablero** [P6];
  - si lo despacha Bodega: solo se registran los pedidos y las entregas (el consumo por impresora y por área); no hay ingresos, ajustes ni saldo, porque el saldo es de Bodega.
- **El pedido sale de un ticket** [P3]. El servidor pide en TIC; TIC abre el ticket de la categoría nueva **«Consumibles»** (Soporte Técnico) [P16] a nombre del servidor, con la impresora del inventario. Desde el ticket genera la **«Solicitud de materiales informáticos a bodega»**:
  - mismo formato que el Excel de hoy, en original y copia;
  - número de pedido correlativo por año;
  - para el jefe de Gestión Administrativa; de parte del servidor, con su unidad;
  - códigos del equipo (nuevo y anterior), códigos de bodega, descripción y cantidad solicitada;
  - cinco firmas: el jefe de la unidad del servidor (del organigrama, ya no de una hoja «Directores»), el jefe de TIC, el jefe de Gestión Administrativa, quien solicita y quien entrega.

  Cuando Bodega despacha, TIC anota la **cantidad despachada**: esa es la entrega, ligada a la impresora y a la unidad, y cierra el ticket. Hasta que arranque la mesa de ayuda en 2027, la misma solicitud se genera desde el módulo de consumibles, sin ticket.
- **Sin constancia de entrega**: el registro y el reporte mensual bastan [P5].
- **Registran** los técnicos y el Jefe de TIC; el auditor consulta; nada se borra, un movimiento mal hecho se anula con su motivo [P10].
- El campo de texto «consumible» de la ficha de la impresora **sale del formulario**; lo ya escrito se sigue mostrando [P11].

| PR | Contenido |
|---|---|
| 5.4a | Tablas, catálogo, compatibilidad por modelo, la marca «lo guarda TIC» y los movimientos con sus reglas (saldo nunca negativo, bloqueo de la fila al entregar, anulación con motivo) y pruebas |
| 5.4b | Pantallas: catálogo, detalle con kárdex, ingreso, ajuste, entrega (con el lector QR) y la sección «Consumibles» en la ficha de la impresora; se retira el campo de texto |
| 5.4c | Solicitud a bodega: número, PDF con el formato actual, cantidad despachada como entrega; categoría «Consumibles» y el enlace con el ticket |
| 5.4d | Reportes de consumo (por impresora, área o consumible), kárdex en Excel, saldo a una fecha y el bloque de stock mínimo en el tablero |

**Hecho en la 5.4a** (el modelo y las reglas, sin pantallas)

- **Tablas** (migración `2026_11_05`): `consumibles`, `consumible_modelos` y `movimientos_consumible`.
- **El catálogo.** Cada consumible lleva descripción, tipo, color, presentación, código de bodega y si lo guarda TIC.
  - Tipos: tóner, tinta, cartucho, cinta, unidad de imagen, kit de mantenimiento, otro de impresión y repuesto informático.
  - No se borra: lo que ya no se compra se desactiva.
  - Desactivarlo o pasarlo a Bodega exige su saldo en TIC en cero; si no, ese material quedaría fuera de toda cuenta.
- **La compatibilidad** va por marca y modelo, comparado sin mayúsculas ni espacios. El detalle muestra, junto a cada modelo, los equipos del inventario que coinciden; un modelo sin equipos es la señal de que alguna ficha lo escribe distinto. Se agrega un modelo también desde la entrega.
- **Los movimientos.** La cantidad va con signo: suman la apertura y el ingreso, resta la entrega, el ajuste va de los dos lados. Una restricción de la base lo exige.
  - **Apertura:** una sola viva por consumible, y va antes que todo el kárdex.
  - **Ingreso:** un documento (egreso de bodega, acta o memorando) con uno o varios consumibles, y la fecha de compra.
  - **Entrega:** uno o varios consumibles a la vez.
    - Lo de impresión va a un equipo de un modelo compatible que no esté dado de baja; el repuesto, a un equipo o a nadie en particular.
    - Retira por defecto el custodio del equipo. La entrega guarda la unidad de ese momento: la del custodio o, si el equipo no tiene, la del equipo o la de quien retira.
    - Lleva el ticket opcionalmente (5.4c).
  - **Ajuste:** con su motivo (daño, caducidad, diferencia en el conteo u otro) y el detalle.
- **El saldo nunca queda negativo**, ni hoy ni en ningún punto del kárdex.
  - En el mismo día, lo que entra va antes que lo que sale.
  - Una entrega con fecha atrasada se rechaza si en esa fecha no alcanzaba, y la anulación de un ingreso, si el kárdex lo necesitó.
  - Cada movimiento bloquea la fila de sus consumibles, en orden de id, así que dos entregas simultáneas se atienden una tras otra.
- **Lo que despacha Bodega** registra solo entregas, que no tocan ningún saldo (`afecta_saldo` falso). Si después pasa a TIC, arranca en cero.
- **Anular** pide un motivo; el movimiento deja de contar, pero sigue en el kárdex.
- **API** en `inventario/consumibles` (catálogo, detalle, kárdex con saldo tras cada movimiento, apertura, ingresos, entregas, ajustes, modelos y anulación) y `inventario/bienes/{id}/consumibles`. Esta última es la sección de la ficha: compatibles con su saldo, últimas entregas, días desde la última y el texto viejo del campo «consumible».
- **Permisos:** consultar es `ver-inventario-ti`; todo lo demás, `gestionar-inventario-ti` [P10].

**Hecho en la 5.4b** (las pantallas; `features/consumibles-ti`)

- **Inventario › Consumibles** (`/tic/inventario/consumibles`): el catálogo con el saldo de lo que guarda TIC, resaltado si bajó del mínimo, y los modelos a los que sirve cada uno.
  - Filtros: texto, tipo, modelo de equipo, quién lo guarda, bajo el mínimo e inactivos.
  - Desde aquí: nuevo consumible (con sus modelos compatibles), registrar ingreso (un documento con varios consumibles) y entregar.
- **El detalle** (`/tic/inventario/consumibles/{id}`):
  - el saldo, el mínimo, lo entregado en el año y la última entrega;
  - los modelos compatibles con los equipos que coinciden (o el aviso si ninguno coincide);
  - el kárdex, con fechas, el saldo tras cada movimiento y lo anulado tachado y con su motivo;
  - las acciones de apertura (si no la tiene), ajuste, ingreso, anular y agregar o quitar modelos.
- **Entregar** (`/tic/inventario/consumibles/entregar`, o desde la ficha del equipo con `?bien=`):
  - el equipo se elige con el buscador, escribiendo su código o leyendo su etiqueta QR con el lector de la constatación;
  - aparecen los compatibles con su saldo (sin pasar del saldo) y se agregan repuestos;
  - «¿Falta uno?» marca un consumible como compatible con el modelo del equipo sin salir de la pantalla;
  - quien retira es el custodio salvo que se elija otro; sin custodio, es obligatorio;
  - un repuesto puede ir sin equipo, a un servidor.
- **La ficha del equipo** tiene la pestaña **Consumibles**: los compatibles con su saldo, las últimas entregas y los días desde la última. Lo que se anotaba en el campo de texto aparece arriba.
- **El campo «consumible»** sale del formulario de la impresora [P11]. Lo escrito se muestra en la ficha («Consumible (anotado antes)») y en el formulario, y se conserva al editar; «Registrar otro igual» no lo copia.
- Visto en el navegador con datos de prueba locales (equipos 902031–902033, cinco consumibles) en claro, en oscuro y a 375 px.

**Hecho en la 5.4c** (la solicitud a bodega y el ticket «Consumibles»)

- **Tablas** (migración `2026_11_06`): `solicitudes_bodega` y `solicitud_bodega_items`. También `movimientos_consumible.solicitud_bodega_id`, y la marca `es_consumibles` en `categorias_ticket` con la categoría **«Consumibles»** sembrada (Soporte Técnico, lleva equipo) [P16]. Si TIC ya tenía una con ese nombre, solo se marca.
- **La solicitud**, número **SB-AAAA-NNNN** correlativo por año.
  - Desde un ticket «Consumibles» toma el solicitante y el equipo; una sola pendiente por ticket. Sin ticket, se dice de parte de quién y, si hace falta, el equipo.
  - Lo de impresión exige un equipo de un modelo compatible, como su entrega. Hasta 25 renglones.
  - Firmantes sellados al generarla, todos del organigrama (`FirmanteOrganigramaService::jefeDeUnidadEn`): el jefe de la unidad del servidor, el de TIC (`helpdesk.unidad_tic_codigo`) y el de Gestión Administrativa (`inventario.unidad_bodega_codigo`, por defecto GADPE-01). Un puesto vacante sale con el cargo y sin nombre.
- **El PDF** reproduce la hoja «REPUESTOS PEDIDOS»: original y copia lado a lado en A4 horizontal.
  - Encabezado: fecha, para, de, proceso (la dirección) y subproceso (la unidad), el párrafo con para qué es, y los códigos nuevo y anterior del equipo.
  - Renglones con código de bodega, descripción y cantidades solicitada y despachada en número y letra (`NumeroALetras::cantidad`), con al menos doce filas.
  - Cinco firmas.
- **El despacho**: TIC anota cuánto despachó Bodega por renglón (0 = nada, nunca más de lo pedido).
  - Lo despachado es la entrega a quien pidió y a su equipo.
  - Lo que guarda TIC entra antes a su saldo con la solicitud por documento y sale en la misma entrega, así que el saldo no cambia.
  - Con ticket, el ticket se resuelve con lo entregado y **se cierra** sin esperar la confirmación, porque el servidor firmó la recepción (`TicketEstadoService::cerrarConEntrega`).
  - Resolver a mano un ticket «Consumibles» no deja un mantenimiento en la ficha.
- **Anular** solo la pendiente, con motivo. La despachada se corrige anulando sus movimientos.
- **Pantallas**:
  - Inventario › Solicitudes a bodega (`/tic/inventario/consumibles/solicitudes`), con filtros, imprimir, anotar despacho y anular; al generarla se abre el PDF.
  - En el ticket «Consumibles», la sección «Solicitud a bodega» con lo mismo.
- **Permisos:** consultar e imprimir, `ver-inventario-ti`; generar, despachar y anular, `gestionar-inventario-ti`.

**Hecho en la 5.4d** (reportes y tablero; con ella se cierra la 5.4)

- **Consumo** (`tic/reportes/consumos`), en pantalla, Excel y PDF: las entregas vivas de un período (hasta un año), de TIC y de Bodega.
  - Se agrupan por consumible, por área (la que guardó cada entrega, así que no se mueve si el servidor cambia de unidad) o por impresora.
  - Cada grupo trae su desglose: por área si se agrupa por consumible, por consumible en los otros casos. Se filtra por tipo.
  - El Excel lleva tres hojas: el resumen, el desglose y las entregas una por una. Es el reporte mensual que reemplaza la constancia de entrega [P5].
- **Saldo a una fecha** (`tic/reportes/saldo-consumibles`), en pantalla, Excel y PDF: lo que guarda TIC al cierre de un día, para cuadrar con Bodega en el cierre del año.
  - Lleva el último movimiento de cada consumible y lo que estaba bajo el mínimo.
  - Los inactivos salen solo si todavía tenían saldo ese día.
- **Kárdex en Excel** (`inventario/consumibles/{id}/kardex/excel`), con las fechas que se ven en el detalle; lo anulado sale con su motivo.
- **Tablero de Tecnologías**: el bloque «Consumibles», con lo que guarda TIC y bajó del mínimo (lo que más falta primero) y las unidades entregadas en el mes. Es el único aviso de stock [P6].
- **Pantallas**: las pestañas «Consumo» y «Saldo de consumibles» en Tecnologías › Reportes, y el botón «Excel» en el kárdex del detalle.
- **Permisos**: los de consultar el inventario (`ver-inventario-ti` o `gestionar-inventario-ti`), también el auditor.

**Hecho en la 5.1b** (la campaña de preventivo del proveedor) [P12]

- **Migración `2026_11_07`**: `campanias_mantenimiento` suma `realizado_por` (`tic` o `proveedor`) y `contrato_vigencia_id`. El técnico y el lugar pasan a ser opcionales en la tabla; una restricción de la base exige técnico y lugar en la de TIC, y el contrato en la del proveedor.
- **Reglas decididas**:
  - La del proveedor pide su contrato de vigencia. El técnico de TIC es opcional: acompaña o hace el seguimiento, pero el mantenimiento queda a nombre de la empresa, sin técnico.
  - Solo entran equipos que cubre el contrato. Al crearla, los del contrato en el lugar elegido o, sin lugar, todos los del contrato; al agregar, se rechazan los que no cubre.
  - Cada equipo hecho es un mantenimiento preventivo del proveedor (`POR_PROVEEDOR`, con su contrato) y sale entre los mantenimientos de ese contrato.
  - No se crea una campaña que empieza después del fin del contrato, ni se registra lo que el proveedor hizo después de ese fin: ya no cuenta contra él.
  - Quién la hace, el contrato y el lugar quedan como se crearon: al editar no se cambian.
- **Pantallas**:
  - En la nueva campaña, «La hace TIC / La hace el proveedor de la vigencia». Con el proveedor: el contrato (solo los vigentes, con cuántos equipos cubre y hasta cuándo), la ubicación opcional («Todas las del contrato») y el técnico de TIC que acompaña.
  - El listado dice quién la hace (la empresa y su contrato); el detalle, lo mismo en su cabecera.
  - Al marcar como hecho no hay técnico que elegir, y la fecha no pasa del fin del contrato. Al agregar equipos se avisa que solo entran los del contrato.

**Hecho en la 5.2b** (Activos Fijos y Bodega en el acta de constatación) [P13]

- **Migración `2026_11_08`**: `constataciones` suma `participa_activos_fijos` (falso por defecto) y `firmante_activos_fijos` (`{nombre, cargo}`, vacío hasta el cierre).
- **Reglas decididas**:
  - **Quién firma**: el jefe de la unidad Activos Fijos y Bodega en el organigrama (`FirmanteOrganigramaService::jefeDeUnidadEn`, que también ve al subrogante), buscada por su código en `inventario.unidad_activos_fijos_codigo` (`INVENTARIO_UNIDAD_ACTIVOS_FIJOS_CODIGO`, por defecto `GADPE-01-01`). Es el mismo patrón que la solicitud a bodega (5.4c).
  - **Sellado al cerrar**, con la fecha del cierre: el acta se reimprime igual aunque después cambie el jefe. Mientras sigue en curso, el detalle y el acta muestran al jefe de hoy.
  - Un puesto vacante, o una unidad que no está con ese código, sale con el cargo («Responsable de Activos Fijos y Bodega» si el puesto no tiene uno) y sin nombre: se firma a mano. El cierre no se bloquea por eso.
  - **La marca se pone al abrir y se puede cambiar mientras la constatación sigue en curso**, porque Activos Fijos puede sumarse a mitad del recorrido o marcarse por error, y la firma no cambia nada de lo escaneado. Cerrada, queda fija junto con su firmante. El cambio y el cierre no se cruzan: el cierre bloquea la fila y el cambio solo actualiza una que siga en curso.
- **El acta**: con Activos Fijos, el párrafo dice «con la participación de la Unidad de Activos Fijos y Bodega» y suma la tercera firma, «Por Activos Fijos y Bodega», con el nombre y el cargo sellados; sin ella, quedan las dos de TIC.
- **API**: `participa_activos_fijos` al abrir (`POST inventario/constataciones`), en la cabecera y en el listado; el detalle trae `firmante_activos_fijos` (`{nombre, cargo, sellado}` o null). `PATCH inventario/constataciones/{id}/activos-fijos` la cambia en curso (`gestionar-inventario-ti`); cerrada responde 422.
- **Pantallas**:
  - En la nueva constatación, el interruptor «Participa Activos Fijos y Bodega».
  - En el detalle, la sección «Firmas del acta» con las tres firmas: quién firma por Activos Fijos y si ya quedó sellado, o «No participa». Mientras sigue en curso, quien gestiona el inventario la cambia ahí mismo.
  - El listado lo dice debajo del nombre («Con Activos Fijos y Bodega»).
- **Producción**: `php artisan migrate` (2026_11_08) y, si la unidad Activos Fijos y Bodega no es `GADPE-01-01`, `INVENTARIO_UNIDAD_ACTIVOS_FIJOS_CODIGO`.

---

## 9. Decisiones de la Unidad de TIC

| # | Pregunta | PR que afecta | Decisión |
|---|---|---|---|
| D1 | ~~¿De qué sistema salen los números de «SOPORTE»? ¿Se pueden exportar sus tickets?~~ | — | **Resuelta (12-10-2026):** el sistema antiguo no se puede exportar; la Mesa de Ayuda nueva arranca en 2027. Los números viejos quedan como `soporte_anterior` en el evento del equipo (sección 7) |
| D2 | ~~¿Quién es el dueño del código institucional? ¿TIC puede registrar un equipo antes de que tenga código?~~ | — | **Resuelta (13-10-2026):** todo bien, comprado o donado, entra por Activos Fijos, que le asigna el código. TIC registra solo equipos con código; el código es obligatorio (sección 4.2) |
| D3 | ~~«Custodia administrativo» frente a «asignado»: ¿son dos papeles (el responsable del bien ante Bienes y quien lo usa)?~~ | 1.1 y 1.3 | **Aceptada (13-10-2026):** Un solo custodio, que es quien firma el acta, y un campo opcional «usuario» cuando no coincide |
| D4 | ~~¿El memorando GTIC se genera en el sistema (número y PDF) o se hace en Quipux y solo se anota su número y su PDF?~~ | 1.3 y 1.6 | **Aceptada (13-10-2026):** Anotar el número y adjuntar el PDF; el acta sí la genera el sistema |
| D5 | ~~¿El «Jefe de TIC» es el rol `admin-ti` (que hoy es el superadministrador del sistema) o un rol nuevo `jefe-tic`?~~ | 0.2 | **Aceptada (13-10-2026):** Rol nuevo `jefe-tic`; `admin-ti` sigue siendo el administrador técnico |
| D6 | ~~¿La mesa de ayuda se divide por las subunidades de TIC (Soporte Técnico, Infraestructura y Redes, Desarrollo de Software, Seguridad de la Información)? ¿Hay un nivel 3 de proveedor por la vigencia tecnológica?~~ | 3.1 | **Aceptada (13-10-2026):** Sí, por subunidad, con el proveedor como nivel 3 ligado al contrato |
| D7 | ~~Categorías de ticket y tiempos de SLA por prioridad~~ | 3.2 | **Aceptada (13-10-2026):** TIC entrega la lista; mientras tanto se siembra una base (hardware, software, red, correo, impresoras, accesos, sistemas institucionales) |
| D8 | ~~¿Los equipos en sedes fuera del edificio (San Mateo, Quinindé, UNAMYDESC) se manejan igual?~~ | 1.1 | **Aceptada (13-10-2026):** Sí, como ubicaciones con su sede |
| D9 | ~~El terremoto de abril de 2025: ¿se registra como un evento masivo con los equipos afectados o basta una anotación por equipo?~~ | 1.4 | **Aceptada (13-10-2026):** Anotación por equipo, con su número de soporte |
| D10 | ~~Orden: ¿inventario, préstamos y después mesa de ayuda (como se propone), o mesa de ayuda antes?~~ | todo | **Aceptada (13-10-2026):** Inventario primero: tiene los datos listos, y el ticket de hardware y el préstamo necesitan el equipo. Préstamos después, porque no depende de la mesa de ayuda y la mesa arranca en 2027 |
| D11 | ~~¿Entra la fase 5 (consumibles, impresoras, plan preventivo, QR, base de conocimiento) y en qué orden?~~ | fase 5 | **Aceptada (13-10-2026):** entra en el orden 5.3, 5.2, 5.1, 5.4, 5.5. TIC llena el inventario a mano; monitores y escáneres van como equipos propios; la constatación la hace solo TIC; el tóner lo administra TIC |
| D12 | ~~Los accesorios que se prestan sin código institucional: ¿se registran? ¿Con qué código?~~ | — | **Resuelta (13-10-2026):** no existen. Todo lo prestable sale del inventario y tiene su código institucional, porque todo entra por Activos Fijos |
| D13 | ~~¿El servidor pide un equipo concreto o un tipo?~~ | — | **Resuelta (13-10-2026):** el servidor elige uno o varios equipos concretos entre los disponibles |
| D14 | ~~¿Quién aprueba el préstamo: solo TIC, o también el jefe inmediato del servidor?~~ | 2.1 | **Aceptada (13-10-2026):** Solo TIC; el jefe no interviene en un préstamo de horas |
| D15 | ~~En la disponibilidad del Portal, ¿el servidor ve quién tiene el equipo o solo que está ocupado y hasta cuándo?~~ | 2.2 | **Aceptada (13-10-2026):** Solo «ocupado hasta las 15:00»; el nombre lo ve TIC |
| D16 | ~~Reglas del préstamo: plazo máximo, anticipación mínima, si se presta fuera del edificio, fuera del horario o en fin de semana, y si quien tiene un préstamo vencido puede pedir otro~~ | 2.1 | **Aceptada (13-10-2026):** Configurables en `/tic`; por defecto hasta 5 días hábiles, sin préstamo nuevo mientras tenga uno vencido, y margen de 1 hora para retirar |
| D17 | ~~Constancia: ¿basta el registro con la fecha y la hora reales, o se imprime un acta de préstamo para firmar?~~ | 2.3 | **Aceptada (13-10-2026):** Registro en el sistema y correo al servidor en la entrega y la devolución; acta en PDF opcional para préstamos de varios días o fuera del edificio |
| D18 | ~~¿La ubicación de un equipo se deriva de su unidad, o es un dato propio del equipo?~~ | 4 | **Aceptada (13-10-2026):** Propio del equipo, porque una nueva administración puede cambiar de piso a las unidades. Cada unidad tiene una ubicación habitual que solo se propone, y la mudanza en lote mueve los equipos cuando una unidad se cambia de piso. Sedes: Edificio Central, Dispensario Médico y San Mateo; UNAMY ya no existe |

### 9.1 Cuestionario del 16 de octubre de 2026

Preguntas de `docs/Preguntas_TIC_Subsistema_Tecnologias.docx` (21, numeradas P1–P21 en este documento). El 16-10-2026 TIC **aceptó todas las propuestas**; las tres respuestas propias son la P18, la P20 y la P21.

| # | Tema | PR | Decisión |
|---|---|---|---|
| P1 | Compatibilidad del consumible | 5.4a | Por modelo de impresora (marca y modelo) |
| P2 | Lotes de compra | 5.4a | Saldo único; la fecha de compra queda en el ingreso |
| P3 | Cómo se pide | 5.4c | Por ticket «Consumibles», que genera la solicitud a bodega; la entrega es la cantidad despachada. Hasta 2027, la solicitud sale del módulo |
| P4 | Quién guarda el material | 5.4a | Saldo solo de lo que guarda TIC: cada consumible lo indica. Lo que despacha Bodega se registra sin saldo |
| P5 | Constancia de entrega | — | Sin constancia impresa |
| P6 | Aviso de stock mínimo | 5.4d | Solo en el tablero |
| P7 | Saldo inicial | 5.4a | A mano, con un ingreso de apertura |
| P8 | Código y documento de bodega | 5.4a | Código de bodega opcional y único; cada ingreso anota su documento (egreso de bodega, acta o memorando) |
| P9 | Otros repuestos | 5.4a | En el mismo catálogo, con su tipo |
| P10 | Quién registra | 5.4a | Técnicos y Jefe de TIC; el auditor consulta; anular con motivo |
| P11 | Campo «consumible» de la ficha | 5.4b | Sale del formulario; lo escrito se sigue mostrando |
| P12 | Impresoras con contrato en el preventivo | 5.1b | Campañas también del proveedor, contra el contrato de vigencia |
| P13 | Firmas del acta de constatación | 5.2b | Tercera firma de Activos Fijos y Bodega cuando participa (hecho: su jefe del organigrama, sellado al cerrar) |
| P14 | Vida útil por tipo de equipo | — | La fija TIC en Configuración › Tipos (hoy todos en 0) |
| P15 | Fichas de características | — | Se quedan como están |
| P16 | Categorías de ticket | 5.4c | La lista base sirve, más «Consumibles» |
| P17 | SLA | — | Se quedan como están hasta tener datos de 2027 |
| P18 | Dominio y HTTPS | puesta en producción | **Abierta:** tendrá dominio propio y HTTPS, pero aún no está asignado. Hasta entonces no se imprimen etiquetas QR (llevan la dirección) y la cámara del celular no funciona en la constatación |
| P19 | Tarea programada del servidor | puesta en producción | La configura Infraestructura y Redes al instalar y la revisa tras cada reinicio |
| P20 | Cuenta de correo | puesta en producción | Por ahora, la cuenta del `.env` actual (`tic@gadpe.gob.ec`); la cuenta exclusiva del sistema queda para después |
| P21 | Subunidades de TIC | — | Confirmadas: Desarrollo de Software, Infraestructura y Redes, Seguridad de la Información y Soporte Técnico |
