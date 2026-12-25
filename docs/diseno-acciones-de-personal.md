# Diseño de Acciones de Personal y actos laborales

**SGTH — GAD Provincial de Esmeraldas** · Versión 2, 9 de octubre de 2026 · Base: `main` en `0f5a9397`

Estado: **diseño decidido**. Incorpora las respuestas de Talento Humano del 9 de octubre (sección 11). Solo quedan pendientes los documentos y confirmaciones de la sección 11.2.

Marcas que usa el documento:

- **[Ley]**: lo resuelve una norma vigente, con su artículo.
- **[TH]**: decisión de Talento Humano, con la pregunta que la tomó (por ejemplo, [TH N9]) o su fecha.
- **[Hoy]**: lo que hace el sistema en `main`.
- **[Pendiente]**: falta un documento o una confirmación de TH (11.2).

---

## 1. Resumen

1. **Cinco regímenes, cinco instrumentos y un solo registro.** Cada régimen formaliza sus actos con el documento que le da la ley. Todos los actos comparten el registro, el historial, la aplicación en la fecha en que rigen y la nómina.

   | Régimen | Quiénes | Instrumento | Sección |
   |---|---|---|---|
   | LOSEP, con nombramiento | permanente, provisional (incluido el de prueba), libre nombramiento | **Acción de personal** (`AP-AAAA-NNNN`) | 4 a 7 |
   | LOSEP, servicios ocasionales | ocasionales | Ingreso: **registro del contrato**, sin acción [TH N7]. Lo demás: acción de personal | 9.11 |
   | Código del Trabajo | obreros | **Contrato, adenda y hoja de registro interno**, sin acción de personal [TH] | 9.15 |
   | Contrato civil | servicios profesionales | **Contrato y adendas**, sin acción [TH N6] | 9.10 |
   | Dignidades de elección popular | Prefecto y Viceprefecto | **Acto con su documento de origen**, sin acción [TH] | 9.14 |

2. **Las acciones de personal de la LOSEP quedan en 16 clases y 7 familias**, alineadas con el Art. 21 del Reglamento. Se usan los nombres de la ley [TH N1]:
   - **traslado**: la persona pasa a otro puesto vacante de la misma institución;
   - **traspaso**: el puesto cambia de unidad;
   - **ascenso**: con prueba y reserva del puesto anterior [TH N2].

   El grupo sigue llamándose «Cambio administrativo», como hoy [TH N4].
3. **Lo que el sistema hace mal hoy y este diseño corrige:**
   - cuatro acciones que se registran y no cambian nada;
   - una cesación que no desactiva al servidor;
   - actos que pasan fuera del módulo sin acto (cambios de puestos ocupados, borrado de puestos);
   - una nómina que no lee ningún acto;
   - un catálogo que mezcla actos, tipos antiguos y bitácora.
4. **Lo que decidió TH y cambia la propuesta original:**
   - las licencias con remuneración y las vacaciones van **sin acción**, en Asistencia [TH N11, N12];
   - no se usa el cambio administrativo temporal del Art. 38 [TH N4];
   - la licencia sin remuneración queda solo para permanentes [TH N9];
   - los reemplazos siguen siendo ocasionales o profesionales [TH N10];
   - no hay delegación de firma [TH 20, 21, N14];
   - la amonestación escrita **sí** lleva acción [TH N13];
   - se agrega la restitución con datos judiciales [TH N15];
   - la supresión de puestos se aplaza [TH N16].
5. **Plan**: 7 fases y unos 32 PRs (sección 12). La fase 1 no depende de nada pendiente. Los documentos que faltan de TH (contrato colectivo y reglamento interno) bloquean solo una parte del bloque de obreros.

---

## 2. Diagnóstico: la ley contra el sistema

Esta sección describe el sistema **antes** del rediseño.

### 2.1 Los actos del Art. 21 del Reglamento, uno por uno

El Art. 21 del Reglamento a la LOSEP enumera lo que se formaliza en el formulario «Acción de Personal». El formulario oficial del Ministerio (formato del 27-05-2014, aún en uso) trae 23 casillas.

| Acto (Art. 21) | Base | [Hoy] en el sistema | Brecha |
|---|---|---|---|
| Ingreso / nombramiento | LOSEP 16–18 | `ingreso`: crea el vínculo | Pisa la antigüedad (`ContratoServidorService.php:645-648`). Concurso formal → permanente directo, sin prueba (`SolicitudCertificacionController.php:662`). Sin acta del concurso |
| Reingreso | Reg. 21 | Es un ingreso más | Pisa `fecha_ingreso_institucion` |
| Restitución | LOSEP 46 | No existe | — |
| Reintegro | LOSEP 32 | No existe: lo único posible es anular la ausencia | — |
| Ascenso | LOSEP 68 | Retirado el 2026-07-23; se operaba como cesación + ingreso | Pierde el derecho a volver al puesto anterior y reinicia la antigüedad |
| Traslado | LOSEP 35–36 | Se llama «Traspaso» (solo permanentes) y «Prestación de servicios» (los demás) | Nombre cruzado; no valida igual remuneración ni vacante del mismo nivel |
| Traspaso | LOSEP 37 | No existe como acto sobre el puesto. Estructura cambia la unidad de un puesto ocupado sin acción | — |
| Intercambio voluntario | LOSEP 39 | El «Traslado administrativo» (entre instituciones) es documental | No cierra ni crea vínculo |
| Comisión con remuneración | LOSEP 30 | Existe | Exige 2 años de antigüedad y 1–6 años de duración. La ley vigente pide 1 año y permite hasta 2 años. El «2 años» venía de la LOIP anulada |
| Comisión sin remuneración | LOSEP 31 | Existe | Igual. Además, el tope legal es 6 años **acumulados en toda la carrera** |
| Licencia con remuneración | LOSEP 27 | Solo como «motivo» de una solicitud de vacaciones (`MotivoVacacion.php:6-16`) | Sin topes ni elegibilidad |
| Licencia sin remuneración | LOSEP 28 | Existe como acción **y** como motivo de vacaciones | Duplicada. La acción no pide fechas ni causal |
| Vacaciones | LOSEP 29 | Solicitud con PDF propio en Asistencia | — |
| Subrogación | LOSEP 126 | Módulo propio que crea la acción | No valida que el puesto sea del nivel jerárquico superior |
| Encargo | LOSEP 127 | Mismo módulo; se guarda como `subrogacion` | No se distingue en la acción; exige fecha de fin |
| Sanciones | LOSEP 43 | Desde Disciplinario (multa y suspensión) y **también a mano** desde el formulario | Se puede sancionar sin sumario. Anular la acción no revierte la sanción |
| Incremento de remuneración | Reg. 21 | Acción solo para Código del Trabajo | **No cambia el sueldo**: no hay campo para el monto |
| Revisión de la clasificación | LOSEP 61–62 | No existe. Estructura cambia el grupo ocupacional (el sueldo) de un puesto ocupado sin acto | — |
| Cesación | LOSEP 47 | 6 causales | Faltan remoción, supresión, fallecimiento, fin del contrato ocasional y las del Código del Trabajo. **No desactiva al servidor** |
| Destitución | LOSEP 48 | Cesación con causal destitución, desde Disciplinario y **a mano** | Igual que la sanción |
| Supresión de puesto | LOSEP 60 | `eliminarPuesto` borra el puesto aunque esté ocupado (`EstructuraService.php:496-500`) | Supresión sin cesación ni indemnización |

### 2.2 Problemas de fondo

1. **Catálogo mezclado.** `TipoMovimientoPersonal` tiene 18 valores:
   - 8 que ofrece el formulario;
   - 1 que solo crea Subrogaciones;
   - 5 tipos antiguos (traslado, traspaso, comision_servicios, comision_sin_remuneracion, destitucion);
   - 4 que son bitácora (egreso, cambio_regimen, cambio_puesto, novedad_contrato).

   La API acepta los 18 (`StoreMovimientoPersonalRequest.php:21`), así que se pueden crear por fuera tipos sin efecto, o una subrogación sin fila en `subrogaciones`.
2. **El frontend copia las reglas.** `taxonomiaAccionPersonal.ts` replica a mano la matriz del backend. Hoy coinciden, pero cada cambio hay que hacerlo dos veces.
3. **Efectos inmediatos aunque la acción rija en el futuro.** Una renuncia registrada hoy que rige en 15 días cierra el contrato hoy.
4. **La situación del servidor se puede editar sin acto.** `regimen_laboral` y `fecha_ingreso_institucion` son editables en la ficha (`UpdateServidorRequest.php:76, 135`). Nadie escribe `Servidor.estado = false`. La nómina y los períodos de vacaciones solo miran ese estado, así que un cesado sigue «activo».
5. **Nómina desconectada.**
   - Toma `puesto->rmu` (`NominaService.php:70`), no `contratos_servidor.remuneracion`.
   - No consume ningún movimiento.
6. **Documento distinto del oficial.**
   - Imprime la fecha en que rige como fecha de emisión.
   - No marca la casilla del movimiento ni tiene campo de base legal.
   - Imprime el acta de posesión en sanciones y cesaciones.
   - No hay vista previa.
7. **Permisos por rol, sin separación de funciones.**
   - El asistente suscribe, registra y anula.
   - La pantalla no consulta permisos.
   - El titular ve sus propios borradores y acciones anuladas (`api.php:383, 411-412`).
8. **Inmutabilidad parcial.** Tras registrar se pueden reescribir la explicación, las fechas y los puestos. El visto bueno impugnado reescribe la explicación de una acción registrada (`VistoBuenoService.php:369-371`).
9. **Un solo instrumento para regímenes distintos.**
   - Obreros, profesionales, ocasionales y autoridades electas reciben acciones de personal.
   - Al Prefecto saliente no se le puede cesar.
   - A los obreros se les aplican figuras de la LOSEP que el Código del Trabajo no tiene.

---

## 3. Principios del diseño

1. **Un acto, una clase legal.** Cada acto tiene una sola clase con su base legal. La familia solo agrupa en la pantalla.
2. **Las reglas viven en un solo sitio.** El catálogo del backend (un enum) declara de cada clase:
   - su régimen e instrumento;
   - quién puede recibirla;
   - qué datos pide;
   - qué efecto produce;
   - la base legal que se imprime;
   - la casilla del formulario;
   - si es temporal;
   - si compromete presupuesto;
   - si se reporta al SIITH.

   El frontend lo pide por API y no lo copia.
3. **Ley primero, Talento Humano encima.** Cada regla dice de dónde sale: un artículo o una decisión de TH. Si TH restringe algo que la ley permite (N9, N10), queda escrito como decisión de TH.
4. **El efecto ocurre el día en que rige** [TH 10]. Registrar fija el acto; el cambio en el vínculo se aplica en la fecha «Rige a partir de».
5. **Lo que se sabe de una persona sale de sus actos registrados**: vínculo, puesto, sueldo, ausencias, estado y antigüedad. Nada de eso se edita a mano sin un acto, o queda auditado como corrección.
6. **Corregir no es lo mismo que terminar antes.**
   - Un error se **anula** y se emite de nuevo [TH 2026-09-29, 23].
   - Una ausencia que termina antes se cierra con un **reintegro**, que es otro acto [TH 17].
7. **Cada régimen con su instrumento** (tabla del resumen). El orden común no está en usar el mismo formulario para todos, sino en que **todo cambio en la situación de una persona sale de un acto registrado con su documento**.
8. **Quien tiene el procedimiento crea el borrador.** Disciplinario, Reclutamiento, Subrogaciones, Asistencia y Estructura generan sus actos en borrador; el registro de actos los formaliza. A mano solo se crean los actos sin procedimiento previo.

---

## 4. Catálogo de la LOSEP (acciones de personal)

Esta sección vale para permanentes, provisionales y libre nombramiento, y para los ocasionales salvo su ingreso. Los otros regímenes tienen su propio catálogo: obreros en 9.15, contrato civil en 9.10 y autoridades electas en 9.14.

### 4.1 Familias

| Familia | Clases |
|---|---|
| **Ingreso** | ingreso, nombramiento definitivo, reintegro, restitución |
| **Cambio administrativo** | ascenso, traslado, traspaso de puesto, intercambio voluntario, comisiones de servicios |
| **Licencias** | licencia sin remuneración |
| **Reemplazo de autoridades** | subrogación, encargo |
| **Puesto y remuneración** | revisión de la clasificación |
| **Régimen disciplinario** | sanción |
| **Cesación** | cesación con su causal |

Notas:
- «Cambio administrativo» se mantiene como nombre del grupo [TH N4]. La figura temporal del Art. 38 (hasta 10 meses al año) no se usa en el GAD y no entra al catálogo.
- Las licencias con remuneración y las vacaciones no son acciones de personal [TH N11, N12]: se registran en Asistencia (9.4).

### 4.2 Clases

- **Casilla**: la del formulario del Ministerio.
- **Efecto**: se detalla en la sección 7.
- **Origen**: «Manual» = se crea desde Acciones de Personal; los demás nombres son el módulo que crea el borrador.

| Familia | Clase (código) | Nombre | Base | Casilla | Efecto | Origen |
|---|---|---|---|---|---|---|
| Ingreso | `ingreso` | Ingreso y vinculación | LOSEP 16–18; Reg. 19 | INGRESO | CREA_VINCULO | Reclutamiento / Manual |
| Ingreso | `nombramiento_definitivo` | Nombramiento definitivo | LOSEP 17 b.5; Reg. 224–227 | NOMBRAMIENTO | CONVIERTE_NOMBRAMIENTO | Período de prueba (9.2) |
| Ingreso | `reintegro` | Reintegro | LOSEP 32 | REINTEGRO | TERMINA_AUSENCIA | Ausencias (botón y comando diario; fase 2.4) |
| Ingreso | `restitucion` | Restitución | LOSEP 46 | RESTITUCIÓN | CREA_VINCULO (con continuidad) | Manual |
| Cambio administrativo | `ascenso` | Ascenso | LOSEP 68; Reg. 190–191 | ASCENSO | REUBICA + RESERVA_PUESTO | Reclutamiento |
| Cambio administrativo | `traslado` | Traslado | LOSEP 35–36 | TRASLADO | REUBICA | Manual |
| Cambio administrativo | `traspaso_puesto` | Traspaso de puesto | LOSEP 37 | TRASPASO | ACTO_SOBRE_PUESTO | Estructura |
| Cambio administrativo | `intercambio_voluntario` | Intercambio voluntario | LOSEP 39–40 | INTERCAMBIO | CIERRA_VINCULO (y el ingreso del otro) | Manual |
| Cambio administrativo | `comision_con_remuneracion` | Comisión de servicios con remuneración | LOSEP 30 | COMISIÓN DE SERVICIOS | AUSENCIA | Manual |
| Cambio administrativo | `comision_sin_remuneracion` | Comisión de servicios sin remuneración | LOSEP 31 | COMISIÓN DE SERVICIOS | AUSENCIA + ECONÓMICO | Manual |
| Licencias | `licencia_sin_remuneracion` | Licencia sin remuneración | LOSEP 28 | LICENCIA | AUSENCIA + ECONÓMICO | Manual / Portal |
| Reemplazo | `subrogacion` | Subrogación | LOSEP 126; Reg. 270 | SUBROGACIÓN | ECONÓMICO + FIRMA | Subrogaciones |
| Reemplazo | `encargo` | Encargo | LOSEP 127; Reg. 271 | ENCARGO | ECONÓMICO + FIRMA | Subrogaciones |
| Puesto y remuneración | `revision_clasificacion` | Revalorización / Reclasificación / Ubicación | LOSEP 61–62 | REVALORIZACIÓN / RECLASIFICACIÓN / UBICACIÓN | ACTO_SOBRE_PUESTO + ECONÓMICO | Estructura (en lote) |
| Disciplinario | `sancion` | Sanción disciplinaria | LOSEP 43; Reg. 87 | OTRO | ECONÓMICO (multa) / AUSENCIA (suspensión) / DOCUMENTAL (amonestación escrita) | **Solo** Disciplinario |
| Cesación | `cesacion` | Cesación de funciones (con causal, 4.3) | LOSEP 47; Reg. 105, 146 | según la causal (RENUNCIA, DESTITUCIÓN, REMOCIÓN, JUBILACIÓN, SUPRESIÓN, OTRO) | CIERRA_VINCULO | Manual / Disciplinario / automática |

**`ingreso`**
- Exige puesto, partida, nombramiento y, si es provisional, su supuesto (b.1 a b.5).
- Quien gana un **concurso** entra con nombramiento **provisional de prueba (b.5)**, no permanente [TH N3, Ley 17 b.5]. El ingreso registra el **acta final del concurso** (número y fecha), que el formulario del Ministerio imprime.
- Detecta solo el **reingreso** (hubo un vínculo cerrado antes) y lo enlaza.
- **Ocasionales**: el ingreso no lleva acción de personal [TH N7, Ley: LOSEP 18 y Reg. 19]. Ver 9.11.
- Ficha médica ocupacional obligatoria [TH 25].

**`nombramiento_definitivo`**
- Convierte el vínculo provisional de prueba en permanente **sin cerrarlo**, así que la antigüedad sigue corriendo.
- El sistema lo prepara en borrador al cumplirse los 3 meses. Si no hubo evaluación, procede igual: la ley dice que «se otorgará el nombramiento definitivo» (LOSEP 17 b.5). Si la evaluación no fue satisfactoria, prepara en cambio la cesación.

**`reintegro`** [TH 17]
- Cierra la ausencia abierta en su fecha real: comisión, licencia sin remuneración o ascenso no superado.
- Prepara en borrador la salida del reemplazo, si lo hay [TH 18].

**`restitucion`** [TH N15]
- Vuelve al servidor a su puesto por sentencia (LOSEP 46). Se enlaza con la destitución o cesación que deja sin efecto, y mantiene la antigüedad continua.
- Datos obligatorios:
  - número de la causa judicial;
  - unidad judicial o tribunal;
  - fecha de la sentencia y de su ejecutoría;
  - puesto al que vuelve;
  - remuneraciones dejadas de percibir, que van a la nómina.
- Si el puesto lo ocupa un provisional (b.1), prepara su remoción.

**`ascenso`** [TH N2]
- Reubica al servidor en el puesto ganado con nombramiento provisional de prueba de hasta 6 meses.
- Su puesto de origen queda **reservado**: no se ocupa definitivamente ni se suprime (Reg. 190–191).
- Si supera la prueba, viene un `nombramiento_definitivo`. Si no la supera, un `reintegro` al puesto anterior con su sueldo.
- Sustituye la cesación + ingreso, que cortaba la antigüedad.

**`traslado`** [TH N1, 9]: la **persona** pasa a otro puesto **vacante** de la misma institución, con **igual remuneración**, sin cambiar de domicilio (Art. 35). Requisitos:
- informe de la UATH;
- que el servidor cumpla el perfil del nuevo puesto (Art. 36);
- la partida pasa a ser la del nuevo puesto.

Reúne lo que hoy son el «Traspaso» y la «Prestación de servicios».

**`traspaso_puesto`** (Art. 37)
- Es un acto sobre el **puesto**: el puesto, con su partida, cambia de unidad.
- Nace en Estructura y emite una acción por cada ocupante, porque cambia su unidad.
- El traspaso a otra entidad exige dictamen del Ministerio de Finanzas (si sube la masa salarial) y aprobación del Ministerio del Trabajo, y cierra el vínculo aquí.

**`intercambio_voluntario`** (Art. 39): entre servidores de instituciones distintas. Reemplaza al «Traslado administrativo» que hoy se registra como movimiento entre instituciones.

**`comision_*`** [TH N5]
- Es servir en **otra entidad del Estado**, así que exige la **institución de destino**.
- **Con remuneración**: servidor de carrera, **1 año** de servicio a la fecha de inicio, **hasta 2 años**. Si es para estudios o eventos, al volver debe servir un tiempo igual al de la comisión.
- **Sin remuneración**: servidor de carrera, 1 año de servicio, **6 años acumulados** en toda la carrera, nunca para puestos del nivel jerárquico superior.

**`licencia_sin_remuneracion`**: siempre con fechas y una causal con su tope (4.4) [TH 16]. Solo para permanentes [TH N9].

**`subrogacion`**
- Solo sobre un puesto **del nivel jerárquico superior** (grupo ocupacional NJS-*) cuyo titular está legalmente ausente.
- Se enlaza con la ausencia que la motiva: vacación, comisión o licencia.
- La ausencia de una jefatura se cubre **siempre** con subrogación o encargo; el sistema impide contratar un reemplazo para ella [TH 19].
- La subrogación del Prefecto por el Viceprefecto no es esta clase: va en el bloque de autoridades electas (9.14).

**`encargo`**: puesto **directivo vacante**. La fecha de fin es opcional: dura «hasta la designación del titular» (Art. 127).

**`sancion`**
- Causal: **amonestación escrita** [TH N13], **sanción pecuniaria** (multa ≤10 %) o **suspensión** sin remuneración (≤30 días, con fechas).
- La amonestación verbal no lleva acción.
- Solo la crea Disciplinario. Las sanciones de obreros van en su bloque (9.15).

### 4.3 Causales de cesación

PERM = permanente · PROV = provisional (incluido el de prueba) · LNR = libre nombramiento y remoción · OCAS = servicios ocasionales.

| Causal | Base | PERM | PROV | LNR | OCAS |
|---|---|---|---|---|---|
| Renuncia | LOSEP 47 a; Reg. 102; Reg. 146 c | ✓ | ✓ | ✓ | ✓ |
| Remoción [TH 8] | LOSEP 47 e; Reg. 105 | | ✓ (fin del supuesto b.1–b.4) | ✓ | |
| No superar el período de prueba | LOSEP 17 b.5 | | ✓ (de prueba) | | |
| Terminación por cumplimiento del plazo [TH 11] | Reg. 146 a | | | | ✓ |
| Terminación unilateral | Reg. 146 f | | | | ✓ ⚠ |
| Mutuo acuerdo | Reg. 146 b | | | | ✓ |
| Supresión del puesto (aplazada, [TH N16]) | LOSEP 47 c, 60 | ✓ | | | |
| Destitución | LOSEP 47 f, 48; Reg. 146 h | ✓ | ✓ | ✓ | ✓ |
| Jubilación | LOSEP 47 j | ✓ | ✓ | ✓ | ✓ |
| Retiro voluntario o compra de renuncia | LOSEP 47 i, k; Mandato 2 | ✓ | | | |
| Incapacidad absoluta y permanente | LOSEP 47 b; Reg. 146 d | ✓ | ✓ | ✓ | ✓ |
| Pérdida de los derechos de ciudadanía | LOSEP 47 d; Reg. 146 e | ✓ | ✓ | ✓ | ✓ |
| Fallecimiento | LOSEP 47 l; Reg. 146 i | ✓ | ✓ | ✓ | ✓ |
| Evaluación regular o insuficiente | Reg. 146 g | | | | ✓ |

Notas:
- ⚠ Una ocasional embarazada o en lactancia no se termina unilateralmente: la Corte Constitucional (sentencia 309-16-SEP-CC) condiciona el Art. 146 para protegerla. Lo mismo vale para los provisionales vulnerables (reforma de la LOSEP de junio de 2025). El sistema avisa cuando conste embarazo o lactancia [TH 11].
- **Dónde nace cada causal:**
  - destitución: **solo** desde Disciplinario;
  - supresión: **solo** desde Estructura;
  - fin del plazo de un ocasional: borrador automático, como ya ocurre con Servicios Profesionales [TH 11].
- Las causales de obreros, profesionales y autoridades están en 9.15, 9.10 y 9.14.

### 4.4 Licencias: causales, topes y dónde se registran

| Licencia | Causal | Tope | Base |
|---|---|---|---|
| Con remuneración | Enfermedad | 3 meses + 3 de rehabilitación | LOSEP 27 a |
| | Discapacidad, enfermedad catastrófica o rara, accidente grave | El tiempo que diga el certificado; no se descuenta de vacaciones | 27 b |
| | Maternidad | 12 semanas (+10 días si es parto múltiple) | 27 c |
| | Paternidad | 15 días (+5 por cesárea o parto múltiple; +8 si es prematuro; 25 días si nace con enfermedad degenerativa o discapacidad severa) | 27 d–e |
| | Fallecimiento de la madre | Lo que reste de la licencia de maternidad | 27 f |
| | Adopción | 30 días | 27 g |
| | Hijos hospitalizados o con patologías degenerativas | 25 días | 27 h |
| | Calamidad doméstica | Hasta 8 días (cónyuge, padres, hijos) o 3 (otros parientes) | 27 i |
| | Matrimonio o unión de hecho | 3 días | 27 j |
| Sin remuneración | Asuntos particulares | 15 días con permiso del jefe; hasta 60 al año con la autoridad | LOSEP 28 a |
| | Estudios de posgrado | Lo que dure el programa; exige 2 años de servicio | 28 b |
| | Servicio militar | Lo que dure | 28 c |
| | Reemplazo de un dignatario electo | Lo que dure | 28 d |
| | Candidatura a elección popular | Desde la inscripción hasta el día siguiente de la elección | 28 e |
| | Cuidado de hijos | Hasta 12 meses, dentro de los primeros 15 meses de vida | 28 f |

Dónde se registra cada una:
- **Con remuneración**: en Asistencia, como **licencia con su causa y su tope**, **sin acción de personal** [TH N12]. Sale de los «motivos» de la solicitud de vacaciones (9.4).
- **Sin remuneración**: acción de personal, solo para permanentes [TH N9].
- **Obreros**: sus licencias del Código del Trabajo (Arts. 42, 152 y 152.1) y las del contrato colectivo, en su bloque (9.15).
- **Autoridades electas**: licencia concedida por el Consejo, en su bloque (9.14).

### 4.5 Del catálogo actual al nuevo

| Hoy (tipo / subtipo) | Pasa a |
|---|---|
| `ingreso` de LOSEP con nombramiento | `ingreso` |
| `ingreso` de un ocasional | Registro del contrato (instrumento `registro_contrato`); su número AP queda en el histórico |
| `ingreso` de un obrero | Contrato de trabajo (instrumento `documento_ct`); su número AP queda en el histórico |
| `ingreso` de servicios profesionales | Contrato civil (instrumento `contrato_civil`) |
| `ingreso` de una autoridad electa | `inicio_periodo` (instrumento `acto_autoridad`) |
| `cambio_administrativo` / `traspaso`; `traspaso` (tipo antiguo); `prestacion_servicios` de LOSEP | `traslado` |
| `prestacion_servicios` de servicios profesionales | Adenda del contrato civil |
| `cambio_administrativo` / `traslado_administrativo`; `traslado` (tipo antiguo) | `intercambio_voluntario`, o «movimiento interinstitucional (histórico)» si los datos no permiten decidir. **Revisar cuántos hay en producción** |
| `cambio_administrativo` / `comision_con_remuneracion`; `comision_servicios` | `comision_con_remuneracion` |
| `cambio_administrativo` / `comision_sin_remuneracion`; `comision_sin_remuneracion` (tipo) | `comision_sin_remuneracion` |
| `licencia_sin_remuneracion` de un permanente | `licencia_sin_remuneracion`, causal «no indicada (histórico)» |
| `licencia_sin_remuneracion` de un obrero | Licencia sin remuneración del bloque de obreros |
| `licencia_sin_remuneracion` de una autoridad electa | `licencia_consejo` (instrumento `acto_autoridad`) |
| `incremento_remuneracion`, `cambio_denominacion` (obreros) | Incremento y cambio de ocupación del bloque de obreros |
| `regimen_disciplinario` / `sancion_disciplinaria` de LOSEP | `sancion`, con la causal tomada de la sanción enlazada |
| `regimen_disciplinario` / `sancion_disciplinaria` de un obrero | Sanción del bloque de obreros |
| `cesacion_funciones` / `renuncia`, `destitucion`, `jubilacion`, `incapacidad`; `destitucion` (tipo) | `cesacion` con esa causal |
| `cesacion_funciones` / `visto_bueno` | Terminación por visto bueno del bloque de obreros |
| `cesacion_funciones` / `contrato_finalizado` | Terminación del contrato civil |
| `subrogacion` | `subrogacion` o `encargo`, según `subrogaciones.tipo` |
| `egreso`, `cambio_regimen`, `cambio_puesto`, `novedad_contrato` | Salen de `movimientos_personal` y van a la bitácora del vínculo (8.5) |

Las acciones ya emitidas a obreros, profesionales, ocasionales y autoridades **conservan su número AP** en el historial. El cambio de instrumento vale para lo que se emita desde el despliegue.

---

## 5. Elegibilidad en la LOSEP

✓ = la ley lo permite y se habilita · ✗ = la ley lo excluye · ✗TH = la ley lo permite, pero TH decidió no habilitarlo · — = no aplica.

| Clase | PERM | PROV | LNR | OCAS |
|---|---|---|---|---|
| Ingreso | ✓ | ✓ (incluido el de prueba) | ✓ | Registro del contrato, sin acción [TH N7] |
| Nombramiento definitivo | — | ✓ (de prueba) | — | — |
| Reintegro | ✓ | ✓ (ascendido que vuelve) | — | — |
| Restitución | ✓ (con sentencia) | — | — | — |
| Ascenso | ✓ | ✗ | ✗ | ✗ |
| Traslado [TH 9] | ✓ | ✓ | ✓ | ✓ |
| Traspaso de puesto (arrastra al ocupante) | ✓ | ✓ | ✓ | ✓ |
| Intercambio voluntario | ✓ | ✗ | ✗ | ✗ |
| Comisión con remuneración | ✓ (carrera, 1 año) | ✗ | ✗ | ✗ |
| Comisión sin remuneración | ✓ (carrera, 1 año, no NJS) | ✗ | ✗ | ✗ |
| Licencia sin remuneración [TH N9] | ✓ | ✗TH | ✗TH | ✗TH |
| Ser subrogante o encargado | ✓ | ✓ | ✓ | Si el contrato lo prevé |
| Revisión de la clasificación | ✓ | ✓ | ✓ | ✓ |
| Sanción | ✓ | ✓ | ✓ | ✓ |
| Cesación | según 4.3 | | | |

Diferencias con lo que hay hoy:
- **Libre nombramiento** deja de tener «Prestación de servicios» y pasa a tener traslado y remoción [TH 8, 9].
- **Provisional, libre nombramiento y ocasional** dejan de tener «Prestación de servicios»: tienen traslado.
- **Obreros, profesionales y autoridades electas** salen de esta matriz: cada uno tiene su bloque (9.15, 9.10, 9.14).

---

## 6. Ciclo de vida, documento y permisos

El ciclo es el mismo para todos los instrumentos. Cambian la numeración, el documento y quién firma (8.1).

### 6.1 Estados

Los estados actuales siguen: `borrador → suscrita → registrada → notificada`, con `anulada` desde cualquiera. Se añaden dos situaciones **derivadas**, que no son estados nuevos:

- **Pendiente de vigencia**: registrada, pero con fecha «Rige a partir de» futura. El efecto todavía no se aplicó.
- **En curso / concluida**: solo para clases temporales (comisión, licencia, suspensión, subrogación, encargo). Se calcula con las fechas y con el reintegro.

### 6.2 Motor de efectos con fecha [TH 10]

- Al **registrar**:
  - si la fecha en que rige es hoy o ya pasó, el efecto se aplica en la misma transacción;
  - si es futura, la acción queda «pendiente de vigencia».
- Un comando diario (`sgth:acciones:aplicar-vigentes`) hace cuatro cosas:
  - aplica los efectos que vencen hoy;
  - cierra las ausencias cuya fecha de fin llegó, y deja un **reintegro en borrador** para que TH lo firme;
  - cierra los períodos de las autoridades electas que terminan (9.14);
  - avisa de lo que vence en 30 días: comisiones, licencias, contratos ocasionales y períodos de prueba.
- **Anular** revierte el efecto solo si ya se aplicó. Se sigue anulando de la última hacia atrás [TH 2026-09-29]. Se puede anular también una acción notificada [TH 23].
- **No se puede anular** una ausencia que tiene un reemplazo vigente [TH 18]. Para terminarla antes se usa el reintegro.

### 6.3 Quién hace qué [TH 22, 24]

Hoy todo va por roles (`admin-uath`, `asistente-uath`). Se crean permisos de Spatie, que la pantalla también consulta:

| Permiso | Para qué | Rol |
|---|---|---|
| `preparar-accion-personal` | crear y editar borradores | asistente-uath, admin-uath |
| `suscribir-accion-personal` | pasar a suscrita (sella firmantes y dictamen presupuestario) | admin-uath |
| `registrar-accion-personal` | pasar a registrada (numera y aplica efectos) | admin-uath |
| `notificar-accion-personal` | notificar | asistente-uath, admin-uath |
| `anular-accion-personal` | anular | admin-uath |

Reglas añadidas:
- **Nadie tramita actos sobre sí mismo** [TH 24]. No vale como guarda en la policy, por el `Gate::before` de admin-ti; va en el servicio.
- El titular solo ve sus actos **registrados, notificados o anulados con número**, nunca los borradores.

### 6.4 Notificación, posesión y plazo para presentarse

- **Notificar** (Reg. 22) [TH 26]:
  - el documento llega al **portal del servidor** y a su **correo institucional**;
  - el servidor deja un **acuse de recibo**;
  - si se le notifica en persona y se niega a recibirlo, se registra la **razón con un testigo** (nombre y cédula).
- **Posesión**: solo en ingreso, ascenso, nombramiento definitivo y encargo. Se registran la fecha y el lugar.
- **Plazo para presentarse** (Reg. 20; fase 6.4):
  - el nombramiento queda insubsistente si quien es nombrado no se presenta a trabajar en el **término de 3 días** desde el registro de la acción, o de hasta 5 días laborables si lo piden las circunstancias geográficas;
  - el contrato ocasional se termina si el contratado no se presenta en **24 horas** desde el registro del contrato;
  - el sistema avisa a TH, que lo anula. No anula solo.
  - La LOSEP da 15 días desde la notificación para posesionarse (Art. 16); el término del Reglamento es más corto y lo absorbe.

### 6.5 El documento de la acción de personal (formato del Ministerio)

Se mantiene el membrete del GAD y se ordena según el formulario oficial.

**Página 1**
1. N.º (`AP-AAAA-NNNN`), **fecha de emisión** (la de suscripción, no la de vigencia) y casillas Decreto / Acuerdo / Resolución con número y fecha del acto que la origina.
2. Datos del servidor y **«Rige a partir de»**. En las clases temporales, «hasta».
3. **Explicación**: la base legal que pone la clase (editable) más el texto de TH y la referencia (memorando o resolución).
4. **Rejilla de las 23 casillas**, con la de la clase marcada. «Otro: ___» lleva el nombre de la clase (sanción…).
5. **Situación actual / Situación propuesta**:
   - unidad, puesto, grupo, grado, lugar, remuneración y partida;
   - **más la modalidad del vínculo**;
   - en las temporales, «Período» en lugar de propuesta;
   - en comisiones e intercambios, «Institución de destino».
6. **Acta final del concurso**, número y fecha, si la acción viene de un concurso: un renglón más de la explicación.
7. Firmas selladas de la autoridad nominadora y de Talento Humano.

**Página 2**
- Bloque **«Registro y control»** con número y fecha de registro. Estaba al pie de la página 1, y con una explicación de nueve líneas la desbordaba: el documento salía en tres hojas (hallazgo T7 de la tercera prueba de flujo, 2026-11-30).
- Caución.
- «Reemplaza a / en el puesto de / quien cesó por / acción N.º», que se llena con el reemplazo o con el supuesto del provisional.
- **Posesión del cargo**: solo en las clases que la llevan.
- **Notificación**: «Recibí», o razón de negativa con un testigo.

Además:
- **Vista previa** en borrador y suscrita: PDF con la marca «BORRADOR» y sin número [TH 27].
- **Firma electrónica**: queda fuera de este diseño; el documento la admitiría después.

### 6.6 Firmantes [TH 20, 21, N14]

Se mantiene la derivación del organigrama [TH 2026-07-28], con estos ajustes:
- El titular se resuelve **en la fecha de suscripción**, no «hoy» (`FirmanteOrganigramaService::titularDe`), y se excluyen los reemplazos (hallazgo del 2026-10-05).
- **No hay delegación de firma.** Si falta un firmante porque el puesto está vacante, la suscripción **se bloquea**. Si el firmante está ausente y nadie lo subroga, **se espera** a que vuelva.
- Mientras el Viceprefecto subroga al Prefecto (9.14), él firma como autoridad nominadora, con «(S)».

---

## 7. Efectos sobre el vínculo

| Efecto | Qué cambia | Al anular | Clases |
|---|---|---|---|
| CREA_VINCULO | Crea el vínculo; ocupa la plaza (salvo los vínculos que no la ocupan); persona activa; la antigüedad **no** se reinicia (8.3) | Borra el vínculo (borrado lógico) y deja a la persona como estaba | ingreso, restitución; ingreso de obreros, profesionales y autoridades |
| CONVIERTE_NOMBRAMIENTO | Cambia el tipo de nombramiento del vínculo vigente (provisional de prueba → permanente) y fija la fecha de nombramiento | Vuelve al provisional | nombramiento definitivo |
| REUBICA | Cambia puesto, unidad, partida y, si corresponde, remuneración del vínculo. Valida plaza, igual remuneración (traslado) y que el puesto pertenezca a la unidad | Vuelve al origen congelado **revalidando la plaza** | traslado, ascenso; cambio de ocupación y de lugar de obreros |
| RESERVA_PUESTO | El puesto de origen del ascendido queda reservado: no cuenta como vacante para concurso ni puede suprimirse | Libera la reserva | ascenso |
| AUSENCIA | Ausencia entre fechas; habilita el reemplazo; bloquea vacaciones y permisos en ese período; avisa a Asistencia | Quita la ausencia. **Bloqueado** si hay un reemplazo vigente | comisiones, licencia sin remuneración, suspensión; licencias de obreros y autoridades |
| TERMINA_AUSENCIA | Fija la fecha real de fin de la ausencia; deja en borrador la salida del reemplazo | Reabre la ausencia | reintegro |
| MODIFICA_REMUNERACION | Escribe la nueva remuneración **en el vínculo**; nunca menor que la anterior | Restaura la anterior | revisión de clasificación; incremento de obreros |
| ACTO_SOBRE_PUESTO | Cambia el puesto (unidad, grupo, denominación o estado) y emite un acto por ocupante | Revierte el puesto y anula el lote | traspaso de puesto, revisión de clasificación |
| ECONÓMICO | Genera una **novedad de nómina**: diferencia de subrogación o encargo, multa, días sin sueldo, remuneraciones de una restitución | Anula la novedad | subrogación, encargo, sanción, licencia y comisión sin remuneración, restitución; subrogación del Viceprefecto; multa de obreros |
| FIRMA | El subrogante o encargado firma por el titular mientras dure | Termina la firma | subrogación, encargo, subrogación del Viceprefecto |
| CIERRA_VINCULO | Cierra el vínculo en la fecha en que rige; libera la plaza. Si no queda otro vínculo vigente: persona inactiva, sus subrogaciones cerradas y **desvinculación** abierta (9.9) | Reabre el vínculo **revalidando la plaza** y reactiva a la persona | cesación, intercambio (salida); terminación de obreros, profesionales y autoridades |
| DOCUMENTAL | Nada sobre el vínculo | — | amonestación escrita; amonestación de obreros |

---

## 8. Modelo de datos

### 8.1 `movimientos_personal`: el registro de actos

La tabla guarda **todos** los actos que cambian la situación de una persona. Lo que distingue un acto de otro es su **instrumento**:

| Instrumento | Régimen | Numeración | Documento | Firman |
|---|---|---|---|---|
| `accion_personal` | LOSEP con nombramiento, y ocasionales salvo el ingreso | `AP-AAAA-NNNN` | Formato del Ministerio (6.5) | Autoridad nominadora y Talento Humano |
| `registro_contrato` | Ingreso de ocasionales | Número del contrato | Ninguno: el contrato se firma aparte y aquí se registra | — |
| `documento_ct` | Obreros | Contrato y adendas: número del contrato. Hoja de registro interno: correlativo propio [Pendiente] | Contrato, adenda, registro interno, liquidación | Empleador y trabajador; el registro interno, Talento Humano |
| `contrato_civil` | Servicios profesionales | Número del contrato | Contrato, adenda, terminación | Las partes del contrato |
| `acto_autoridad` | Autoridades electas | Sin número; constancia opcional con número propio | El documento de origen (credencial, resolución del Consejo) | — |

Así hay un solo historial, un solo motor de efectos y una sola bandeja, filtrable por instrumento. El correlativo de acciones de personal solo cuenta acciones de personal.

**Columnas nuevas**

| Columna | Tipo | Para qué |
|---|---|---|
| `instrumento` | enum (los cinco de arriba) | Decide la numeración, el documento y quién firma |
| `clase` | enum string | La clase (4.2, 9.10, 9.14 o 9.15). Sustituye a `tipo_movimiento` y `subtipo_movimiento` |
| `causal` | string, validada por clase | Causal de cesación o terminación, licencia o sanción, o supuesto del provisional |
| `base_legal` | text | La pone la clase por defecto; TH la edita en borrador |
| `acto_tipo`, `acto_numero`, `acto_fecha` | enum (decreto, acuerdo, resolución, memorando, credencial CNE, acta de posesión, resolución del Consejo, oficio, sentencia) + string + date | Lo que origina el acto. Hoy solo existe `resolucion_numero`, sin fecha |
| `institucion_destino` | string | Comisiones e intercambio |
| `fecha_fin_real` | date | Fin efectivo de una ausencia (lo fija el reintegro). **No hizo falta** (fase 2.4): se deduce del reintegro emitido, y la ausencia registrada no se modifica |
| `movimiento_relacionado_id` | FK a sí misma | Reintegro → ausencia; nombramiento definitivo → ingreso; restitución → destitución; reemplazo → ausencia. Junta `movimiento_previo_id` y `cubre_movimiento_id` en un solo enlace con su rol. Existe desde la fase 2.4: lo usan el reintegro (→ ausencia) y la salida del reemplazo (→ reintegro) |
| `acta_concurso_numero`, `acta_concurso_fecha` | string + date | Ingreso y ascenso por concurso |
| `causa_judicial_numero`, `unidad_judicial`, `fecha_sentencia`, `fecha_ejecutoria` | string, string, date, date | Restitución [TH N15]; reintegro de obreros por despido ineficaz |
| `efecto_aplicado_en` | timestamp | Si es nulo y está registrada, el acto está pendiente de vigencia |
| `notificacion_medio`, `notificacion_testigo_nombre`, `notificacion_testigo_cedula`, `acuse_en`, `correo_enviado_en` | | Reg. 22 [TH 26] |
| `lote_id` | FK a `lotes_accion` | Actos en lote |
| `origen` | enum (manual, disciplinario, reclutamiento, subrogaciones, asistencia, estructura, automatico, portal) | Impide crear a mano las clases que tienen procedimiento previo |

**Retirar después de migrar**
- `tipo_movimiento` y `subtipo_movimiento`: se conservan unos meses, solo de lectura.
- `categoria`: siempre vale lo mismo.
- `codigo`: es texto libre que nadie usa.
- `documento_respaldo`: pasa a la tabla de adjuntos.

**Inmutabilidad**: desde que un acto está registrado no cambia **ningún** campo de contenido. Las notas posteriores van a una tabla de anotaciones, por ejemplo la impugnación del visto bueno.

### 8.2 `contratos_servidor` (el vínculo)

| Columna | Para qué |
|---|---|
| `causal_provisional` (b1–b5) | Por qué es provisional; decide cuándo se le remueve (Reg. 105.1) |
| `fin_periodo_prueba` | 3 meses en el ingreso por concurso y 6 en el ascenso (LOSEP); hasta 90 días en obreros (CT 15) |
| `puesto_reservado_id` | El puesto de origen del ascendido |
| `tipo_contrato_ct` | Obreros: indefinido, eventual, ocasional, de obra cierta, de temporada… (CT 11) |
| `contrato_colectivo_id` | Obreros amparados por el contrato colectivo vigente |
| `periodo_inicio`, `periodo_fin` | Autoridades electas: el período para el que fueron elegidas; `periodo_fin` cierra el vínculo solo |

### 8.3 `servidores`

- **`estado`** pasa a significar «tiene un vínculo vigente hoy». Lo mantiene el motor de efectos, y un comando nocturno lo concilia.
- **`fecha_ingreso_institucion`** deja de pisarse en cada ingreso.
- **Antigüedad** [TH 12, 13]: se calcula con la historia de vínculos.
  - Si un vínculo empieza el día siguiente al cierre del anterior, es servicio continuo y se conserva la fecha original.
  - Si hubo tiempo fuera, la antigüedad cuenta desde el reingreso.

  Es la que usan la comisión de servicios y las vacaciones de los obreros.
- `regimen_laboral` y `fecha_ingreso_institucion` dejan de ser editables en la ficha. Corregirlos queda reservado a un permiso de corrección auditada.

### 8.4 `puestos`

- `es_nivel_jerarquico_superior`: derivado del grupo ocupacional (los NJS-1 a NJS-10 ya existen). Lo usan la subrogación y la comisión sin remuneración.
- `es_jefe` ya existe: con él se impide contratar un reemplazo para una jefatura [TH 19].
- Historial de clasificación (grupo, denominación, unidad) con el acto o el lote que lo cambió.
- `plazas` nunca puede quedar por debajo de las ocupadas.
- Supresión aplazada [TH N16]: por ahora solo se impide borrar un puesto ocupado o con historia.

### 8.5 Tablas nuevas

| Tabla | Para qué |
|---|---|
| `eventos_vinculo` | Bitácora del expediente: novedad de contrato, reprogramación de plazo, carga inicial, correcciones. Saca la bitácora de `movimientos_personal` |
| `lotes_accion` | Actos en lote: revisión de clasificación, incremento de obreros, traspaso de puestos |
| `novedades_nomina` | Lo que la nómina debe aplicar en un mes: ingreso o salida a mitad de mes, diferencias, multas, días sin sueldo, remuneraciones de una restitución |
| `desvinculaciones` | Lista de pasos tras una cesación o terminación (9.9) |
| `adjuntos_accion` | Respaldos: renuncia firmada, sentencia, certificado, resolución, credencial |
| `contratos_colectivos` | El contrato colectivo vigente y sus cláusulas parametrizadas (9.15) |
| `faltas_reglamento_interno` | El catálogo de faltas y sanciones del reglamento interno de obreros (9.15) |
| `licencias` (en Asistencia) | Licencias con remuneración, con causa, tope y certificado, sin acción [TH N12] |

### 8.6 Migración del histórico

1. Agregar `instrumento`, `clase` y `causal` y llenarlos según la tabla 4.5 en una migración que **no borra nada**. Las acciones ya emitidas conservan su número AP.
2. Antes de correrla en producción: contar las filas de cada tipo antiguo y revisar a mano las de `traslado_administrativo`.
3. Pasar las filas de bitácora a `eventos_vinculo`.
4. Pasar los «motivos» de licencia de las solicitudes de vacaciones a `licencias`.
5. Calcular `efecto_aplicado_en` = `fecha_registro` en todo lo ya registrado.
6. Recalcular `servidores.estado` y dejar un informe de quién cambia de estado. Hoy hay cesados que aparecen como activos.
7. Ensayar en una copia de la base. Según la memoria del proyecto, los cambios de estado persistido se verifican con datos de prueba, no con la sesión real.

---

## 9. Integración con los demás módulos y bloques por régimen

### 9.1 Reclutamiento
- **Concurso → nombramiento provisional de prueba (b.5)** [TH N3]. El ingreso registra el **acta final del concurso**.
- **Ganador interno → `ascenso`**, no cesación + ingreso [TH N2].
- **Express**: según la modalidad prevista.
  - Provisional: ingreso con acción.
  - Ocasional: registro del contrato (9.11).
  - Obrero: contrato de trabajo (9.15).
  - Profesional: contrato civil (9.10).
- La persona no queda «activa» con puesto antes de que el ingreso se registre (`SolicitudCertificacionController.php:557-573`).
- Ficha médica obligatoria en todo ingreso con relación de dependencia; opcional en Servicios Profesionales [TH 25].

### 9.2 Período de prueba (nuevo)
- Pantalla en Expediente: personas en prueba, con su fecha de fin y los días restantes.
  - Provisionales de prueba: 3 meses.
  - Ascendidos: hasta 6 meses.
  - Obreros: hasta 90 días (CT 15).
- Al vencer, el sistema prepara en borrador:
  - el `nombramiento_definitivo`, también si no hubo evaluación (LOSEP 17 b.5);
  - si la evaluación (9.3) fue regular o insuficiente: la cesación por no superar la prueba, o el `reintegro` al puesto reservado en el caso del ascenso;
  - para obreros que no superan la prueba: la terminación por período de prueba.

### 9.3 Evaluación del desempeño
- Agregar la «evaluación del período de prueba», que alimenta 9.2.
- Quitar la inserción directa en `sumarios` (`EvaluacionService.php:69-76, 107-120`). Debe pasar por `DisciplinarioService` o ser una causal de terminación del ocasional (Reg. 146 g).

### 9.4 Asistencia: vacaciones, licencias, permisos, certificados y Sirha7
- **Vacaciones**: siguen como hoy, con su solicitud y sin acción de personal [TH N11].
  - **Por partes** (TH, 2026-10-20; oficio MDT-DJTE-2017-0878-OF; `ConteoDeVacaciones`): el regreso lo calcula el sistema —el primer día laborable después del fin, sin sábados, domingos ni feriados institucionales— y se descuenta desde el inicio hasta su víspera. Si la parte termina justo antes de un descanso, se cuentan esos días; los de antes del inicio, no. De martes a viernes son seis días; de lunes a jueves, cuatro; un viernes suelto, tres. Para la LOSEP y el Código del Trabajo. El formulario pregunta los días al backend, que conoce los feriados, y avisa que un día suelto conviene pedirlo como permiso con cargo a vacaciones (Reglamento de la LOSEP, Art. 32), que descuenta solo ese día. Lo ya registrado no cambia.
- **Licencias** [TH N12]:
  - **salen de los «motivos» de la solicitud de vacaciones** (maternidad, paternidad, matrimonio, calamidad, enfermedad, licencia sin goce, estudios, capacitación);
  - se registran como **licencias**, con su causa, su tope legal (4.4) y su certificado, **sin acción de personal**;
  - la licencia sin remuneración de un permanente es acción de personal (4.2), y la de un obrero va en su bloque;
  - la «capacitación» es comisión de servicios.
- Una licencia registrada:
  - bloquea vacaciones y permisos en su período;
  - se escribe en Sirha7 como ausencia justificada, igual que los certificados médicos.
- **Certificado médico de reposo largo**: se propone que genere en borrador una licencia por enfermedad, sin acción [Pendiente].
- Los períodos de vacaciones se generan solo para personas con vínculo vigente, lo que arregla el efecto del `estado` que nunca se apagaba.
- Al cesar se liquidan las vacaciones no gozadas (LOSEP 29; CT para obreros). Eso va a la desvinculación (9.9).

### 9.5 Subrogaciones y encargos
- Dos clases separadas, `subrogacion` y `encargo`.
- La subrogación valida que el puesto sea del **nivel jerárquico superior**. El encargo valida un puesto **directivo vacante** y admite que no tenga fecha de fin.
- Se enlaza con la ausencia del titular: vacación, comisión, licencia o cesación.
- Una jefatura ausente o vacante se cubre solo así: no admite reemplazo contratado [TH 19].
- La subrogación del Prefecto por el Viceprefecto **no** pasa por este módulo (9.14).
- La diferencia de remuneración va a `novedades_nomina`.
- Cuando el subrogante o el titular cesan, la subrogación se cierra sola.

### 9.6 Régimen disciplinario
- La sanción y la destitución salen del formulario manual: **solo** las crea Disciplinario, con su clase, su porcentaje o sus días, y las fechas de la suspensión.
- **Amonestación escrita** con acción de personal [TH N13]. La verbal queda solo en Disciplinario.
- **Anular la acción** devuelve la sanción a un estado coherente; hoy queda «resuelta» aunque la acción esté anulada.
- La **suspensión**:
  - es ausencia sin sueldo (bloquea la asistencia);
  - genera una novedad de nómina.
- **Obreros**: las faltas y sanciones salen del reglamento interno (9.15), sin acción de personal. Ya no hay suspensión [TH 2026-10-04, CT 44 i].
- La impugnación del visto bueno se guarda como anotación y no reescribe el acto registrado.

### 9.7 Estructura
- Si un puesto **ocupado** cambia de unidad, de grupo ocupacional (sueldo) o de denominación, el cambio se hace con un traspaso de puesto o una revisión de clasificación, que emiten un lote de actos. La edición directa se bloquea.
- **Supresión de puestos**: aplazada; no se prevé por ahora [TH N16]. Mientras tanto, `eliminarPuesto` queda solo para puestos sin ocupantes ni historia. Si algún día se necesita, se diseña según el Art. 60: informe técnico, protecciones, indemnización y una partida que no se recrea en 2 años.

### 9.8 Nómina
- **Financiero paga en su propio sistema** (decisión de TH, 2026-10-04, la de las multas). El SGTH le entrega cada mes las **novedades para nómina** (fase 7.3a).
- **El SGTH es informativo** (decisión de TH y Financiero, 2026-10-20): no calcula la nómina ni ningún rubro fuerte de ella; informa para los expedientes y las normas de contratación. La nómina del SGTH sobre el vínculo (fase 7.3c) se retiró, y las novedades dicen lo que pasó, sin montos.

### 9.9 Desvinculación (nuevo)
Al registrarse una cesación o terminación se abre una lista de pasos con responsable y estado:

1. Liquidación de vacaciones no gozadas y de haberes. En obreros, además, la liquidación del Código del Trabajo y el acta de finiquito (9.15).
2. Indemnización o bonificación, dentro de los topes del Mandato 2 (7 SBU por año, máximo 210) y, en obreros, del contrato colectivo.
3. Devolución de bienes: acta de Inventario TI.
4. Baja del usuario (`UsuarioService::desvincularServidor`).
5. Certificado laboral.
6. Declaración patrimonial de fin de gestión.
7. Marca de **prohibición de reingreso** si cobró indemnización (Mandato 2, art. 8).

### 9.10 Servicios Profesionales: contrato civil [TH N6]
Es un contrato civil sin relación de dependencia (Reg. 148): no es servidor ni recibe acciones de personal.
- **Instrumento** `contrato_civil`: el contrato, sus **adendas** (cambio de unidad, lo que hoy es «Prestación de servicios») y su **terminación**, sin número de acción.
- Se mantiene el borrador automático al vencer, ahora como «terminación del contrato». Sigue valiendo la regla del año calendario [TH 2026-07-27].
- Ficha médica opcional [TH 25]. No marca asistencia ni tiene vacaciones ni permisos (ya es así hoy).
- Puede cubrir la ausencia de un servidor como reemplazo [TH N10].

### 9.11 Servicios ocasionales
- **Ingreso sin acción de personal** [TH N7; LOSEP 18, Reg. 19]: instrumento `registro_contrato`, con número de contrato, plazo, puesto, partida y remuneración. Queda en el historial; no se imprime acción.
- La **prórroga del plazo** sigue como edición auditada, sin documento [TH 2026-08-14].
- Los demás actos llevan acción de personal: traslado, sanción, cesación. El **fin del plazo** prepara la cesación en borrador [TH 11].
- No tienen licencia sin remuneración [TH N9]. Pueden cubrir la ausencia de un servidor como reemplazo [TH N10].

### 9.12 Reporte SIITH / SUT
- Se configura por **clase**, no por tipo.
- Hoy solo reporta ingreso, traslado (antiguo) y cambio administrativo: faltan cesación, subrogación, licencias, sanciones e incrementos. Los obreros se reportan desde su bloque.
- Agregar la pantalla de exportación; hoy no existe.

### 9.13 Portal del servidor
- **«Mis documentos laborales»**:
  - acciones de personal, adendas y registros internos, ya registrados y notificados;
  - descarga del PDF y **acuse de recibo**;
  - el mismo aviso llega a su correo institucional [TH 26].
- **Solicitudes** que crean un borrador en la bandeja de TH:
  - renuncia (15 días de anticipación; si no se responde, se tiene por aceptada, Reg. 102);
  - licencia sin remuneración (permanentes);
  - jubilación.

### 9.14 Autoridades electas [TH 1–7]

**Por qué es un bloque aparte.** El Prefecto y el Viceprefecto son servidores públicos (Constitución, Art. 229): siguen en el expediente, en la nómina, en la declaración patrimonial y como firmantes. Pero ninguno de sus actos nace de una autoridad nominadora:

| Acto | Servidor LOSEP | Prefecto o Viceprefecto |
|---|---|---|
| Ingreso | Nombramiento registrado en acción de personal (Reg. Art. 19) | Elección, credencial del CNE y posesión, sin concurso (Constitución, Art. 228) |
| Firma | «La autoridad nominadora o su delegado» (Reg. Art. 21) | El Prefecto *es* la autoridad nominadora: firmaría su propio acto |
| Licencias | Las concede la UATH o la autoridad (LOSEP, Arts. 27–28) | Las concede el Consejo Provincial, hasta 60 días acumulados, prorrogables por enfermedad catastrófica o calamidad doméstica (COOTAD, Art. 47, literal s) |
| Reemplazo | Subrogación por orden escrita (LOSEP, Art. 126) | Por ley: el Viceprefecto subroga si la ausencia temporal pasa de 3 días y cobra la remuneración de la primera autoridad; si es definitiva, asume hasta terminar el período (COOTAD, Arts. 51 y 52.1) |
| Salida | Cesación del Art. 47 de la LOSEP | Fin del período, revocatoria del mandato (Constitución, Art. 105), remoción por el Consejo (COOTAD, Arts. 333–336), renuncia, fallecimiento |
| Carrera y disciplina | Sí | No (LOSEP, Art. 83; régimen del COOTAD) |

En la nómina solo hay estas dos dignidades [TH 7].

**Actos del bloque** (instrumento `acto_autoridad`, sin número de acción):

| Acto (clase) | Documento de origen | Efecto |
|---|---|---|
| Inicio del período (`inicio_periodo`) | Credencial del CNE, **obligatoria**; acta de posesión, **opcional** [TH 2]. Rige desde la posesión | CREA_VINCULO con `periodo_inicio` y `periodo_fin` fijados desde el inicio |
| Licencia concedida por el Consejo (`licencia_consejo`) | Resolución del Consejo Provincial [TH 3] | AUSENCIA; controla los 60 días acumulados |
| Vacaciones (`vacaciones_autoridad`) | Resolución del Consejo Provincial [TH 3] | AUSENCIA |
| Subrogación por ley (`subrogacion_ley`) | Oficio que comunica la ausencia, o resolución del Consejo [TH 6] | ECONÓMICO (el Viceprefecto cobra la remuneración del Prefecto) + FIRMA («(S)») mientras dure. Solo si la ausencia pasa de 3 días |
| Asunción por ausencia definitiva (`asuncion_definitiva`) | Resolución del Consejo | El Viceprefecto pasa a Prefecto hasta terminar el período |
| Fin del período (`fin_periodo`) [TH 1] | Ninguno: lo marca la fecha | CIERRA_VINCULO automático en `periodo_fin` |
| Revocatoria, remoción, renuncia, fallecimiento | Resultado del CNE, resolución del Consejo, renuncia aceptada, partida de defunción | CIERRA_VINCULO |

**Reglas propias**
- El período se cierra solo en su fecha [TH 1].
- La reelección abre un período nuevo el mismo día, sin cortar la antigüedad ni la nómina [TH 4].
- Los puestos de Prefecto y Viceprefecto no pasan por el control de plazas vacantes: el saliente y el entrante pueden coincidir el día del cambio.
- No pasan por la ficha médica ocupacional [TH 5]. No marcan asistencia ni reciben sanciones de la LOSEP.
- La constancia impresa es opcional y lleva su propia numeración [TH 6].
- Los actos del Prefecto sobre **otros** servidores siguen siendo acciones de personal: él las firma como autoridad nominadora.

**Pantalla**: una pestaña «Autoridades electas» en Expediente, con el período vigente de cada autoridad, sus actos y la subrogación en curso. Los actos aparecen también en la pestaña Laboral de la persona.

### 9.15 Obreros (Código del Trabajo) [TH 2026-10-09]

**Por qué es un bloque aparte.**
- La Constitución sujeta a los obreros del sector público al Código del Trabajo (Art. 229, inciso 3; Art. 326.16). La acción de personal es un instrumento del Reglamento a la LOSEP (Art. 21), y ninguna norma la exige para ellos.
- Las figuras de la LOSEP no existen para ellos:
  - no tienen traslado, traspaso, ascenso, subrogación ni encargo;
  - la comisión de servicios solo existe para becas (CT 42.27);
  - cambiarlos de ocupación sin su consentimiento equivale a despido intempestivo (CT 192).
- El Código del Trabajo tiene sus propios instrumentos: contrato, adenda, reglamento interno, visto bueno, liquidación y contrato colectivo.

**Documentos** (instrumento `documento_ct`)

| Documento | Para qué | Firman | Número |
|---|---|---|---|
| Contrato individual de trabajo | Ingreso: tipo de contrato, puesto, remuneración, jornada, período de prueba | El empleador y el trabajador [Pendiente: quién firma por el empleador] | Número de contrato |
| Adenda | Todo cambio de condiciones: ocupación, lugar, jornada, remuneración individual | Las mismas partes | «Adenda n.º k» del contrato |
| Hoja de registro interno [TH N8] | Acompaña a **cada** acto del bloque. Deja en el expediente la situación actual y la propuesta, la base legal y el documento de origen | Talento Humano | Correlativo propio, distinto del de acciones, por ejemplo `RI-AAAA-NNNN` [Pendiente: confirmar formato] |
| Liquidación y acta de finiquito | Terminación | Empleador y trabajador | — |

**Actos del bloque**

| Acto | Documentos | Efecto | Base |
|---|---|---|---|
| Ingreso | Contrato + registro interno | CREA_VINCULO; período de prueba de hasta 90 días, una sola vez | CT 11, 14, 15 |
| Cambio de ocupación [TH 15] | Adenda con consentimiento escrito + registro interno | REUBICA hacia otro puesto del catálogo de obreros; el salario puede subir, nunca bajar | CT 192 |
| Cambio de lugar o de jornada | Adenda + registro interno | REUBICA (unidad o lugar) | CT 192 |
| Incremento de remuneración [TH 14] | Individual: adenda + registro. Colectivo (tabla del Ministerio o contrato colectivo): un lote con un registro por trabajador | MODIFICA_REMUNERACION, sin disminución | CT 118; contrato colectivo |
| Licencia sin remuneración [TH N9] | Registro interno | AUSENCIA + ECONÓMICO | CT 152.1; contrato colectivo |
| Sanción | Resolución de Disciplinario + registro interno; aviso a Financiero en las multas | ECONÓMICO (multa ≤10 %) o DOCUMENTAL (amonestación). Nunca suspensión | CT 44, 64; reglamento interno |
| Visto bueno | Resolución del Inspector del Trabajo (ya en Disciplinario) | Lleva a la terminación | CT 172, 183 |
| Terminación | Causal + liquidación + acta de finiquito + registro interno | CIERRA_VINCULO + desvinculación | CT 169, 184–188, 216 |
| Reintegro por despido ineficaz | La providencia que lo ordena como medida cautelar, o la sentencia (con los datos judiciales de 8.1) + registro interno | Reabre el vínculo como restitución: el mismo contrato, sin cortar la antigüedad | CT 195.1–195.3 |

Las licencias con remuneración y los permisos del Código del Trabajo (Arts. 42 y 152) y las vacaciones (Art. 69, más lo que añada el contrato colectivo) siguen en Asistencia, sin documento del bloque.

**Causales de terminación**

| Causal | Base | Qué se paga |
|---|---|---|
| Renuncia (desahucio del trabajador) | CT 184–185 | Aviso de 15 días; bonificación del 25 % de la última remuneración por año de servicio |
| Acuerdo de partes | CT 169.2, 185 | La misma bonificación del 25 % por año |
| Conclusión de la obra, temporada o servicio | CT 169.3 | Liquidación ordinaria |
| No superar el período de prueba | CT 15 | Liquidación ordinaria |
| Visto bueno del empleador | CT 172, 183 | Liquidación ordinaria; nace en Disciplinario |
| Despido intempestivo | CT 188, 185; Mandato 4 | Indemnización del Art. 188 + bonificación del 185; tope de 300 SBU |
| Jubilación | CT 216; Mandato 2; contrato colectivo | Jubilación patronal con 25 años (los GAD la regulan por ordenanza, regla 2); bonificación dentro de los topes del Mandato 2 |
| Retiro voluntario o compra de renuncia | Mandato 2, art. 8 | Hasta 7 SBU por año, máximo 210; prohibición de reingreso |
| Muerte o incapacidad permanente | CT 169.5 | Liquidación a los herederos o al trabajador |
| Caso fortuito o fuerza mayor | CT 169.6 | Liquidación ordinaria |

**Contrato colectivo y reglamento interno** (TH confirmó que existen los dos)
- **Contrato colectivo vigente**. El sistema guarda:
  - su número, vigencia, fecha de registro y dictamen del Ministerio de Finanzas;
  - las cláusulas que cambian cálculos: días adicionales de vacaciones, licencias adicionales, bonificaciones por jubilación o renuncia e incrementos pactados.

  Esas cláusulas valen dentro de los límites de la ley:
  - el CT 224 prohíbe ciertas cláusulas;
  - el Mandato 2 fija los topes;
  - sin dictamen del Ministerio de Finanzas, el contrato se tiene por inexistente (Acuerdo MDT-2024-080, reformado por el MDT-2025-056).

  **[Pendiente: copia del contrato colectivo]**
- **Reglamento interno aprobado**: es el catálogo de faltas y su sanción (amonestación o multa con su porcentaje). Disciplinario solo ofrece a los obreros lo que está en ese catálogo, porque sin él la ley no permite multar (CT 44 a). **[Pendiente: copia del reglamento interno]**

**Reglas**
- Sin consentimiento escrito del trabajador no hay cambio de ocupación.
- La remuneración nunca baja.
- No hay suspensión como sanción.
- Ficha médica obligatoria al ingreso [TH 25].
- La antigüedad sigue la regla de 8.3. Es la que da los días adicionales de vacaciones (CT 69).
- Los puestos de obreros conservan su propio catálogo y sus plazas, como hoy.
- El aviso a Financiero por una multa (#344) se mantiene, con el registro interno como adjunto en lugar de la acción.

**Qué cambia respecto de hoy**
- Lo que hoy reciben los obreros como acción de personal pasa a este bloque: incremento, cambio de denominación, sanción, visto bueno y licencia sin remuneración. Lo ya emitido conserva su número AP en el historial.
- Los obreros salen de la matriz de elegibilidad de la LOSEP (sección 5).

**Pantalla**
- Desde el expediente de un obrero, «Nuevo documento laboral» ofrece solo los actos de este bloque.
- La bandeja muestra todos los actos, con filtro por instrumento.
- Una pantalla de configuración guarda el contrato colectivo vigente y el catálogo de faltas del reglamento interno.

---

## 10. Módulos: agregar, quitar, fusionar

| Acción | Qué | Por qué |
|---|---|---|
| Agregar | **Obreros (Código del Trabajo)** (9.15): contrato, adenda, registro interno, terminación con liquidación, contrato colectivo y reglamento interno | Su régimen no es la LOSEP [TH] |
| Agregar | **Autoridades electas** (9.14) | Su ingreso, licencias, subrogación y salida no son acciones de personal; hoy el Prefecto saliente no se puede desvincular [TH] |
| Agregar | **Contrato civil** de servicios profesionales (9.10) | No son servidores [TH N6] |
| Agregar | **Catálogo de actos** en el backend: endpoint del catálogo y de los actos disponibles para cada persona, con el motivo de los no disponibles | Una sola fuente de reglas; el frontend deja de copiarlas |
| Agregar | **Pantalla «Reglas de las acciones»**, de solo lectura | Que TH vea y valide la matriz sin leer código |
| Agregar | **Período de prueba** (9.2) | LOSEP 17 b.5 [TH N3], ascenso [TH N2], CT 15 |
| Agregar | **Restitución** con datos judiciales | [TH N15] |
| Agregar | **Ausencias y reintegros**, ampliando el panel actual | Todas las ausencias en un sitio: vencimientos, reintegros y reemplazos |
| Agregar | **Licencias** en Asistencia, fuera de las vacaciones | Con causa y tope, sin acción [TH N12] |
| Agregar | **Actos en lote** | Incremento de obreros, revisión de clasificación, traspaso de puestos |
| Agregar | **Desvinculación** (9.9) | Lo que pasa después de una cesación o terminación |
| Agregar | **Mis documentos laborales** y solicitudes en el portal, más el aviso al correo institucional | Notificación con constancia (Reg. 22) [TH 26] |
| Agregar | **Pantalla del reporte SIITH** | El endpoint existe y no se usa |
| Quitar | Tipos de bitácora y tipos antiguos como acciones | Se crean sin efecto; van a `eventos_vinculo` o a la migración |
| Quitar | Licencias como «motivos» de vacaciones | Están duplicadas y no tienen topes [TH N12] |
| Quitar | Sanción y destitución en el formulario manual | Saltan el sumario y el visto bueno |
| Quitar | Edición directa en Estructura de un puesto ocupado (unidad, grupo, denominación, borrado) | Cambia la situación del servidor sin acto |
| Quitar | Edición libre de `regimen_laboral` y `fecha_ingreso_institucion` en la ficha | Lo mismo |
| Quitar | Acción de personal en el ingreso de ocasionales | La ley no la exige [TH N7] |
| Fusionar | «Traspaso» + «Prestación de servicios» → **Traslado** (Art. 35) | Son la misma figura legal [TH N1, 9] |
| Separar | Encargo como clase propia | Hoy se guarda como subrogación |
| No hacer | Cambio administrativo temporal (Art. 38) | No se usa [TH N4] |
| Aplazar | Supresión de puestos | No se prevé [TH N16] |

---

## 11. Decisiones de Talento Humano

### 11.1 Respuestas del 9 de octubre

TH contestó el cuestionario (`docs/Preguntas_TH_Acciones_de_Personal.docx`) y, el mismo día, las aclaraciones por separado.

| Tema | Preguntas | Decisión |
|---|---|---|
| Autoridades electas | 1–7 | Bloque propio sin acción. El período se cierra solo. Credencial del CNE obligatoria y acta de posesión opcional. Licencias y vacaciones por resolución del Consejo. Reelección sin corte. Sin ficha médica. Subrogación del Viceprefecto registrada, con constancia opcional. No hay otras dignidades |
| Libre nombramiento | 8, 9 | Remoción; la prestación de servicios pasa a traslado |
| Cesación | 10, 11 | El efecto se aplica en la fecha en que rige; borrador automático al vencer un ocasional |
| Antigüedad | 12, 13 | Continua si no hay hueco; con hueco, desde el reingreso |
| Obreros | 14, 15, N8 | Incremento con monto, en lote y sin disminución. Cambio de ocupación con consentimiento y adenda. Hoja de registro interno además de la adenda. Bloque propio. Hay contrato colectivo y reglamento interno aprobado |
| Licencias y ausencias | 16–19, N9, N10, N12 | Licencia sin remuneración con fechas y topes, solo permanentes. Reintegro. No se anula con reemplazo vigente. Jefaturas solo por subrogación o encargo. Reemplazos solo ocasionales o profesionales. Licencias con remuneración sin acción, fuera de las vacaciones |
| Firmas y trámite | 20–24, 26, 27, N14 | Sin firmante se bloquea; si nadie subroga, se espera; sin delegados. Asistente prepara y notifica; Director suscribe, registra y anula. Se puede anular una acción notificada. Nadie tramita sobre sí mismo. Notificación por portal y correo institucional. Vista previa |
| Ficha médica | 25 | Obligatoria con relación de dependencia; opcional en Servicios Profesionales |
| Nombres y figuras | N1, N2, N3, N4, N5 | Nombres legales. Ascenso con prueba. Concurso → provisional de prueba. Sin cambio administrativo temporal. Comisiones con la regla legal |
| Modalidades | N6, N7 | Servicios Profesionales fuera de las acciones. Ocasional sin acción en el ingreso |
| Vacaciones y sanciones | N11, N13 | Vacaciones sin acción. Amonestación escrita con acción |
| Casos especiales | N15, N16 | Restitución con datos judiciales. Sin supresiones por ahora |

### 11.2 Pendientes

| Pendiente | Bloquea |
|---|---|
| Copia del **contrato colectivo** vigente | Fase 4.6 (sus cláusulas en vacaciones, licencias, jubilación e indemnizaciones) |
| Copia del **reglamento interno** de obreros | Fase 4.4 (catálogo de faltas y multas) |
| Quién firma contratos y adendas **por el empleador** (¿el Prefecto o un delegado por resolución?) | Fase 4.3 |
| Formato y numeración de la **hoja de registro interno** (`RI-AAAA-NNNN` propuesto) | Fase 4.3 |
| Si un **certificado médico de reposo largo** genera solo una licencia por enfermedad, y desde cuántos días | Fase 5.1 |
| Si se registra el **despido intempestivo** como causal (cuando ocurre o lo ordena un juez) | Fase 4.5 |

---

## 12. Plan por fases

Cada fase se puede desplegar sola. Los PRs van **en serie**, cada uno verde en CI y probado en el navegador antes del siguiente: en este proyecto, juntar PRs probados por separado ya rompió una prueba que ninguno rompía solo.

**Fase 0 — Decisiones de TH.** Cerrada el 9 de octubre (11.1). Quedan los pendientes de 11.2.

**Fase 1 — Cimientos** (solo cambian nombres en pantalla, ya aprobados por TH)
1. Catálogo servido por el backend y API por clase: enums `ClaseAccionPersonal` y `FamiliaAccionPersonal`; columna `clase` con su migración de datos; endpoint del catálogo; la creación pide `clase` y `causal`; el frontend consume el catálogo y se borra su copia de reglas. La clase convive con el par tipo/subtipo, que sigue mandando sobre cómo opera cada acción: la elegibilidad se delega en él y la traducción entre los dos vive en `ClaseAccionPersonal`.
   - `causal` no tiene columna todavía: hoy es el subtipo de la cesación. La tendrá cuando lleguen causales que no son subtipos (fase 2.1).
   - `instrumento` llegó con el primer instrumento distinto de la acción de personal: el registro del contrato (fase 2.7).
2. Bitácora fuera de `movimientos_personal` (`eventos_vinculo`); la API solo acepta clases creables a mano.
   - Pasan la novedad de contrato (ahora «contrato registrado sin acción», que cubre la carga inicial y el alta directa), las constancias de una subrogación terminada o cancelada antes, y los tipos `cambio_puesto`, `cambio_regimen` y `egreso`, que salen del catálogo. El expediente las muestra como «Novedades del vínculo», aparte de las acciones.
   - La reprogramación del plazo se queda en el registro de auditoría, de donde ya la lee la pantalla. Las correcciones llegan con las anotaciones del punto 4.
   - La API dejó de aceptar clases no creables a mano en la fase 1.1.
3. Permisos de Spatie y gates en la pantalla; el titular no ve borradores; nadie tramita sobre sí mismo.
   - Los cinco permisos de 6.3 se reparten por migración, como los demás, para no pisar los ajustes hechos desde Usuarios. Cada ruta pide el suyo; la de transición, el del paso concreto.
   - La regla de no tramitar lo propio está en los servicios (crear, editar, transicionar y registrar una subrogación), así que el `Gate::before` de admin-ti no se la salta. No aplica sin usuario autenticado (comandos).
   - El titular ve sus acciones registradas, notificadas y anuladas con número, también si trabaja en Talento Humano: en su expediente, en el detalle (un borrador responde 404) y en la bandeja.
   - Cada acción trae `transiciones_permitidas` y `puede_editar` para quien la mira, y la pantalla dibuja los botones con eso. La copia del grafo que tenía el frontend se borró.
4. Inmutabilidad completa tras registrar; anotaciones en lugar de reescrituras.
   - El candado del modelo pasa de una lista de campos prohibidos a una de permitidos: de una acción registrada o notificada solo cambia el estado, con los datos de ese paso (quién notificó y cuándo; el motivo de anulación). Una anulada no cambia nada más.
   - Tabla `anotaciones_accion_personal` (impugnación del visto bueno y nota de Talento Humano), que tampoco se edita. Anotar pide `preparar-accion-personal`, no vale sobre lo propio ni sobre un borrador.
   - La impugnación del visto bueno deja una anotación en vez de añadir texto a la explicación. Las que ya existían se copian desde `vistos_buenos`; el texto ya añadido no se toca, porque si la acción se registró después es parte del acto.
   - Las anotaciones se ven en el cajón de la acción y no salen en el documento.
5. Estado de la persona derivado del vínculo; `fecha_ingreso_institucion` no se pisa; antigüedad calculada con la regla de 8.3.
   - `estado`, puesto y unidad salen juntos del contrato vigente cada vez que uno nace, se cierra o se reabre. Hasta aquí una cesación dejaba al servidor activo y con puesto.
   - La antigüedad la calcula `Servidor::inicioDelServicioContinuo()`: conserva la fecha si el vínculo nuevo empieza a más tardar el día siguiente al cierre del anterior, cuenta desde el reingreso si hubo tiempo fuera, y respeta la fecha declarada en la carga inicial si la cadena llega sin cortes al primer vínculo.
   - `sgth:servidores:conciliar-estado` corrige lo que quedó antes (8.6 punto 6): con `--simular` informa sin guardar; con `--responsable` aplica y deja la bitácora.
   - En la ficha, `regimen_laboral` ya no se edita y `fecha_ingreso_institucion` pide `corregir-datos-laborales` (admin-uath). Lo que depende de la fecha en que rige la acción queda para el motor de efectos (punto 6).
6. Motor de efectos con fecha y comando diario.
   - Columna `efecto_aplicado_en` (lo ya registrado se rellenó con su fecha de registro). Registrada y sin efecto es «pendiente de vigencia».
   - Al registrar se valida lo que el efecto va a necesitar; si rige hoy o antes se aplica en la misma transacción, y si rige más tarde lo aplica `sgth:acciones:aplicar-vigentes` (00:30) el día en que rige. Lo que falla queda pendiente con su motivo.
   - El «ascenso»: el ingreso se admite si la cesación del puesto actual ya está registrada para ese día o antes, y el comando aplica los cierres antes que los ingresos.
   - Un ingreso pendiente cuenta como plaza ocupada.
   - Anular revierte solo lo que ya surtió efecto; el orden «de la última hacia atrás» cuenta también las pendientes.
   - Los avisos de lo que vence en 30 días salen, por ahora, en la salida del comando. El reintegro en borrador llegó en la fase 2.4; el cierre de los períodos de las autoridades electas llega con su clase.

**Fase 2 — Completar la LOSEP**
1. Cesación con las causales de 4.3 (incluida la remoción), cascadas (plaza, subrogaciones, reemplazos) y borrador automático del ocasional vencido.
   - Nueve causales nuevas con su base legal y su elegibilidad de 4.3; la supresión sigue aplazada [TH N16]. «Incapacidad» pasa a «Incapacidad absoluta y permanente». El «período de prueba no superado» vale para todo provisional hasta que el vínculo diga su supuesto (fase 3.2).
   - La destitución y el visto bueno ya no se eligen en el formulario: solo los crea Disciplinario.
   - Embarazo o lactancia: se lee solo el sí o no de la ficha de salud ocupacional. La terminación unilateral se bloquea al crearla y al registrarla; el fin del plazo se avisa (en la observación del borrador y en el detalle).
   - `sgth:contratos:detectar-vencidos` prepara también la «Terminación por cumplimiento del plazo» del ocasional vencido.
   - Al surtir efecto la cesación: la plaza se libera sola; las subrogaciones del cesado (subrogante o titular) terminan con su constancia, o se cancelan si no habían empezado; el reemplazo que cubría una ausencia suya queda anotado en su bitácora y en la salida de `sgth:acciones:aplicar-vigentes` hasta que TH decida.
2. Licencia sin remuneración con causal, fechas y topes, solo para permanentes.
   - Las seis causales de LOSEP Art. 28 como subtipos de la licencia, obligatorias en el formulario y solo para permanentes [TH N9]. Las ya registradas quedan sin causal: «No indicada (histórico)».
   - Transitoria «Según su régimen (Código del Trabajo o Consejo)» para obreros y autoridades electas, sin los topes de la LOSEP, hasta que lleguen sus bloques (decisión del 2026-10-10).
   - Siempre con fechas, al crear y al corregir el borrador; un día basta. Así sale en «Ausencias y reemplazos».
   - Topes: asuntos particulares, 60 días por año calendario sumando los de esa causal no anulados; estudios de posgrado, 2 años de servicio a la fecha de inicio; cuidado de hijos, hasta 12 meses y dentro de los 15 primeros de vida de un hijo de Cargas familiares.
   - Fuera: el bloqueo de vacaciones y permisos durante una ausencia (también de las comisiones) y la novedad de nómina.
3. Comisiones con la regla legal y la institución de destino.
   - Con remuneración (LOSEP 30): 1 año de servicio a la fecha de inicio y hasta 2 años; la marca «para estudios o eventos» deja en el documento la obligación de servir al volver un tiempo igual.
   - Sin remuneración (LOSEP 31): 1 año de servicio, hasta 6 años sumados en la carrera (con las del tipo plano de antes, sin las anuladas) y nunca para un puesto NJS (`GrupoOcupacional::esNivelJerarquicoSuperior`, por el código del grado).
   - `institucion_destino` obligatoria en las dos comisiones y en el intercambio voluntario; las registradas antes la tienen en su explicación.
   - El documento imprime la institución, el período de las ausencias y la obligación de volver.
4. Reintegro y fin anticipado, con la salida del reemplazo; no se anula una ausencia con reemplazo vigente.
   - Clase y tipo `reintegro`, con número AP, enlazado a la ausencia que cierra (`movimiento_relacionado_id`). Nace solo de la ausencia: el botón «Reintegrar» de «Ausencias y reemplazos» y el comando diario; no del formulario, porque sin ella no sabe qué cerrar. En borrador no se corrige: se anula y se prepara otro.
   - Es de quien puede tener una ausencia: los permanentes y, por la licencia «según su régimen», obreros y autoridades electas (se deduce de las causales). El del provisional ascendido que vuelve llega con el ascenso (3.3).
   - Valida que la ausencia esté registrada y sin otro reintegro no anulado, y que el regreso caiga después del inicio y a más tardar el día siguiente al fin.
   - La ausencia termina la víspera del regreso en cuanto el reintegro se emite (`finEfectivo()`): deja de verse en «Ausencias y reemplazos» y junto al contrato, deja de avisar como vencimiento y limita el plazo de un reemplazo nuevo. La ausencia no se toca.
   - Al surtir efecto, quien cubría la ausencia recibe su cesación en borrador con fecha de la víspera [TH 18]: «Terminación por cumplimiento del plazo» si es ocasional, «Contrato finalizado» si es profesional; no se prepara si ya tiene una cesación en curso. Anular el reintegro anula esa salida mientras no se haya registrado; si ya se registró, hay que anularla antes.
   - Una ausencia con reemplazo vigente, con un ingreso de reemplazo en trámite o con su reintegro no se anula: el sistema remite al reintegro [TH 18].
   - `sgth:acciones:aplicar-vigentes` prepara en borrador el reintegro de las ausencias que terminaron en los últimos 30 días sin tenerlo, con regreso al día siguiente del fin, si el servidor sigue vinculado. Las de antes no: terminaron sin reintegro porque no existía.
   - El documento dice qué ausencia termina y cuál fue su último día, y la situación propuesta es el mismo puesto.
5. Sanción solo desde Disciplinario, con sus datos; amonestación escrita con acción; anular ↔ sanción.
   - La clase `sancion` sale del formulario: solo la crea el sumario. Los borradores hechos a mano se anulan, no se corrigen.
   - Tres causales con su base legal (LOSEP 43 b, c y d): amonestación escrita, sanción pecuniaria administrativa y suspensión temporal sin goce de remuneración. La suspensión lleva su período en la acción. «Sanción disciplinaria» a secas queda para el histórico; las ya emitidas desde un sumario toman la causal de su sanción, y las hechas a mano se enseñan como «No indicada (histórico)».
   - La amonestación escrita lleva acción [TH N13], sin efecto sobre el vínculo ni aviso a Financiero. La verbal no. Al obrero solo le llega la multa con acción; su amonestación, sin acción hasta su bloque (4.4).
   - Anular la acción de una sanción, o la cesación de una destitución, deja la sanción sin efecto (cuándo, por qué y quién; no se borra) y devuelve el sumario resuelto a «Con informe» para dictar la correcta. Apelado o cerrado no se mueve. Se anula solo desde la acción. El sumario admite una sanción vigente a la vez y enseña las que quedaron sin efecto.
   - Fuera: el bloqueo de asistencia y la novedad de nómina de la suspensión (fases 5 y 7), y el visto bueno ↔ su cesación (bloque de obreros).
6. Restitución con datos judiciales.
   - Clase y tipo `restitucion` (familia Ingreso, número AP): crea el vínculo como el ingreso, desde el formulario, para quien no tiene vínculo. Deja sin efecto la cesación que cerró su último vínculo, que tiene que haber sido un nombramiento permanente; se toma sola (`movimiento_relacionado_id`).
   - Columnas de 8.1: `causa_judicial_numero`, `unidad_judicial`, `fecha_sentencia`, `fecha_ejecutoria` y `remuneraciones_dejadas_de_percibir`, obligatorias [TH N15]. La ejecutoría no es futura ni anterior a la sentencia, la sentencia es posterior al cese, y la restitución rige desde la ejecutoría.
   - Vuelve al mismo puesto con el mismo nombramiento; el número y la partida se copian del que tenía, y la remuneración es la de la escala. Se revisan al aprobarla, como en el ingreso.
   - La antigüedad no se corta: `inicioDelServicioContinuo()` salta el hueco cuando el vínculo nuevo nace de una restitución.
   - Si el puesto lo ocupa un provisional (17 b.1), se le prepara la remoción en borrador con fecha de la víspera, y hay que registrarla antes. Si lo ocupa un permanente, no cabe.
   - Al surtir efecto, la sanción de la destitución queda sin efecto por sentencia (`sin_efecto_por_movimiento_id`); el sumario no se mueve. Anular la restitución borra el vínculo, devuelve la sanción y anula la remoción que siga en borrador.
   - Fuera: el pago de las remuneraciones (novedad de nómina, fase 7) y los períodos de vacaciones del tiempo fuera.
7. Ocasionales: ingreso como registro del contrato, sin acción.
   - Columna `instrumento` (enum `InstrumentoActo`) con `accion_personal` y `registro_contrato`; los de obreros, profesionales y autoridades llegan con sus bloques. Todo lo existente quedó como acción, y los borradores de ingreso de ocasionales pasaron a registro.
   - Se decide sola en `MovimientoPersonalService::registrar()` —por donde entran el formulario, el reemplazo y Reclutamiento— y se recalcula al cambiar el nombramiento del borrador. El de Servicios Profesionales siguió como acción hasta 4.2.
   - Mismo ciclo y mismos permisos. Al suscribirlo no se sellan firmantes (se sigue pidiendo la ficha médica), no se notifica y no tiene PDF.
   - Su número es el del contrato, no el correlativo AP. El índice único pasó a ser por instrumento y `codigo_registro` admite 100 caracteres. Al registrarlo pide el plazo, la partida (la suya o la del puesto) y un número que no esté ya registrado.
   - Los demás actos del ocasional siguen siendo acciones de personal. La bandeja filtra por instrumento, y el formulario cambia los firmantes por el aviso del registro.

**Fase 3 — Movilidad y carrera**
1. Traslado (Art. 35) unificado, con validaciones; jefaturas sin reemplazo contratado.
   - Una sola regla (`TrasladoService`) para las dos formas en que se guarda —«Traspaso» en permanentes y «Prestación de servicios» en los demás—, sin migrar datos. A quién se aplica lo dice `ClaseAccionPersonal::pideInformeUathPara()`: los nombramientos de la LOSEP. Servicios Profesionales conservó su prestación de servicios sin estas reglas hasta 4.2, que la volvió adenda.
   - Al preparar, al corregir y al registrar: puesto de destino activo, distinto del que ocupa, de la unidad indicada y con igual remuneración (la del vínculo frente a la escala del puesto; sin grupo ocupacional no se registra). Al preparar y al corregir, el informe técnico de la UATH (`informe_uath_numero`), donde consta el perfil (Art. 36); lo suscrito antes del campo se registra sin él.
   - Al surtir efecto el vínculo toma también la partida elegida en la acción. Anular vuelve al puesto de origen solo si allí hay plaza, y devuelve la partida.
   - Jefaturas [TH 19]: el ingreso de reemplazo y el contrato que cubren la ausencia de un puesto `es_jefe` se rechazan; se cubre con subrogación o encargo. El panel de ausencias las marca y el formulario no las ofrece.
2. Período de prueba + nombramiento definitivo; el concurso entra con provisional de prueba; acta del concurso.
   - El vínculo provisional dice su supuesto (enum `SupuestoProvisional`, columna `supuesto_provisional`): suspendido o destituido (b.1), puesto vacante (b.3), nivel jerárquico superior (b.4) o de prueba (b.5). La licencia (b.2) no se ofrece [TH N10]. Todo ingreso provisional lo pide al suscribir, cuando el borrador aún se corrige. El b.4 exige un puesto de ese nivel, y el de prueba el acta final del concurso (número y fecha), que sale en el PDF. Lo suscrito antes del campo se registra sin él, y los provisionales de antes quedan sin supuesto.
   - Reclutamiento: el ganador del concurso formal entra con provisional de prueba y no con permanente. Se sigue la norma, no la respuesta N3.
   - El período dura 3 meses desde el inicio del vínculo (`ContratoServidor::finDelPeriodoDePrueba()`). La pestaña «Períodos de prueba» de Acciones de Personal muestra a quien está en prueba, con su fin, los días que le quedan y su definitivo.
   - Nueva clase `nombramiento_definitivo` (tipo propio, CONVIERTE_NOMBRAMIENTO). No se crea desde el formulario. El comando diario la prepara en borrador al terminar la prueba, también si no hubo evaluación. Rige desde el día siguiente al fin y también se puede preparar desde la pestaña. Al surtir efecto, el vínculo pasa a permanente sin supuesto; anularla lo devuelve a prueba.
   - Causales [4.3]: «no superar el período de prueba» queda solo para el de prueba, y la remoción para los demás provisionales; los de antes conservan ambas. Si TH juzga que la persona no superó la prueba, anula el borrador del definitivo y registra la cesación. La evaluación del período de prueba (9.3) y las pruebas del ascendido (3.3) y del obrero (fase 4) siguen pendientes.
3. Ascenso con prueba de 6 meses y reserva del puesto.
   - Tipo y clase `ascenso` (familia Cambio administrativo; asciende = reubica, cambia la remuneración y el nombramiento, y reserva). Es de los permanentes y se prepara desde el formulario y desde Reclutamiento. Al preparar, al corregir y al registrar se comprueba que el puesto ganado esté activo, sea de la unidad indicada y de una escala superior: se compara la RMU del grupo ocupacional de los dos puestos y, sin grupo, no se registra. Se comprueba también que el servidor no haya cumplido 65 años a la fecha en que rige (Art. 81). Al suscribir pide el acta final del concurso (Art. 68), como el ingreso de prueba.
   - Al surtir efecto, en el mismo vínculo cambian puesto, unidad, partida (la del puesto ganado si la acción no trae otra) y remuneración: la de la escala ganada, o la suya si ya cobraba más (transitoria tercera). El vínculo pasa a provisional con supuesto «ascenso» (seis meses desde que rige). `puesto_reservado_id` guarda el puesto que deja y `movimiento_ascenso_id` el ascenso. Anularlo devuelve todo a lo de antes.
   - Reserva: `ContratoServidor::scopeQueOcupanPlazaDe()` cuenta al ascendido también en el puesto reservado. Lo usan el control de vacante, `Puesto::plazasOcupadas()` y la plantilla de Estructura, y los ascensos registrados que esperan su fecha ya ocupan su plaza. Los ocasionales no consumen plaza, así que se pueden contratar ahí como siempre; el ascenso no es una ausencia con reemplazo.
   - Fin de la prueba: la pestaña «Períodos de prueba» lista también a los ascendidos, con el puesto reservado. A los seis meses el comando o la pestaña preparan el definitivo, que libera la reserva; anularlo la recupera si nadie ocupó el puesto. Si no la supera, la pestaña prepara el reintegro (`ReintegroService::prepararDelAscenso`), con la fecha dentro de la prueba y el número del informe de la evaluación. Ese reintegro sí toca el vínculo: vuelve al puesto, la remuneración, la partida y el nombramiento de antes; anularlo lo devuelve al puesto ganado si sigue libre. Con uno en trámite no hay el otro, y el ascenso no se anula con ninguno de los dos pendiente.
   - Causales: al ascendido en prueba no le valen ni la remoción ni «no superar el período de prueba»: vuelve con el reintegro.
   - Reclutamiento: el ganador interno de un concurso formal, permanente y a un puesto de escala superior, recibe el ascenso en borrador. Los demás siguen con cesación más ingreso de prueba.
   - El ascenso y su reintegro ponen al día la copia del nombramiento en el servidor, que el expediente filtra y exporta, como ya lo hace el definitivo desde su arreglo en la 3.2.

**Fase 4 — Bloques por régimen**
1. Autoridades electas (9.14). Partida en dos PRs: 4.1, el período, y 4.1b, las ausencias y la subrogación por ley.
   - Instrumento `acto_autoridad`, con numeración propia `AU-AAAA-NNNN` [TH 6], sin firmantes, sin notificación y sin el documento del Ministerio (`InstrumentoActo::para`). Todo acto de quien tiene elección popular vigente es acto de autoridad, incluida la licencia «según su régimen». Lo ya registrado conserva su número AP. La constancia impresa queda para la 4.1b.
   - Tipo y clase `inicio_periodo` (crea el vínculo; familia Ingreso). Pide la credencial del CNE (número y fecha) y la fecha de fin del período; el acta de posesión es opcional [TH 2]. Rige desde la posesión, dura hasta cuatro años, el número del vínculo es el de la credencial y la remuneración, la de la escala del puesto. No lleva ficha médica ni marcación [TH 5]. Al ingreso ya no se le propone la elección popular.
   - La elección popular deja de ocupar plaza (`TipoNombramiento::ocupaPlaza`): el saliente y el entrante coinciden el día del cambio.
   - Reelección [TH 4]: el inicio nuevo se admite sobre el vínculo vigente si este termina antes; el registro, o el comando, cierra primero el período anterior, y la antigüedad sigue continua. Lo que se aplica antes de registrar un acto llega hasta su fecha, no hasta hoy, porque lo posterior puede depender de él.
   - Cese: causales propias en Cesación (revocatoria del mandato, Constitución Art. 105; remoción por el Consejo, COOTAD 333–336), más la renuncia y el fallecimiento, todas con documento de origen en «Número de resolución». El «fin del período» lo registra solo el comando diario al día siguiente de terminar [TH 1], con la fecha en que terminó.
   - Pestaña «Autoridades electas» en Acciones de Personal: el período, los días que le quedan, el acto de inicio, el cese en curso o la reelección, y «Fijar el fin del período» para la autoridad que no lo tiene. Esto último queda en la bitácora del vínculo (`fin_del_periodo_fijado`), sin acto.
   - **4.1b.** Licencia del Consejo (`licencia_consejo`, COOTAD 47 s): clase propia, solo de las autoridades, que reemplaza para ellas a la «según su régimen» (esta sigue para los obreros). Lleva `con_remuneracion`, como diga la resolución, y tiene un tope de 60 días acumulados por año calendario; la `prorroga_causa` (enfermedad catastrófica o calamidad doméstica) deja pasar el tope. Es ausencia temporal: sale en «Ausencias y reemplazos» y admite reintegro.
   - **4.1b.** Las vacaciones siguen en Asistencia, como las de todos [TH N11].
   - **4.1b.** Subrogación por ley del Viceprefecto (COOTAD 51): usa la misma fila de `subrogaciones`, así que firma «(S)» sin cambiar el firmante. Su acto es de autoridad (`SubrogacionService` toma el instrumento del nombramiento del subrogante) y conserva el dictamen presupuestario y la 510512. Al registrarse una licencia del Consejo del Prefecto de más de 3 días, se prepara sola en borrador, enlazada a la licencia; para las demás ausencias se registra a mano desde la pestaña. Anular la licencia anula la subrogación que sigue en trámite.
   - **4.1b.** Asunción definitiva (`asuncion_definitiva`, COOTAD 51): al registrarse el cese anticipado del Prefecto (no el fin del período), se prepara en borrador la del Viceprefecto, al día siguiente. Su vínculo pasa al puesto del Prefecto, con esa remuneración, hasta el mismo fin del período; anularla lo devuelve. El cese no se anula mientras la asunción esté registrada.
   - **4.1b.** Todo acto de autoridad pide al suscribir su documento de origen en «Número de resolución», salvo el inicio del período y el fin del período. Su constancia impresa (`constancia-autoridad`), con el número AU, la firma Talento Humano, que se sella al suscribir.
   - Pendiente: el pago de la diferencia de la subrogación (la nómina no lee actos) y quién entra a la Viceprefectura tras una asunción.
   - **Resuelto el 2026-10-20.** La diferencia de la subrogación va a Financiero en las novedades, sin montos (9.8). La Viceprefectura vacante la llena el Consejo Provincial por resolución, de una terna del Prefecto, sin acta de posesión (COOTAD Art. 47 n; TH, 2026-10-19). El «Inicio del período» tiene ahora su causal:
     - **Elección**, con la credencial del CNE. Los inicios de antes quedaron con esta.
     - **Designación del Consejo Provincial**, con la resolución como acto de origen (número y fecha). El fin del período lo pone el sistema: el del Prefecto en funciones.
     - El designado queda con la modalidad de las autoridades, para que la subrogación por ley y una nueva asunción lo encuentren. «Autoridades electas» avisa cuando hay Prefecto y no Viceprefecto.
   - **El relevo (2026-10-21).** Se registran el inicio y el fin de cada período: el inicio pide su fin, y ese día el sistema registra solo el «Fin del período», con su propia constancia AU. Quedaba un hueco: la autoridad de la carga inicial, sin fin, nunca se cerraba, y al entrar la nueva habría dos Prefectos.
     - Quien entra al puesto de una autoridad la sucede. El período de quien lo ocupa tiene que tener fin, o una cesación registrada, y terminar a más tardar el día en que empieza el nuevo. Se exige al preparar el inicio y otra vez al registrarlo. Y el fin que fija Talento Humano no puede pasar del día en que entra quien ya se registró para sucederla.
     - Ese día pueden coincidir, porque no ocupan plaza. Desde la posesión firma y subroga el que entra: el titular del puesto jefe, el Prefecto y el Viceprefecto se buscan por el inicio más reciente. Antes salía el primero que devolviera la base.
     - «Autoridades electas» enseña a las que entran antes de que rija su período (`autoridades-electas/entrantes`), con a quién suceden. En la fila de la saliente, «Lo que sigue» dice quién la sucede. Si el relevo no cuadra, lo registrado antes de la regla o en trámite, el aviso va arriba de todo.
     - El aviso del Viceprefecto que falta nombra ahora las dos causales: la elección, junto con el Prefecto, y la designación del Consejo.
   - **El fin del período es obligatorio (2026-10-21).** Lo exige la base (`contratos_eleccion_popular_con_fin_del_periodo_check`), como el vencimiento de Servicios Profesionales. Al migrar, a la autoridad que no lo tenía se le fijó con el período legal de cuatro años, y queda anotado en la bitácora del vínculo para que Talento Humano lo revise contra la credencial.
     - Si el inicio cargado es de un período anterior (la reelegida cargada con el primero), se toma el período de cuatro años que corre hoy. Con el primero, el comando diario la cerraría estando en funciones.
     - «Fijar el fin del período» pasa a ser «Corregir el fin del período», y se mide contra el período que corre hoy.
     - La carga inicial de una autoridad electa pide el fin de su período, el de la credencial. No se deduce, porque el inicio cargado puede ser de otro período.
     - Se fueron «Sin fin del período» y los mensajes que pedían fijarlo antes de un inicio, una reelección o una designación.
2. Servicios Profesionales como contrato civil (9.10).
   - Instrumento `contrato_civil` para todo acto de quien tiene Servicios Profesionales: el ingreso que lo propone y lo demás de quien lo tiene vigente (`InstrumentoActo::para`). Sin acción de personal, sin firmantes, sin notificación y sin PDF: lo firmaron las partes. Lo ya registrado conserva su número AP; los borradores y suscritas pasaron al contrato civil al migrar.
   - Numeración: el contrato, el suyo (único dentro del instrumento, como el del ocasional, pero sin pedir plazo, que se deriva del año calendario); la adenda y la terminación, el correlativo `CC-AAAA-NNNN`. Al suscribirlas se pide el número del documento firmado —la adenda, el acta, la partida de defunción— en «Número de resolución»; no lo piden el contrato ni su vencimiento.
   - Adenda (tipo y clase `adenda`, familia Cambio administrativo), solo del contrato civil, en lugar de la «Prestación de servicios», que ya no se le ofrece; tampoco el traslado. Cambia la unidad y el puesto (activo y de la unidad indicada; sin plaza que comprobar), el plazo y los honorarios, cada uno si cambia: lo que no cambia queda vacío, y si nada cambia no se prepara. El plazo no termina antes de que rija ni pasa del 31 de diciembre del año del contrato. `fecha_fin_origen` guarda el plazo que tenía; anularla devuelve lo que cambió. Con la cesación del vencimiento en trámite, una adenda que mueve el plazo no se registra.
   - «Reprogramar el plazo» ya no vale para el contrato civil; sigue para el ocasional, y ahora también lo detiene su cesación del fin del plazo en trámite, que antes no miraba.
   - Terminación: el vencimiento sigue siendo «Contrato finalizado», con su borrador automático, y la salida del reemplazo al volver el titular también [TH N10]. Se suman la terminación por mutuo acuerdo (Código Civil Art. 1561), la anticipada según el contrato y el fallecimiento. Las causales de la LOSEP no le aplican.
   - Ficha médica opcional [TH 25]: abre desmarcada en el contrato civil y se puede marcar.
3. Obreros: contrato, adenda y hoja de registro interno; cambio de ocupación y de lugar; incremento individual.
   - Instrumento `documento_ct` para todo acto de un obrero: el ingreso que propone el Código del Trabajo y lo demás de quien lo tiene vigente, incluidas la licencia «según su régimen», la multa y la terminación por visto bueno. Su documento es la **hoja de registro interno** [TH N8] (`registro-interno.blade`), con el correlativo `RI-AAAA-NNNN`. Muestra la situación actual y la propuesta, el lugar de trabajo, la base legal y el documento de origen. La firma solo Talento Humano, que se sella al suscribir. No se notifica. Es la que va a Financiero con la multa. Lo ya registrado conserva su número AP, y los borradores y suscritas pasaron al registro interno al migrar.
   - El contrato y las adendas se firman en papel y aquí se registra su número, así que lo de quién firma por el empleador no frena esta fase. El formato de la hoja es provisional, el de la constancia de las autoridades, hasta que TH mande el suyo.
   - El número del contrato sigue en el vínculo. La ficha médica del ingreso sigue siendo obligatoria [TH 25].
   - Cambio de ocupación (CT 192) [TH 15]: a otro puesto activo del catálogo de obreros (`regimen_laboral` del Código del Trabajo), de otra denominación, con plaza. Exige la fecha del consentimiento escrito del trabajador (`fecha_consentimiento`), no futura ni posterior a la fecha en que rige. La remuneración puede subir, nunca bajar.
   - Cambio de lugar (tipo y clase `cambio_lugar`): a otra unidad, en un puesto de la misma denominación, o a otro de los tres lugares de trabajo. El vínculo guarda ahora su `lugar_trabajo`: lo copia el ingreso de cualquier régimen y se rellenó al migrar desde la acción que lo creó. La acción guarda el de antes (`lugar_trabajo_origen`). La jornada queda fuera hasta que Asistencia guarde horarios por persona.
   - Incremento individual [TH 14]: un monto mayor que el actual, con su dictamen presupuestario. El incremento en lote queda para la 4.6.
   - Los tres cambian el vínculo al surtir efecto y piden al suscribir el número de su adenda en «Número de resolución». Lo que no cambia queda vacío. Anularlos lo devuelve, y al puesto de antes solo si queda plaza. Los cambios de ocupación e incrementos de antes eran acciones de personal que no tocaban el vínculo, y anularlos sigue sin moverlo (`MovimientoPersonal::cambiaElContratoDeTrabajo`).
   - Pendiente: la nómina sigue leyendo el sueldo del puesto y no el del vínculo (fase 7).
4. Obreros: sanciones con el catálogo del reglamento interno; visto bueno y aviso a Financiero con el registro interno.
   - Hasta aquí a un obrero no se le podía sancionar desde la aplicación: «Abrir sumario» lo rechazaba, por ser el procedimiento de la LOSEP, y la multa que la resolución le admitía nunca se alcanzaba.
   - Catálogo `faltas_reglamento_interno`, en la pestaña «Reglamento interno» de Disciplinario. Cada falta guarda el artículo o numeral, la descripción, la gravedad como la nombre el reglamento, las sanciones que admite (amonestación verbal, escrita o multa) y el tope de la multa, que nunca pasa del 10 %. No se borra: se desactiva. La que ya se imputó no se reescribe. **Sin catálogo cargado no se le abre procedimiento al obrero** (CT 44 a), y así queda en producción hasta que TH cargue su reglamento.
   - El sumario guarda su `procedimiento` (enum `ProcedimientoDisciplinario`): el sumario administrativo de la LOSEP, o el procedimiento del reglamento interno, que se le abre al obrero con la falta imputada. Mismos hitos, mismo debido proceso (Constitución Art. 76).
   - Resolución del obrero: la falta probada —la imputada u otra del catálogo vigente— y una sanción que el reglamento le dé, con la multa dentro de su tope. Su sanción guarda la falta del catálogo, sin la gravedad de la LOSEP. Nunca suspensión ni destitución: lo grave sigue siendo visto bueno.
   - La amonestación escrita y la multa dejan su hoja de registro interno; la verbal, nada. La multa sigue yendo a Financiero con esa hoja, y el correo ya no la llama acción de personal.
   - Los plazos de la LOSEP no se le vigilan al procedimiento del reglamento interno: los fija el reglamento, que aún no tenemos. Sus fechas se guardan igual.
   - El visto bueno no cambia: su cesación ya lleva la hoja de registro interno desde la 4.3.
5. Obreros: terminación con sus causales, liquidación y acta de finiquito; reintegro por despido ineficaz. Partida en dos PR: 4.5, la terminación, y 4.5b, el reintegro.
   - Hasta aquí a un obrero solo se le terminaba por visto bueno: ninguna causal de la LOSEP le aplica, y no tenía las suyas.
   - **4.5.** Causales propias del Código del Trabajo, con su base legal: desahucio (184–185), acuerdo de las partes (169.2), conclusión de la obra o del servicio (169.3), no superar el período de prueba (15), despido intempestivo (185 y 188), jubilación (216), retiro voluntario (Mandato 2), muerte o incapacidad (169.5) y caso fortuito (169.6). El visto bueno sigue naciendo en Disciplinario. Van con la hoja de registro interno.
   - **4.5.** El desahucio pide la fecha en que se presentó la renuncia (`fecha_presentacion_renuncia`). Si rige antes de los 15 días de aviso, avisa sin bloquear. El período de prueba solo procede dentro de los 90 días desde que empezó el contrato. El despido intempestivo de una obrera embarazada o en lactancia no procede: la ley lo hace ineficaz (195.1).
   - **4.5.** Liquidación referencial (`TerminacionObreroService::liquidacion`), como el descuento de la multa: se calcula del acto, con la remuneración que congeló y los años de servicio continuo hasta que rige; no se guarda. Rubros: la bonificación por desahucio (25 % por año, con fracción) en el desahucio, el acuerdo y el despido, y en el despido la indemnización del 188 (tres remuneraciones hasta tres años; desde ahí, una por año con la fracción como año completo, hasta 25). Va en la hoja y en el detalle, y sale por correo a Financiero al registrarse y al anularse. Fuera: la jubilación patronal y el retiro voluntario (contrato colectivo, 4.6), los haberes ordinarios (desvinculación, fase 7) y el tope de 300 SBU, que el sistema no guarda.
     - **Sin montos desde el 2026-10-20** (el SGTH es informativo, 9.8): pasa a «lo que corresponde» (`TerminacionObreroService::loQueCorresponde`). Cada rubro dice su base legal y su regla —tres remuneraciones hasta tres años y una por año después, hasta 25; el 25 % por año; los salarios básicos por año del contrato colectivo, hasta 210—, con la remuneración que congeló el acto, los años de servicio y, en el reintegro, los días fuera y lo que fije la sentencia. Sin valores ni total: la liquidación la calcula Financiero. Así salen en la hoja de registro interno, en la ficha y en el correo a Financiero, y el acta de finiquito ya no se precarga con el referencial.
   - **4.5.** Acta de finiquito (`actas_finiquito`): se genera y se legaliza en el sistema del Ministerio del Trabajo, y aquí se registra su número, su fecha, lo pagado y, si se tiene, el PDF, enlazada a la terminación ya registrada. No es anterior a la terminación y se puede corregir. La pestaña «Terminaciones de obreros» de Acciones de Personal lista las que no tienen acta.
   - **4.5b.** Reintegro por despido ineficaz (Arts. 195.1 a 195.3): es la restitución de la 2.6, que el sistema adapta cuando el último vínculo fue de obrero. Se titula «Reintegro por despido ineficaz», deja hoja de registro interno y el formulario lo sabe por `ultimo_nombramiento` del servidor sin vínculo.
   - **4.5b.** Basta la providencia que califica la demanda y ordena el reintegro inmediato como medida cautelar (195.2), en `fecha_providencia`; o la sentencia con su ejecutoría. Una u otra, no las dos. La orden es posterior a la terminación y no futura, y el reintegro rige desde ella. La sentencia que llegue después de la providencia va como anotación del reintegro.
   - **4.5b.** Deja sin efecto la terminación que cerró su último vínculo de obrero, con cualquier causal salvo muerte o incapacidad: el juez califica el despido, y un visto bueno o una conclusión de obra pueden ser un despido encubierto. Una por terminación.
   - **4.5b.** La relación se entiende no interrumpida (195.3): el mismo contrato y su número, la misma remuneración, que no baja ni al aprobarlo, su lugar de trabajo, y la antigüedad sigue (`inicioDelServicioContinuo` ya salta el hueco de una restitución). Vuelve a su puesto; si ya no tiene plaza, Talento Humano elige otro del catálogo de obreros que la tenga. No hay provisional que remover.
   - **4.5b.** Lo que se paga, referencial, en la misma liquidación de la 4.5 (`tipo: reintegro`): las remuneraciones pendientes de los días fuera —la remuneración que tenía, a treinta días por mes, o las que fije la sentencia— con el 10 % de recargo. Va en la hoja, en el detalle y en el correo a Financiero al registrarse y al anularse; con la providencia, avisa que se paga si la sentencia declara la ineficacia, y si hubo finiquito, recuerda lo pagado para compensarlo. La terminación reintegrada deja de esperar su acta.
   - Fuera de la 4.5b: el obrero que prefiere no volver (195.3, un año de remuneración además de la indemnización), que se anota en la terminación; un registro de dirigentes sindicales; la novedad de nómina (fase 7) y las vacaciones del tiempo fuera. Si la sentencia niega la ineficacia, Talento Humano registra la terminación que corresponda.
6. Obreros: contrato colectivo parametrizado e incremento en lote. Depende del contrato colectivo.
   - Hasta aquí el incremento del obrero era individual (4.3): con decenas de obreros, el de la tabla sectorial o el del contrato colectivo había que registrarlo uno por uno, con una adenda cada uno. Y las vacaciones, la liquidación y el salario básico seguían la ley sola, con el básico escrito a mano en la nómina.
   - Contrato colectivo (`contratos_colectivos`), en la pestaña «Contrato colectivo» de Acciones de Personal: número, vigencia, registro en el Ministerio del Trabajo, PDF y el dictamen del Ministerio de Finanzas, sin el cual se tiene por inexistente y sus cláusulas no se aplican. Dos no rigen a la vez. Cuatro cláusulas: días adicionales de vacaciones, bonificación por jubilación y por retiro voluntario (salarios básicos por año, hasta 7) e incremento pactado (porcentaje). Vacías, rige la ley sola. Lo carga el director de Talento Humano. **Sin cargar en producción hasta que TH entregue la copia**; además, TH dijo el 2026-09-11 que el suyo no concede días adicionales y el 2026-10-09 que hay uno vigente: confirmar.
   - Los días adicionales se suman a los del Art. 69 en los períodos que se generen desde entonces (`EscalaVacaciones::diasGenerados`), con el contrato que rige en el año del período; los ya generados no se recalculan.
   - La jubilación y el retiro voluntario entran a la liquidación referencial de la 4.5 con la bonificación pactada: sus salarios básicos por año de servicio, con la fracción, hasta 210 (Mandato 2, Art. 8), al básico del año en que termina. Sin la cláusula, no hay liquidación; sin el básico del año, el rubro queda sin monto.
   - Salario básico por año (`salarios_basicos`), en la misma pestaña. La nómina lo leerá en la fase 7.
   - Incremento en lote (`lotes_accion`, `movimientos_personal.lote_id`), en la pestaña «Incrementos en lote»: a todos los obreros con contrato vigente o a los de una unidad, en porcentaje o en monto, o el pactado del contrato colectivo vigente. La vista previa dice a quiénes alcanza y a quiénes omite —sin remuneración en el contrato, con un incremento en trámite, quien lo tramita sobre sí mismo—. Prepara un borrador por obrero, todos o ninguno, cada uno con su hoja de registro interno: el acuerdo o la cláusula hace las veces de la adenda («Documento de origen» en la hoja) y el dictamen presupuestario es uno para todos.
   - Desde el lote se suscriben y registran los que siguen en trámite, uno por uno y con las validaciones de siempre; el que falla queda en su estado y se informa. Pide los permisos de suscribir y de registrar. Descartar anula lo que sigue en trámite, con su motivo; lo registrado se anula acto por acto. La bandeja filtra por lote.
   - Fuera: las licencias adicionales (fase 5.3), la jubilación patronal mensual (CT 216, por ordenanza), la nómina con el básico (fase 7) y los lotes de la revisión de clasificación y el traspaso de puestos (fase 7), que usarán la misma tabla.

**Fase 5 — Asistencia y reemplazos**
1. Licencias fuera de las vacaciones: registro con causa, tope y certificado, sin acción; Sirha7.
   - Hasta aquí las licencias con remuneración eran 9 de los 11 «motivos» de la solicitud de vacaciones, sin tope, sin respaldo, sin cruce con las acciones de personal y sin llegar nunca a Sirha7. Y el reposo largo del IESS no tenía dónde registrarse.
   - Pantalla «Licencias» en Asistencia (`licencias`, folio `LIC-AAAA-NNNNN`): la registra Talento Humano (`gestionar-licencias`) con su causa, sus fechas y el PDF del respaldo, sin acción de personal y sin descontar vacaciones. Queda pendiente.
   - Causas y topes en `CausaLicencia` (4.4), por licencia y en días calendario: enfermedad 3 meses más 3 de rehabilitación; discapacidad, catastrófica o accidente grave, lo que diga el certificado; maternidad 12 semanas (+10 días por parto múltiple); paternidad 15 días (+5 por cesárea o parto múltiple, +8 si es prematuro, +25 con enfermedad degenerativa; Ley Orgánica del Derecho al Cuidado Humano, 2023); fallecimiento de la madre, adopción, hijos hospitalizados; calamidad doméstica 8 o 3 días según el pariente, que se exige; matrimonio 3. Pasado el tope no se registra. A los obreros, el mismo catálogo con el Art. 152 del Código del Trabajo; Servicios Profesionales y las autoridades electas, no. **La tabla conviene revisarla con TH o jurídico.**
   - Ocupa sus días desde que se registra: no cabe sobre vacaciones, permisos, un reposo del Dispensario, otra licencia o una ausencia de acción de personal, y al revés —las vacaciones, los permisos y los certificados del Dispensario tampoco caben sobre ella—. El reposo largo del IESS es una licencia por enfermedad con su certificado; los reposos del Dispensario siguen su flujo.
   - Aprobarla la registra en Sirha7 como los certificados médicos: quien aprueba elige el tipo; las de salud y la calamidad las aprueba Trabajo Social, las demás Talento Humano; se aprueba sin Sirha7 con una nota si TH ya la cargó; anularla retira lo escrito. Sirha7 no admite más de 31 días por llamada: la licencia larga va en tramos parejos, cada uno con su referencia («SGTH LIC-…-1», «-2»…), y si un tramo falla se retiran los ya escritos.
   - La solicitud de vacaciones solo ofrece «Vacaciones anuales» y «Permiso con cargo a vacaciones»; lo ya registrado con los otros motivos queda como histórico, sin migrar.
   - Fuera: la solicitud desde el portal (fase 6.3), las licencias adicionales del contrato colectivo (fase 5.3), la nómina y el SIITH.
2. Subrogación y encargo separados; nivel jerárquico superior; enlace con la ausencia; Viceprefecto por el bloque 9.14.
   - Hasta aquí las dos figuras compartían reglas: cualquier puesto se subrogaba, la fecha de fin era obligatoria también en el encargo y el motivo se elegía de una lista, sin comprobar que el titular estuviera ausente.
   - La subrogación procede solo sobre un puesto del nivel jerárquico superior (LOSEP, Art. 126): el grado del grupo ocupacional empieza por «NJS». El encargo, sobre cualquier puesto vacante.
   - El encargo puede no tener fecha de fin: dura hasta la designación del titular (Art. 127). Cuando rige el ingreso, traslado o ascenso de alguien a ese puesto, el encargo termina la víspera, con su constancia en la observación y en la bitácora; si ni siquiera empezó, se cancela. También se finaliza a mano, y entonces el fin es hoy. Un encargo sin fin no caduca y se cruza con cualquiera que empiece después.
   - La subrogación dice qué ausencia del titular la motiva (`ausencia_tipo`, `ausencia_id`; `TipoAusenciaTitular`): unas vacaciones aprobadas o gozadas, una licencia de la 5.1, un reposo del Dispensario o una comisión o licencia por acción de personal. Cabe dentro de sus fechas y el motivo sale de ella. «Otra ausencia», la que no está en el SGTH, exige el número de la resolución. El formulario las lista desde `GET expediente/subrogaciones/ausencias-del-titular` y propone sus fechas.
   - La sigue: si se anulan las vacaciones, la licencia, el reposo o la acción, la subrogación se cancela con su acción; si un reintegro acorta la ausencia, termina la víspera y su acción, si sigue en borrador, dice el fin nuevo.
   - Al Prefecto no se le subroga desde el módulo general: lo rechaza y remite a «Subrogación por ley» (bloque 9.14, fase 4.1b), que no pide ni el nivel ni la ausencia de esta pantalla.
3. Licencias adicionales del contrato colectivo (9.15): las cláusulas que amplían o añaden licencias a los obreros.
   - La 4.6 dejó esta cláusula para la fase 5 y la 5.1 la dejó fuera: a un obrero solo se le aplicaban los topes de la ley, aunque su contrato le diera más días o causas que la ley no tiene. Sin la copia del contrato, las cláusulas no se escriben en el código: Talento Humano las carga en el contrato colectivo («Licencias pactadas», tabla `clausulas_de_licencia`).
   - Cada cláusula hace una de dos cosas. Amplía los días de una causa de la ley (`causa`, con su `alcance` si la causa distingue casos, como la calamidad): tiene que dar más días que la ley, porque los derechos del trabajador son irrenunciables (Código del Trabajo, Art. 4); una causa se amplía una vez por contrato y caso, y la catastrófica, que no tiene tope, no se amplía. O crea una causa que la ley no tiene (`nombre`). Los días son por licencia; `dias_por_anio`, opcional, es lo que se puede tomar por ella en un año calendario.
   - Se aplica a los obreros (nombramiento del Código del Trabajo) con el contrato que rige en la fecha de inicio de la licencia y tiene el dictamen de Finanzas; sin dictamen, el contrato se tiene por inexistente y valen los días de la ley, y el formulario lo dice.
   - La licencia guarda la cláusula que la respalda (`clausula_de_licencia_id`). La pactada va con `causa = 'pactada'`, su nombre y su base («Contrato colectivo N.º …, cláusula …») salen de la cláusula, y sin ella no se registra. En una causa de la ley, la cláusula sale sola cuando da más días, y la base suma la ley y la cláusula.
   - El tope por año cuenta lo tomado por esa cláusula en el año de la fecha de inicio, sin las anuladas. Pasado, la pactada no se registra; la que amplía una causa vuelve a los días de la ley, que no tienen tope por año.
   - La que ya respalda una licencia no se cambia ni se borra: si el contrato cambió, se registra el contrato nuevo.
   - Se aprueban como las de la 5.1: la ampliada, quien aprueba su causa; la pactada, Talento Humano. Sirha7 en tramos de 31 días, los cruces y el «no descuenta vacaciones», igual.
   - El catálogo de causas va por servidor y fecha (`GET asistencia/licencias/causas?servidor_id=&fecha=`), con los topes ya ampliados, las pactadas aparte y en `meta` el contrato o el aviso. Sin servidor, para los filtros, la pactada es una causa más.
   - Fuera: la licencia sin remuneración pactada (va con hoja de registro interno, 9.15), los permisos por horas pactados (módulo de Permisos) y la nómina.

**Fase 6 — Documento y notificación**
1. PDF de la acción de personal con el formato del Ministerio (6.5).
   - Hasta aquí el documento imprimía la fecha en que rige como fecha de emisión, no marcaba casilla ni tenía base legal propia, y llevaba el acta de posesión también en sanciones y cesaciones.
   - Encabezado:
     - la fecha de emisión es la de suscripción, o la de registro en las acciones anteriores;
     - el acto que la origina va en sus casillas Decreto / Acuerdo / Resolución, con número y fecha (`acto_origen_tipo`, `acto_origen_numero`, `acto_origen_fecha`). Son opcionales; `resolucion_numero` sigue siendo la referencia de la explicación.
   - «Rige a partir de» y, en las temporales, «Hasta»; en el encargo sin fin, «La designación del titular».
   - Explicación: arriba, la base legal (`base_legal`). Sale de la clase y, si la tiene, de la causal, que es más precisa (la letra del Art. 47 o del 28). En el borrador se puede dejar vacía o corregir: el formulario la propone y la copia para editarla. Al suscribir queda congelada. Las acciones anteriores imprimen la de su clase.
   - La rejilla de las 23 casillas (`CasillaAccionPersonal`), con la de la acción marcada. La cesación toma la de su causal (renuncia, destitución, remoción, jubilación); la sanción y las causales sin casilla van en «Otro», con su nombre. **[Pendiente: Talento Humano coteja el listado con un formulario impreso; se armó del formato de 2014 sin copia a la vista.]**
   - Situación actual y propuesta, con la modalidad del vínculo: la del contrato que regía cuando tomó efecto, y la que el acto fija. En las temporales, «Período» (desde, hasta e institución de destino) en lugar de la propuesta.
   - El acta final del concurso, como un renglón más de la explicación, y las firmas selladas.
   - Segunda página:
     - el bloque «Registro y control» con el número y la fecha de registro, debajo del cintillo;
     - el reemplazo: a quién reemplaza, en qué puesto, por qué y con qué acción. Sale de la ausencia que cubre un ingreso, del titular de una subrogación o de la cesación de quien ocupaba antes el puesto. Sale siempre en las clases con posesión;
     - la posesión, solo en ingreso, ascenso, nombramiento definitivo y encargo (6.4);
     - la notificación: «Recibí» con la fecha, si ya se notificó, y la razón de la negativa con testigo en blanco, para llenarla a mano hasta la 6.3.
   - `AccionPersonalPdfService::documento()` devuelve la vista, sus datos y el archivo sin pasarlos a PDF: lo usan la descarga, las pruebas y la vista previa de la 6.2.
   - Dos hojas siempre (T7). La primera se aprieta para que quepan las firmas con la explicación al tope (1000 caracteres). Si aun así se desborda —una anulada con el motivo largo, una restitución con todos sus respaldos—, `generarContent()` la rehace sin el salto forzado, y la segunda parte sigue donde terminó la primera en vez de dejar una tercera hoja casi vacía.
   - La hoja de registro interno de los obreros, la constancia de las autoridades y el contrato civil no cambian.
2. Vista previa con la marca BORRADOR, para todos los instrumentos que imprimen.
   - Hasta aquí el documento solo salía de lo registrado: Talento Humano no podía revisar cómo quedaría antes de suscribir [TH 27].
   - Ruta `GET expediente/movimientos/{id}/vista-previa`, para las acciones en borrador o suscrita de los tres instrumentos con documento: acción de personal, hoja de registro interno y constancia de autoridad. El registro del contrato y el contrato civil no tienen documento. Lo registrado sale por su PDF.
   - La pide quien prepara acciones (`preparar-accion-personal`), y nunca sobre sí mismo. El titular no ve sus borradores (6.3). El recurso dice `puede_previsualizar`.
   - La marca:
     - una franja de una línea arriba, «Borrador — vista previa sin validez», que dice si está suscrita o todavía no;
     - un «BORRADOR» grande y gris claro en cada hoja. Va sin rotar, porque dompdf no rota texto de forma fiable, y con `z-index: -1`, porque dompdf pinta los fijos encima del contenido;
     - en el número, «BORRADOR». «Registro y control» queda vacío y el archivo se llama `vista_previa_…pdf`.
   - Firmantes: en la suscrita, los sellados. En el borrador, los que firmarían hoy según el organigrama (`FirmanteAccionPersonalService::provisional`), con «Provisional: se sella al suscribir». Si el puesto está vacante, «Sin firmante: así no se podría suscribir».
   - La fecha de emisión de un borrador dice que se fija al suscribir; la de la hoja RI, que se fija al registrar.
   - En la pantalla, el botón «Vista previa» en el pie de la acción la abre en otra pestaña. Si el navegador la bloquea, la descarga.
   - Fuera: los certificados y las resoluciones de otros módulos, que no son actos del expediente.
3. Portal «Mis documentos laborales» con acuse de recibo, aviso al correo institucional y razón con testigo; solicitudes de renuncia, licencia y jubilación.
   - Va en dos PR: 3a, la notificación y el portal; 3b, las solicitudes.
   - **3a.** Hasta aquí, notificar solo guardaba quién y cuándo: al servidor no le llegaba nada, no había acuse y la negativa no dejaba constancia.
   - **3a.** Al pasar a «notificada», Talento Humano elige el medio (`notificacion_medio`):
     - **por el portal**, el valor por defecto: el documento aparece en «Mis documentos laborales» y el correo sale cuando la notificación ya quedó guardada (`AvisoNotificacionService`), con el PDF adjunto;
     - **en persona**, si **la recibió** —su «Recibí» es el acuse— o si **se negó**, con la razón y un testigo, nombre y cédula, que también exige la base por CHECK.
   - **3a.** El correo sigue la regla de la UATH del certificado laboral: el institucional de su cuenta y, si no tiene, el personal. Si no hay dirección o el envío falla, la notificación queda igual y la acción lo dice (`correo_destino`: sin_direccion o fallo) para entregarlo a mano.
   - **3a.** «Mis documentos laborales» (`/portal/documentos`, que era un enlace roto del portal):
     - muestra las acciones de personal desde que se notifican, y las anuladas después, con su sello;
     - muestra las hojas RI y las constancias AU desde que se registran, porque no se notifican;
     - nunca muestra un borrador, una suscrita ni lo de otro servidor (404).
   - **3a.** El servidor descarga el PDF y acusa recibo de lo notificado por el portal: una sola vez, con la fecha y la hora (`acuse_en`). Si tiene pendientes, la portada del portal se lo dice.
   - **3a.** La guarda de inmutabilidad deja escribir el acuse y el correo una sola vez, después de notificar. Los datos de la notificación solo se escriben en el paso de notificar: antes, con la acción ya notificada, se podía reescribir quién y cuándo la notificó.
   - **3a.** El documento imprime lo que pasó: por el portal, el medio, la fecha y el acuse, o «Pendiente»; en persona, la fecha del «Recibí», o la razón y el testigo.
   - **3a.** En la bandeja, «Sin acuse» filtra lo notificado por el portal que espera el acuse, con los días que lleva. Solo informa: no hay un plazo legal que vencer.
   - **3a.** Fuera: el plazo de 3 días para presentarse (Reglamento a la LOSEP, Art. 20; 6.4) y la licencia con remuneración pedida desde el portal.
   - **3b.** Las solicitudes van en una tabla aparte, `solicitudes_accion_personal` (folio `SOL-AAAA-NNNNN`), y no como un borrador directo: el titular no ve sus borradores (6.3), pero sí tiene que ver en qué quedó lo que pidió. Estados:
     - pendiente;
     - atendida, enlazada a su acción, que el titular ve recién cuando puede verla;
     - rechazada, con el motivo;
     - retirada por el servidor mientras estaba pendiente.
   - **3b.** Solo vínculos de la LOSEP. El obrero tiene el desahucio (Código del Trabajo, Art. 184), y las autoridades y Servicios Profesionales, sus propias salidas. Una pendiente de cada tipo a la vez, con su respaldo en PDF:
     - **renuncia** (Art. 47 a): la fecha de salida, al menos 15 días después de presentarla, con la carta firmada. Si pasan 15 días sin respuesta, se tiene por aceptada (Reglamento a la LOSEP, Art. 102): Talento Humano ya no la rechaza y la bandeja lo avisa;
     - **licencia sin remuneración** (Art. 28): solo permanentes, con una de las seis causales y sus fechas. Los topes los valida la acción (2.2);
     - **jubilación** (Art. 47 j): la fecha, con el certificado del IESS.
   - **3b.** Talento Humano tiene la pestaña «Solicitudes del portal», con las pendientes primero. Dos acciones:
     - **«Preparar la acción»**: crea el borrador por `registrarPorClase`, con la clase, la causal, las fechas y la referencia «Solicitud SOL-…». Así aplican todas las reglas del formulario, y la acción dice qué solicitud atiende;
     - **«Rechazar»**, con el motivo. Nadie atiende la suya.
   - **3b.** El servidor tiene «Renuncia, licencia y jubilación» en el portal, dentro de Solicitudes: presenta, retira y ve el estado y el motivo.
   - **3b.** Fuera: el desahucio y la renuncia de Servicios Profesionales, el correo a Talento Humano por cada solicitud y la licencia con remuneración pedida desde el portal.
4. Posesión y plazo para presentarse (6.4).
   - Hasta aquí el documento imprimía «Posesión del cargo» con el lugar y la fecha en blanco, y nada vigilaba el plazo para presentarse: un nombramiento insubsistente seguía vigente sin que nadie lo notara.
   - A quién se aplica:
     - **el ingreso por acción de personal**: 3 días hábiles, o hasta 5 por las circunstancias geográficas, que se dicen (`dias_para_presentarse`, `razon_dias_adicionales`). Lo fija el borrador, y el CHECK exige la razón con más de 3;
     - **el ingreso del ocasional por su contrato**: 24 horas, que son el día hábil siguiente;
     - **el ascenso, el nombramiento definitivo y el encargo**: la posesión, sin plazo, porque quien los recibe ya trabaja en la institución. El obrero, Servicios Profesionales y las autoridades tienen sus propios documentos.
   - El plazo corre desde el registro o, si es posterior, desde el día en que rige: nadie se presenta a un puesto antes de que su nombramiento rija. Son días hábiles, con los feriados de la institución, porque la ley dice «término». Se calcula al registrar y queda guardado (`presentacion_vence_el`). Lo registrado antes de la fase no lo tiene y no alerta.
   - La posesión la registra quien notifica (`POST expediente/movimientos/{id}/posesion`):
     - con la fecha, no anterior al día en que rige ni futura, y el lugar, que imprime el documento. El ocasional, solo el día en que se presentó;
     - una sola vez, y nunca sobre sí mismo. La guarda de inmutabilidad la deja escribir así, como el acuse;
     - si se presentó fuera del plazo, se registra igual y la ficha lo marca: decidir si el nombramiento sigue es de Talento Humano.
   - El aviso no anula solo:
     - en la bandeja, «Sin posesión» lista los ingresos que esperan, los vencidos primero, con la fecha en que vence;
     - en la ficha, el plazo vencido sale con «Anular por no presentarse», que propone el motivo con el Art. 20;
     - el comando diario los lista mientras sigan así.
   - Fuera: declarar ganador al siguiente del concurso, la primera marcación de Sirha7 como prueba de que se presentó y el correo a Talento Humano.

**Fase 7 — Estructura, nómina y salida**
1. Operaciones sobre puestos ocupados (traspaso de puesto, revisión de clasificación) y bloqueo de la edición directa y del borrado.
   - Va en dos PR: 1a, el bloqueo, el historial y el traspaso; 1b, la revisión de la clasificación. Cada uno bloquea lo que reemplaza.
   - Hasta aquí Estructura dejaba cambiar la unidad, el grupo, la denominación y el régimen de un puesto ocupado, bajarle las plazas, desactivarlo y borrarlo, sin acto. El ocupante se quedaba con el contrato en la unidad de antes, o sin puesto: la nómina lo saltaba y sus documentos salían en blanco.
   - **1a.** Ocupado es tener un contrato vigente de cualquier modalidad, la reserva de un ascendido o una acción registrada que espera su fecha con ese destino (`Puesto::scopeConOcupacion`, que el listado calcula en la misma consulta). Con un ocupante (`ProteccionDePuestoOcupado`):
     - la unidad cambia solo por el traspaso;
     - el régimen no cambia y el puesto no se desactiva;
     - las plazas no bajan de las ocupadas, ocupado o no.
   - **1a.** No se borra lo ocupado ni lo que tiene historia —un contrato, aunque esté cerrado, una acción que lo nombre o una subrogación—: se desactiva [TH N16]. La jefatura tampoco se lleva a una unidad que ya tiene la suya; antes eso reventaba el índice de la base.
   - **1a.** El registro de auditoría del puesto guarda el antes, el después y la causa: «Edición directa en Estructura», o el acto y el lote que lo cambiaron. Sin tabla nueva.
   - **1a.** Traspaso de puesto (`traspaso_puesto`, LOSEP Art. 37; Reglamento a la LOSEP Art. 69): en Estructura, «Traspasar a otra unidad», con la unidad, el informe técnico de la UATH y su criterio del Art. 69, la fecha y la explicación.
     - Nace un lote (`lotes_accion`, tipo `traspaso_puesto`) con una acción por ocupante, que marca la casilla TRASPASO: el mismo puesto, con su partida y su remuneración, en la unidad nueva.
     - No se prepara si el puesto está vacante —se edita directo—, inactivo, con acciones en trámite o por regir sobre él o sus ocupantes, o si quien lo prepara es un ocupante.
     - Tampoco el puesto de una autoridad electa: la dignidad la fija la ley (Constitución y COOTAD), y su titular es la autoridad nominadora a la que el Art. 37 faculta. Ni una jefatura: es la conducción de su unidad, de la que salen el jefe de sus servidores y los firmantes del organigrama; traspasarla sola dejaría a la unidad sin ellos. Si se reorganiza la unidad, la jefatura va con ella; si otra persona va a dirigir otra unidad, es un nombramiento o un encargo. El puesto dice si se traspasa (`admite_traspaso`), y la pantalla no ofrece el botón.
     - Solo puestos de la LOSEP y ocupantes que reciben acción de personal. El cambio de unidad del obrero va por la adenda firmada (CT 192; el cambio de lugar de la 4.3), y el de Servicios Profesionales, por la de su contrato civil (4.2): con uno de ellos, el traspaso no se prepara y se dice por qué.
   - **1a.** Se suscribe y registra el lote entero, en una transacción: si uno falla, ninguno queda registrado. Al surtir efecto, el primer acto mueve el puesto y cada uno el contrato de su ocupante, con la copia del servidor. Lo que rige más tarde lo aplica el comando diario.
   - **1a.** Los actos del traspaso no se suscriben, registran ni anulan sueltos: desde el lote. En trámite se descarta; registrado, se revierte, y el puesto y sus ocupantes vuelven a la unidad de origen. Cada acto se notifica por su lado.
   - **1a.** «Incrementos en lote» pasa a «Actos en lote»: lista los dos tipos, con «Revertir el traspaso». El ascendido que vuelve a su puesto reservado vuelve a la unidad en que esté hoy el puesto.
   - **1a.** Fuera: el traspaso a otra institución (cierra el vínculo, con el dictamen de Finanzas y la aprobación del Ministerio del Trabajo), y el grupo, la denominación y el renombrado de cargos con puestos ocupados, que van en la 1b.
   - **1b.** Revisión de la clasificación (`revision_clasificacion`; LOSEP Arts. 61 y 62; Reglamento a la LOSEP Arts. 163 y 173): el GAD aplica su propio manual, que expide la autoridad nominadora. Tres causales, cada una con su casilla:
     - **revalorización**: sube el grado y conserva la denominación;
     - **reclasificación**: cambia la denominación, y el grado puede quedar o subir;
     - **ubicación**: sitúa el puesto en el grado y la denominación de un manual nuevo.
     - Se valida solo lo mínimo de cada una. **[Pendiente: Talento Humano las coteja con la norma técnica del Ministerio.]**
   - **1b.** En Estructura, «Revisar la clasificación» desde un puesto ocupado: el lote lleva uno o varios puestos, cada uno con su grado y/o su denominación nuevos, la resolución que la aprueba y, si sube la remuneración de alguien, el dictamen presupuestario, uno para el lote. Da una acción por ocupante, que se registra y se revierte entera, como el traspaso (`LoteEnteroService`, que comparten).
   - **1b.** No se revisan el puesto de una autoridad electa (su remuneración la fija la ley), el de obreros (sube con el incremento en lote de la 4.6), el de ocupantes que no reciben acción de personal, el que tiene acciones en trámite ni el que tiene una subrogación o un encargo vigente: cambiar el grupo puede sacarlo del nivel jerárquico superior. Los vacantes se editan directo.
   - **1b.** La remuneración nueva es la del grado nuevo, o la que el ocupante ya cobra si es mayor: nunca baja. El grado de un puesto ocupado tampoco baja, mientras la nómina pague la RMU del puesto (7.3). Al surtir efecto, el primer acto de cada puesto le cambia el grupo y/o el cargo, y cada uno escribe la remuneración en el contrato de su ocupante; revertir devuelve las dos cosas.
   - **1b.** Lo firmado no se reescribe: toda acción nueva guarda el grupo y la denominación de origen al crearse (`grupo_ocupacional_origen_id`, `cargo_origen_id`) y los de destino al registrarse (`…_destino_id`); la revisión trae los suyos desde el lote. El documento imprime lo guardado; lo anterior a la fase sigue leyendo el puesto.
   - **1b.** Con el puesto ocupado, Estructura ya no cambia a mano el grupo ni el cargo. El cargo se sigue renombrando para corregir cómo está escrito, pero si tiene puestos ocupados pide el motivo y lo deja en el registro de auditoría con el nombre de antes y el de después: cambiar la denominación es reclasificar. La denominación genérica, el CIUO y la misión se editan como siempre.
   - **1b.** Fuera: bajar el grado de un puesto ocupado conservando el sueldo, que espera a la 7.3, y la pantalla del historial del puesto.
2. Actos en lote: operar el lote como conjunto.
   - Hasta aquí los documentos se descargaban y los actos se notificaban de uno en uno: un lote de cuarenta obreros eran cuarenta descargas.
   - **Documentos en un ZIP** («Descargar los documentos», con el permiso de preparar): uno por acto, en el orden del lote, con el número del registro y la cédula en el nombre (`01_AP-2026-0123_0912345678.pdf`).
     - Lo que sigue en trámite va con la marca BORRADOR de la vista previa (6.2), para revisarlo antes de registrar; lo registrado, el definitivo, para imprimirlo y firmarlo. Lo anulado no va.
     - La vista previa de lo propio no va: la revisa otra persona de Talento Humano. Lo que no va se dice en un `omitidos.txt` dentro del ZIP.
   - **«Notificar por el portal»** (con el permiso de notificar): lo registrado que no se notificó pasa a notificado por el portal, y cada acto manda su correo y espera su acuse (6.3a).
     - Cada acto va por su lado: si uno no se puede, los demás siguen, y la pantalla dice cuál y por qué.
     - No se notifican la hoja de registro interno del obrero (aparece en su portal al registrarse; el incremento en lote no ofrece el botón), lo ya notificado ni lo propio.
     - En persona sigue siendo de uno en uno, desde cada acto: el «Recibí» o la negativa con testigo.
   - **El listado** va por páginas y filtra por tipo y por situación: con algo en trámite, todo registrado, o todo anulado (descartado o revertido). La bandeja muestra en su filtro los cien lotes más recientes.
   - **«Ver el lote»** desde la ficha de cualquier acto que nació en uno, también los del incremento de los obreros.
   - Se registran como antes: el incremento, de uno en uno, y el que falla se corrige desde la bandeja; el traspaso y la revisión, enteros.
   - Fuera: el incremento de la escala de la LOSEP, que espera la respuesta de Talento Humano sobre si emite acciones de personal y va con la 7.3.
3. Novedades de nómina; la nómina lee el vínculo (con un mes de corrida en paralelo). En tres PR: 3a, las novedades; 3b, la nueva escala; 3c, la nómina del SGTH sobre el vínculo.
   - Hasta aquí la nómina del SGTH pagaba `puesto->rmu` a todo servidor activo, el mes entero, sin leer ningún acto, y nadie la usaba: Financiero paga en su sistema (9.8). Los actos que tocan el sueldo le llegaban solo por correo, y solo la multa, la suspensión y la liquidación del obrero.
   - **3a.** Las novedades del mes **se derivan de los actos** cada vez, como la ausencia (`NovedadesDelMes`): no se guardan mientras el mes está abierto, así que un reintegro que acorta una licencia o un acto que se anula cambian el mes sin corregir filas. Cada monto sale de las remuneraciones que el acto congeló, como el descuento de la multa:
     - **ingreso y salida** en el mes, con los días que se pagan. El vínculo lo crea y lo cierra el motor el día en que rige, así que también se leen del acto registrado que todavía no rige; la clave es la del acto, para que no cambie al aplicarse;
     - **cambio de remuneración** (revisión, ascenso, reintegro del ascenso, asunción, adenda del obrero): la diferencia de los días que restan;
     - **días sin remuneración**: licencia y comisión sin remuneración, licencia del Consejo que no la conserva (hasta la víspera del reintegro) y suspensión;
     - **subrogación y encargo**, también la del Viceprefecto: la diferencia entre lo que el subrogante ya percibe y la RMU del puesto, las dos que congela su acción. Nunca negativa;
     - **multa**, en el mes en que rige, y **remuneraciones pendientes** de la restitución (las que fija la sentencia) y del reintegro del obrero (con el recargo del 10 %, solo con sentencia).
   - **3a.** Servicios Profesionales queda fuera: su contrato civil se paga con honorarios contra factura [TH N6].
   - **3a.** **Mes de treinta días**, el de la suspensión: el 31 no cuenta y el último de febrero vale 30. Quien entra el 16 cobra 15 días. [Pendiente: lo confirma Financiero.]
   - **3a.** **La entrega** (`entregas_novedades_nomina`, `novedades_nomina`): el Director de Talento Humano la hace una vez por mes, hasta el mes en curso. Congela lo entregado y le envía el Excel al jefe de Gestión Financiera (`JefeFinanciero`, que ahora comparten los avisos de la multa y de la liquidación); si no hay a quién o el correo falla, la entrega queda hecha y la pantalla lo dice.
   - **3a.** **Los ajustes**: lo que cambie en un mes entregado se entrega en el mes siguiente, por la diferencia entre lo que hoy resulta y lo ya entregado. Cada fila guarda si la novedad sigue en pie, para que la que se revierte no se revierta otra vez. Los meses que nunca se entregaron, como los anteriores a empezar a usarlo, no generan ajustes. El mes entregado avisa de lo que cambió después.
   - **Sin montos desde el 2026-10-20** (el SGTH es informativo, 9.8): cada novedad dice lo que pasó —las fechas, los días del mes de treinta y, en el detalle, lo que fija el acto: la remuneración de quien entra, la de antes y la nueva, las dos de la subrogación, el porcentaje de la multa, lo que fija la sentencia de una restitución—, y los valores los calcula Financiero. Se borraron la base y el monto de `novedades_nomina`.
     - El ajuste ya no es una resta: dice cómo queda la novedad, o que ya no corresponde. Se compara con lo último entregado por las fechas, los días y el detalle.
     - El cambio de remuneración va en el mes en que rige, con la fecha en que se registró si fue después; si ese mes ya se entregó, llega como ajuste. Ya no se repite cada mes hasta el del registro, que era para cobrar la diferencia de cada uno.
     - El reintegro del obrero dice que las remuneraciones pendientes y el recargo los calcula Financiero con la sentencia; las vacaciones no gozadas, los días; la indemnización, su concepto y su resolución.
     - La multa y la suspensión, en la acción de personal, la hoja del obrero, el correo al jefe financiero y el sumario: el porcentaje o los días, con la remuneración que congeló la acción, sin el descuento en dólares.
   - **3a.** La subrogación cancelada guarda el día (`cancelada_en`) y paga hasta la víspera; la que cierra una cesación termina ese día, como ya decía la bitácora.
   - **3a.** Permisos `ver-novedades-nomina` (Talento Humano, Financiero y el auditor) y `entregar-novedades-nomina` (el Director). La pestaña «Novedades del mes» en Nómina, con el mes, el resumen por concepto, el acto de cada fila, los ajustes y el Excel. «Nómina» deja de salir en el menú de quien no puede abrirla.
   - **3a.** Fuera: la liquidación de la salida (7.4), horas extras, atrasos de Asistencia y viáticos; y el ingreso y la salida en el mismo mes cuando la cesación todavía no rige.
   - **3b.** La nueva escala de remuneraciones de la LOSEP (`escalas_remuneracion`). La RMU vivía solo en el catálogo de grados, sin pantalla ni constancia; con la nómina sobre el vínculo (3c), tocar el catálogo ya no cambiaría el sueldo.
     - Es un acto general: la resolución que fija la RMU nueva de uno o varios grados, dentro de los pisos y techos del Ministerio del Trabajo. **Sin acción de personal por servidor** [Pendiente: lo confirma TH]; cada vínculo que sube deja su constancia en la bitácora (`escala_aplicada`), con la remuneración de antes y la nueva.
     - Lleva la resolución y su fecha, la fecha en que rige —hoy o antes: las escalas suelen ser retroactivas, y la que rige más adelante se registra ese día—, el dictamen presupuestario y la RMU nueva de cada grado. Ningún grado baja.
     - Solo grados de la LOSEP: no los de las autoridades electas, cuya remuneración fija la ley, ni el de los obreros, que suben con el incremento en lote (4.6). Sube cada vínculo vigente en un puesto de esos grados, sin Servicios Profesionales, a la mayor entre la que cobra y la RMU nueva: nadie baja.
     - No se registra con acciones en trámite o por regir sobre los puestos de esos grados o sus ocupantes —se registrarían con la cifra vieja—, ni la registra quien sube con ella.
     - La prepara quien prepara acciones y la registra el Director, en Estructura, «Grupos ocupacionales», con la vista previa de a quién sube. Se revierte entera si se registró por error, mientras ni el grado ni ningún vínculo hayan cambiado después.
     - En las novedades de nómina es un cambio de remuneración por vínculo. **Retroactivos**: el cambio que se registra después del mes en que rige —de la escala o de un acto— lleva la diferencia a cada mes hasta el de su registro, y no solo al primero; así cada mes ya entregado recibe su ajuste.
     - Fuera: los vínculos que terminaron entre la fecha en que rige y el registro (su diferencia la liquida Financiero) y el ingreso registrado en un mes posterior a su inicio, cuya novedad solo cubre el primer mes.
   - **3c.** La nómina del SGTH sobre el vínculo. Hasta aquí pagaba a todo servidor activo la RMU de su puesto, el mes entero, sin leer ningún acto, con Servicios Profesionales incluidos.
     - **La base es el vínculo**: cada contrato con relación de dependencia que toca el mes —sin Servicios Profesionales— cuenta sus días en el mes de treinta, por tramos según la fecha en que rige cada cambio de remuneración, de un acto o de la escala (`RemuneracionDelVinculo`, que comparte con las novedades). Quien tuvo dos vínculos en el mes tiene un rol con los dos.
     - **Aplica las novedades del mes**: resta los días sin remuneración y la multa, y suma la subrogación, el encargo y las remuneraciones pendientes. Lo registrado en el mes que rige desde antes va como «Retroactivo», por la diferencia de los meses anteriores. Los conceptos que faltaban entran al catálogo.
     - **Referencial** mientras dura la corrida en paralelo (`NOMINA_REFERENCIAL`, encendida): cada nómina lo guarda. La referencial se calcula y se cierra para congelarla, sin salir al ERP ni a los servidores; el portal solo muestra los roles de nóminas cerradas que no lo son. Se apaga cuando Talento Humano y Financiero den por buena la corrida.
     - Arreglos de paso: la cuota de un préstamo se cuenta al cerrar, una vez —cada recálculo del borrador sumaba otra—, y los préstamos se filtran por las fechas del mes; el salario básico sale de `salarios_basicos` (sin él no hay décimo cuarto, y se dice); los permisos de nómina —ver, procesar, cerrar— reemplazan al rol admin-uath, en el backend y en la pantalla.
     - Excel por servidor, con los días, la remuneración y cada concepto, para compararla con la de Financiero.
     - **[Pendiente: Financiero]** Siguen como estaban: las tasas del IESS (el catálogo trae las del sector privado), los décimos de la LOSEP (hoy solo los del Código del Trabajo, mensualizados), el impuesto a la renta y los fondos de reserva. La base del IESS pasa a ser todo lo que se paga salvo los décimos.
     - **Retirada el 2026-10-20**: el SGTH es informativo (9.8), así que la pregunta a Financiero quedó sin objeto. Se fueron el cálculo, el cierre, los roles de pago, el traspaso al ERP, los conceptos y los descuentos recurrentes, la ruta de los roles del portal, el indicador de costo de nómina del tablero, y los permisos ver, procesar y cerrar la nómina y generar el traspaso. Los reportes de nómina consolidada, planilla del IESS y formulario 107 dicen que no están disponibles, y LOTAIP ya no genera la nómina mensual: la remuneración por puesto va en el distributivo. De la pantalla queda «Novedades para Financiero». Las tablas se borran en un cambio aparte.
     - **Tablas borradas** (`2026_11_14_000000_borrar_tablas_de_nomina`): las nóminas, sus roles de pago y su detalle, los descuentos recurrentes, el traspaso al ERP y el catálogo de conceptos, y el permiso `ver-rol-pago-propio`. Si las tablas de cálculo tienen filas, la migración se niega y pide respaldarlas y volver a correrla con `SGTH_BORRAR_NOMINA=1` en el entorno. Su `down()` las vuelve a crear vacías. Los archivos que hubieran quedado en el disco no se tocan.
4. Desvinculación (9.9). En dos PR: 4a, la desvinculación y los pasos que se leen de otros módulos; 4b, la liquidación de vacaciones y la indemnización, con el tope del Mandato 2, sus novedades para nómina y la prohibición de reingreso.
   - Hasta aquí el motor cerraba el vínculo y las subrogaciones del cesado, y nada más: los bienes, el usuario, el certificado y la declaración de fin de gestión quedaban a la memoria de cada uno.
   - **4a.** Se abre sola (`desvinculaciones`) cuando un acto cierra el vínculo y la persona no queda con otro: la renuncia, la destitución, la jubilación, el fin del período, la terminación del obrero, el fin del contrato civil. Quien pasa de un vínculo a otro sin interrupción no se desvincula. Una por cierre. Si el cese se anula, se cancela.
   - **4a.** Los pasos que otro módulo registra se leen de él y quedan hechos solos: la **devolución de los bienes** (los que siguen asignados en el Inventario TI), la **baja del usuario** (que no le quede uno activo), el **certificado laboral** (uno emitido desde la salida) y la **declaración patrimonial de fin de gestión** (registrada en el expediente). La **liquidación de vacaciones y haberes** y la **indemnización** las marca el Director, con su nota, hasta que tengan cálculo (4b); en el obrero, el acta de finiquito de la terminación deja hecha la liquidación.
   - **4a.** Todo paso puede no aplicar, con su motivo; lo que no le toca al contrato civil —la liquidación, la indemnización, la prohibición de reingreso— no aplica desde que nace. La declaración sí le toca desde el 2026-12-25 (Talento Humano; Acuerdo 031-CG-2025, art. 1). Se cierra sola cuando cada paso está hecho o no aplica, y se reabre si uno vuelve a pendiente.
   - **4a.** El Inventario TI asignaba bienes y nada los devolvía: ahora registra la devolución (`devolverBien`). Mientras no tenga pantalla, Talento Humano la registra desde la desvinculación, con el acta de TI.
   - **4a.** Pestaña «Desvinculaciones» en Acciones de Personal, las abiertas primero, con el detalle de cada paso y su responsable.
   - **4a.** Fuera: la prohibición de reingreso, que depende del monto de la indemnización (4b); el aviso en la ficha del servidor; las desvinculaciones de los ceses anteriores a esta fase.
   - **4b.** Desde aquí ningún paso se marca como hecho a mano: la liquidación y la indemnización quedan hechas cuando el Director las confirma con su cálculo (`LiquidacionDeLaSalida`).
   - **4b.** **Vacaciones no gozadas** (LOSEP Art. 29; CT Art. 71): el saldo de los períodos abiertos de los años anteriores y, del año de la salida, solo lo ganado —los días del período por la fracción del año trabajada—, menos lo gozado de él. Los períodos se generan con el año entero: tomar su saldo tal cual pagaba días que no se ganaron. Con el tope de acumulación del régimen —el mismo que vence días en Asistencia: 60 en la LOSEP, tres años en el Código del Trabajo— y a la remuneración del vínculo ÷ 30. El Director la confirma y queda congelada. [Pendiente: TH y Financiero confirman lo proporcional y la regla del obrero.]
   - **4b.** **Indemnización o compensación**: el Director registra el concepto, el monto y la resolución; al obrero se le propone el total de su liquidación referencial (4.5). Se rechaza si pasa el **tope del Mandato 2**: 7 salarios básicos por año de servicio continuo, hasta 210, con el básico del año de la salida; sin él no se registra.
   - **4b.** **Prohibición de reingreso** (Mandato 2, art. 8), el séptimo paso: queda hecha sola cuando se registra una indemnización y no aplica cuando no corresponde. Bloquea el registro de un ingreso de esa persona —también el del ganador de un concurso—, no la restitución que ordena un juez ni el período de una autoridad electa. Se levanta cuando Talento Humano registra la devolución, con su fecha y su documento.
   - **4b.** Las dos llegan a Financiero en las novedades del mes de la salida («Vacaciones no gozadas», «Indemnización»); si se confirman después de entregar ese mes, como ajuste en el siguiente. La nómina del SGTH las suma al rol, fuera de la base del IESS hasta que Financiero diga lo contrario. Deshacerlas —volver el paso a pendiente— es del Director.
   - **Sin montos desde el 2026-10-20** (el SGTH es informativo, 9.8):
     - Las vacaciones no gozadas se cuentan y se confirman en días, sin valorarlas: Financiero calcula el valor con la novedad. Se borraron `vacaciones_remuneracion` y `vacaciones_monto`.
     - La indemnización se registra cuando Financiero ya la pagó: el concepto, la resolución y el monto pagado, como dato del que depende la prohibición de reingreso. El SGTH ya no calcula el tope del Mandato 2 ni propone el total del obrero, y la indemnización ya no va como novedad: avisarle a Financiero de lo que él mismo pagó no le dice nada. Se borró `indemnizacion_tope`.
5. Reporte SIITH por clase, con su pantalla.
   - Hasta aquí el reporte existía y ninguna pantalla lo usaba: se configuraba por tipo de movimiento, con la taxonomía antigua, solo marcaba el ingreso, el traslado y el cambio administrativo, y recorría la línea de tiempo de cada servidor para separar los regímenes.
   - **Por clase**: la configuración (`configuracion_reporte_movimiento`, reutilizada con la clase como llave) tiene una fila por clase con su marca SIITH y SUT. Propuesta inicial: al SIITH, todo lo de la LOSEP y de las autoridades; al SUT, el ingreso y la terminación del obrero; a ninguno, lo que cambia el obrero en su contrato y la adenda del contrato civil. [Pendiente: TH la coteja con el formato del Ministerio y la cambia desde la pantalla.]
   - **El portal lo decide el instrumento** del acto: la acción de personal, el registro del contrato y el acto de autoridad, al SIITH; la hoja de registro interno del obrero, al SUT; el contrato civil, a ninguno. Se lee de los actos, no de la línea de tiempo.
   - **Lo pendiente** (`transcripciones_reporte`): entra lo registrado en el mes, por la fecha de registro y con la fecha en que rige; cada acto se marca como transcrito, por portal, y lo que no se transcribió sigue pendiente en los meses siguientes. El acto que se anula después de transcribirse vuelve, para anularlo también en el portal.
   - **Columnas para transcribir**, también en el Excel: número y fechas, clase y causal, cédula, nombres y modalidad, puesto, grado y unidad de origen y destino, remuneraciones, base legal y documento.
   - Pestaña «Reporte SIITH/SUT» en Acciones de Personal: portal, mes, situación, la tabla con selección para marcar, el Excel y «Qué se reporta». Talento Humano ve y marca; las marcas de la configuración las cambia el Director. Las rutas piden permisos, no roles.

Total: 6 + 7 + 3 + 6 + 3 + 4 + 5 = **34 PRs**.

---

## 13. Riesgos

| Riesgo | Mitigación |
|---|---|
| La migración cambia el histórico | Agrega columnas sin borrar; conteo previo en producción; ensayo en una copia; los números AP ya emitidos se conservan; tipos antiguos solo de lectura durante unos meses |
| El motor con fecha cambia cuándo pasan las cosas | Las acciones ya registradas se marcan aplicadas; el comando es idempotente; informe diario de lo aplicado |
| El cambio en `servidores.estado` saca de la nómina a «activos» que ya no lo son | Informe previo de quién cambia; revisión con TH antes de desplegar |
| Nómina sobre el vínculo | Corrida en paralelo un mes; diferencias revisadas por Financiero |
| TH opera hoy con otros nombres (traslado y traspaso) y emite acciones a obreros | Etiquetas con el artículo en pantalla; la pantalla de reglas; capacitación corta |
| El contrato colectivo puede cambiar cálculos que hoy el sistema hace con la ley sola | Sus cláusulas se parametrizaron en la fase 4.6; sin contrato vigente con dictamen, el sistema sigue la ley sola y lo dice |
| Faltan documentos de TH (11.2) | Las fases 1 a 3 y 4.1–4.2 no dependen de ellos |

---

## Anexo: fuentes

- LOSEP, compilación de Lexis con última reforma del 2026-04-09: Arts. 16–18, 27–32, 35–40, 46–48, 58, 60–62, 68, 83, 126–127. Texto anterior a la Ley Orgánica de Integridad Pública, que la Corte Constitucional anuló entera (sentencia 52-25-IN/25, RO 3-X-2025).
- Reglamento General a la LOSEP: Arts. 16, 19–22 (acción de personal), 87 (suspensión), 102 (renuncia), 105 (remoción), 143 y 146 (ocasionales), 148 (contratos civiles), 190–191 (ascenso), 224–227 (período de prueba), 270–271 (subrogación y encargo).
- Código del Trabajo: Arts. 10, 11, 14, 15, 42, 44, 64, 69, 118, 152, 169, 172, 183–188, 192, 195.1–195.3, 216, 224.
- Constitución: Arts. 105 (revocatoria), 228 (ingreso sin concurso de los electos), 229 (servidores públicos; obreros sujetos al CT), 326.16.
- COOTAD: Arts. 47 literal s (licencias del Consejo), 51 y 52.1 (Viceprefecto), 333–336 (remoción de autoridades), 354, 359, 360.
- Mandatos Constituyentes 2 (art. 8) y 4.
- Acuerdos del Ministerio del Trabajo MDT-2024-080 y MDT-2025-056 (contratación colectiva en el sector público).
- Instrumento Andino de Seguridad y Salud en el Trabajo (Decisión 584 de la CAN), Art. 14.
- Sentencia 309-16-SEP-CC (ocasionales embarazadas o en lactancia).
- Formulario «Acción de Personal» del Ministerio del Trabajo (formato del 2014-05-27).
- Cuestionario y respuestas de TH: `docs/Preguntas_TH_Acciones_de_Personal.docx` (5 y 9 de octubre de 2026).
