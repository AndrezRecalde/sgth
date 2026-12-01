<?php

namespace App\Enums;

/**
 * La clase legal de una acción de personal: el acto que se registra, con el
 * nombre que le da la LOSEP (diseño de Acciones de Personal, sección 4).
 *
 * Es la identidad pública del catálogo. El frontend elige una clase —y, en la
 * cesación, una causal— y el backend la traduce al par tipo/subtipo con el que
 * todavía se guarda y opera cada acción. Esa traducción vive aquí, en
 * `tipoYSubtipo()`, y su inversa en `desde()`: son las dos únicas puertas entre
 * los dos vocabularios.
 *
 * Las reglas no se repiten. La elegibilidad por nombramiento se pregunta a
 * `TipoMovimientoPersonal` y `SubtipoMovimientoPersonal`, que siguen siendo su
 * única fuente: esta clase solo las agrupa con el nombre legal. Lo que es solo
 * de formulario —qué bloques pide, el aviso de la comisión— sí vive aquí, y
 * `CatalogoAccionesPersonalTest` comprueba que coincida con lo que el
 * tipo/subtipo traducido hace de verdad.
 *
 * Nombres que cambian respecto de los que veía Talento Humano, todos aceptados
 * el 2026-10-09 (cuestionario, preguntas N1, 9 y 15):
 *  - el «Traspaso» de los permanentes y la «Prestación de servicios» de los
 *    demás son el mismo acto, el **traslado** del Art. 35;
 *  - el «Traslado administrativo» entre instituciones es el **intercambio
 *    voluntario** del Art. 39;
 *  - el «Cambio de denominación» de los obreros es el **cambio de ocupación**
 *    del Art. 192 del Código del Trabajo.
 */
enum ClaseAccionPersonal: string
{
    case INGRESO                   = 'ingreso';
    case TRASLADO                  = 'traslado';
    case INTERCAMBIO_VOLUNTARIO    = 'intercambio_voluntario';
    case COMISION_CON_REMUNERACION = 'comision_con_remuneracion';
    case COMISION_SIN_REMUNERACION = 'comision_sin_remuneracion';
    case LICENCIA_SIN_REMUNERACION = 'licencia_sin_remuneracion';
    case SUBROGACION               = 'subrogacion';
    case ENCARGO                   = 'encargo';
    case INCREMENTO_REMUNERACION   = 'incremento_remuneracion';
    case CAMBIO_OCUPACION          = 'cambio_ocupacion';
    case SANCION                   = 'sancion';
    case CESACION                  = 'cesacion';
    case REINTEGRO                 = 'reintegro';
    case RESTITUCION               = 'restitucion';
    case NOMBRAMIENTO_DEFINITIVO   = 'nombramiento_definitivo';
    case ASCENSO                   = 'ascenso';
    case INICIO_PERIODO            = 'inicio_periodo';
    case LICENCIA_CONSEJO          = 'licencia_consejo';
    case ASUNCION_DEFINITIVA       = 'asuncion_definitiva';
    case ADENDA                    = 'adenda';
    case CAMBIO_LUGAR              = 'cambio_lugar';
    case TRASPASO_PUESTO           = 'traspaso_puesto';
    case REVISION_CLASIFICACION    = 'revision_clasificacion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::INGRESO                   => 'Ingreso y Vinculación',
            self::TRASLADO                  => 'Traslado',
            self::INTERCAMBIO_VOLUNTARIO    => 'Intercambio Voluntario',
            self::COMISION_CON_REMUNERACION => 'Comisión de Servicios con Remuneración',
            self::COMISION_SIN_REMUNERACION => 'Comisión de Servicios sin Remuneración',
            self::LICENCIA_SIN_REMUNERACION => 'Licencia sin Remuneración',
            self::SUBROGACION               => 'Subrogación',
            self::ENCARGO                   => 'Encargo',
            self::INCREMENTO_REMUNERACION   => 'Incremento de Remuneración',
            self::CAMBIO_OCUPACION          => 'Cambio de Ocupación',
            self::SANCION                   => 'Sanción Disciplinaria',
            self::CESACION                  => 'Cesación de Funciones',
            self::REINTEGRO                 => 'Reintegro',
            self::RESTITUCION               => 'Restitución',
            self::NOMBRAMIENTO_DEFINITIVO   => 'Nombramiento Definitivo',
            self::ASCENSO                   => 'Ascenso',
            self::INICIO_PERIODO            => 'Inicio del Período',
            self::LICENCIA_CONSEJO          => 'Licencia concedida por el Consejo',
            self::ASUNCION_DEFINITIVA       => 'Asunción Definitiva',
            self::ADENDA                    => 'Adenda al contrato',
            self::CAMBIO_LUGAR              => 'Cambio de Lugar de Trabajo',
            self::TRASPASO_PUESTO           => 'Traspaso de Puesto',
            self::REVISION_CLASIFICACION    => 'Revisión de la Clasificación',
        };
    }

    public function familia(): FamiliaAccionPersonal
    {
        return match ($this) {
            self::INGRESO,
            self::REINTEGRO,
            self::RESTITUCION,
            self::NOMBRAMIENTO_DEFINITIVO,
            self::INICIO_PERIODO => FamiliaAccionPersonal::INGRESO,

            self::TRASLADO,
            self::TRASPASO_PUESTO,
            self::ASCENSO,
            self::ADENDA,
            self::INTERCAMBIO_VOLUNTARIO,
            self::COMISION_CON_REMUNERACION,
            self::COMISION_SIN_REMUNERACION => FamiliaAccionPersonal::CAMBIO_ADMINISTRATIVO,

            self::LICENCIA_SIN_REMUNERACION,
            self::LICENCIA_CONSEJO => FamiliaAccionPersonal::LICENCIAS,

            self::SUBROGACION,
            self::ENCARGO,
            self::ASUNCION_DEFINITIVA => FamiliaAccionPersonal::REEMPLAZO,

            self::INCREMENTO_REMUNERACION,
            self::CAMBIO_OCUPACION,
            self::CAMBIO_LUGAR,
            self::REVISION_CLASIFICACION => FamiliaAccionPersonal::PUESTO_REMUNERACION,

            self::SANCION  => FamiliaAccionPersonal::REGIMEN_DISCIPLINARIO,
            self::CESACION => FamiliaAccionPersonal::CESACION,
        };
    }

    /**
     * ¿Se registra desde «Nueva acción de personal»?
     *
     * La subrogación y el encargo no: nacen en su propia pantalla, que crea a la
     * vez la fila de `subrogaciones` de la que depende quién firma. Por la API
     * genérica salía una acción sin esa fila, que al registrarse no activaba
     * nada (hallazgo del 2026-10-09).
     */
    public function seCreaDesdeElFormulario(): bool
    {
        // El reintegro tampoco: nace de la ausencia que cierra —el botón de
        // «Ausencias y reemplazos» o el comando diario—, porque sin ella no
        // sabe qué cerrar (fase 2.4).
        //
        // Y la sanción, desde la fase 2.5: la impone el sumario de
        // Disciplinario, con su falta, su porcentaje o sus días. A mano se
        // sancionaba sin sumario.
        //
        // Ni el nombramiento definitivo (fase 3.2): nace del período de prueba,
        // en el comando diario o en su pantalla, al cumplirse los tres meses.
        //
        // Ni la asunción definitiva (fase 4.1b): nace del cese del Prefecto.
        //
        // Ni el traspaso de puesto (fase 7.1a) ni la revisión de la
        // clasificación (7.1b): nacen en Estructura, en un lote con un acto por
        // ocupante, porque lo que cambia es el puesto.
        return ! in_array($this, [
            self::SUBROGACION, self::ENCARGO, self::REINTEGRO, self::SANCION, self::NOMBRAMIENTO_DEFINITIVO,
            self::ASUNCION_DEFINITIVA, self::TRASPASO_PUESTO, self::REVISION_CLASIFICACION,
        ], true);
    }

    /**
     * Los actos de una autoridad electa (fase 4.1).
     *
     * No los emite una autoridad nominadora —nacen de la credencial del CNE o
     * de una resolución del Consejo—, así que llevan su propia numeración (AU)
     * y no llevan firmantes. Desde el 2026-11-26 se registran en la pestaña
     * «Autoridades electas» y no en el formulario general.
     */
    public function esDeAutoridadElecta(): bool
    {
        return in_array($this, [
            self::INICIO_PERIODO, self::LICENCIA_CONSEJO, self::ASUNCION_DEFINITIVA,
        ], true);
    }

    /**
     * ¿La ofrece y la corrige el formulario de «Nueva acción de personal»?
     *
     * No es lo mismo que `seCreaDesdeElFormulario()`, que responde si el
     * endpoint acepta esa clase: hasta el 2026-11-26 las dos preguntas tenían
     * la misma respuesta y por eso bastaba un método. Ahora no. El inicio del
     * período y la licencia del Consejo **se siguen creando por el mismo
     * endpoint** —la pestaña de autoridades manda `clase` igual que el
     * formulario—, pero el formulario general ya no los ofrece ni los corrige:
     * compartirlo con el régimen LOSEP es lo que produjo cuatro de los
     * defectos de la prueba de ese día, el peor un callejón sin salida.
     */
    public function seOfreceEnElFormularioGeneral(): bool
    {
        return $this->seCreaDesdeElFormulario() && ! $this->esDeAutoridadElecta();
    }

    /**
     * El ingreso es la única clase que se registra a quien todavía no tiene
     * vínculo: es la que lo crea. Todas las demás exigen uno vigente.
     */
    public function requiereVinculo(): bool
    {
        // Quien vuelve por sentencia tampoco tiene vínculo: la cesación lo
        // cerró (fase 2.6). Ni la autoridad electa que empieza su primer
        // período (fase 4.1); la reelegida sí lo tiene, el que termina.
        return ! in_array($this, [self::INGRESO, self::RESTITUCION, self::INICIO_PERIODO], true);
    }

    /**
     * Las causales que se eligen en el formulario: los subtipos de la clase con
     * el mismo valor.
     *
     * - Cesación: los de Cesación de Funciones, menos la destitución y el visto
     *   bueno, que nacen en Disciplinario con su procedimiento detrás (diseño,
     *   4.3; fase 2.1).
     * - Licencia sin remuneración: las de LOSEP Art. 28, y la transitoria de
     *   obreros y autoridades (diseño, 4.4; fase 2.2).
     *
     * @return list<SubtipoMovimientoPersonal>
     */
    public function causales(): array
    {
        return match ($this) {
            self::CESACION => array_values(array_filter(
                TipoMovimientoPersonal::CESACION_FUNCIONES->subtiposPermitidos(),
                fn (SubtipoMovimientoPersonal $c) => $c->seRegistraDesdeElFormulario(),
            )),
            self::LICENCIA_SIN_REMUNERACION => TipoMovimientoPersonal::LICENCIA_SIN_REMUNERACION->subtiposPermitidos(),
            // Las de LOSEP Art. 43 con acción (fase 2.5). La genérica de antes
            // queda fuera: no dice cuál.
            self::SANCION => [
                SubtipoMovimientoPersonal::AMONESTACION_ESCRITA,
                SubtipoMovimientoPersonal::SANCION_PECUNIARIA,
                SubtipoMovimientoPersonal::SUSPENSION_SIN_REMUNERACION,
            ],
            // Revalorización, reclasificación y ubicación (fase 7.1b).
            self::REVISION_CLASIFICACION => TipoMovimientoPersonal::REVISION_CLASIFICACION->subtiposPermitidos(),
            // Por elección o por designación del Consejo (2026-10-20).
            self::INICIO_PERIODO => TipoMovimientoPersonal::INICIO_PERIODO->subtiposPermitidos(),
            default        => [],
        };
    }

    public function requiereCausal(): bool
    {
        return $this->causales() !== [];
    }

    /**
     * ¿Se puede registrar a quien tiene este nombramiento vigente?
     *
     * Con causal, decide la causal. Sin ella, en una clase que la exige, basta
     * con que alguna aplique: es la pregunta que hace el selector antes de que
     * se elija una.
     *
     * Falso en el ingreso, que no depende del nombramiento sino de no tener
     * vínculo, y en las clases que no se crean desde el formulario: quién puede
     * subrogar lo decide su propio módulo.
     */
    public function elegiblePara(
        TipoNombramiento $nombramiento,
        ?SubtipoMovimientoPersonal $causal = null
    ): bool {
        if (! $this->seCreaDesdeElFormulario()) {
            return false;
        }

        // Sin vínculo, la clase no depende del nombramiento. La única que se le
        // registra también a quien tiene uno es el inicio del período: la
        // autoridad reelegida (fase 4.1).
        if (! $this->requiereVinculo()) {
            return $this === self::INICIO_PERIODO && $nombramiento === TipoNombramiento::ELECCION_POPULAR;
        }

        if ($this->requiereCausal()) {
            $candidatas = $causal ? [$causal] : $this->causales();

            foreach ($candidatas as $candidata) {
                if (in_array($candidata, $this->causales(), true) && $candidata->elegiblePara($nombramiento)) {
                    return true;
                }
            }

            return false;
        }

        [$tipo, $subtipo] = $this->tipoYSubtipo($nombramiento);

        return $subtipo
            ? $subtipo->elegiblePara($nombramiento)
            : $tipo->elegiblePara($nombramiento);
    }

    /**
     * Los nombramientos que pueden recibir esta clase, en el orden del enum.
     * Vacía en el ingreso —que no depende del nombramiento sino de no tener
     * vínculo— y en las que no se crean desde el formulario.
     *
     * @return list<TipoNombramiento>
     */
    public function nombramientosElegibles(): array
    {
        return array_values(array_filter(
            TipoNombramiento::cases(),
            fn (TipoNombramiento $n) => $this->elegiblePara($n)
        ));
    }

    /**
     * Con qué tipo y subtipo se guarda una acción de esta clase.
     *
     * El traslado es el único que depende del nombramiento: Talento Humano lo
     * registraba como «Traspaso» en los permanentes y como «Prestación de
     * servicios» en los demás, y las dos filas siguen operando así —mismo
     * efecto, misma reubicación— hasta que el traslado tenga su propia regla
     * (fase 3 del diseño).
     *
     * @return array{0: TipoMovimientoPersonal, 1: ?SubtipoMovimientoPersonal}
     */
    public function tipoYSubtipo(
        ?TipoNombramiento $nombramiento = null,
        ?SubtipoMovimientoPersonal $causal = null
    ): array {
        return match ($this) {
            self::INGRESO => [TipoMovimientoPersonal::INGRESO, null],

            self::TRASLADO => $nombramiento === TipoNombramiento::PERMANENTE
                ? [TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO, SubtipoMovimientoPersonal::TRASPASO]
                : [TipoMovimientoPersonal::PRESTACION_SERVICIOS, null],

            self::INTERCAMBIO_VOLUNTARIO => [
                TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO,
                SubtipoMovimientoPersonal::TRASLADO_ADMINISTRATIVO,
            ],
            self::COMISION_CON_REMUNERACION => [
                TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO,
                SubtipoMovimientoPersonal::COMISION_CON_REMUNERACION,
            ],
            self::COMISION_SIN_REMUNERACION => [
                TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO,
                SubtipoMovimientoPersonal::COMISION_SIN_REMUNERACION,
            ],

            self::LICENCIA_SIN_REMUNERACION => [TipoMovimientoPersonal::LICENCIA_SIN_REMUNERACION, $causal],

            self::SUBROGACION,
            self::ENCARGO => [TipoMovimientoPersonal::SUBROGACION, null],

            self::INCREMENTO_REMUNERACION => [TipoMovimientoPersonal::INCREMENTO_REMUNERACION, null],
            self::CAMBIO_OCUPACION        => [TipoMovimientoPersonal::CAMBIO_DENOMINACION, null],

            self::SANCION => [TipoMovimientoPersonal::REGIMEN_DISCIPLINARIO, $causal],
            self::CESACION => [TipoMovimientoPersonal::CESACION_FUNCIONES, $causal],
            self::REINTEGRO => [TipoMovimientoPersonal::REINTEGRO, null],
            self::RESTITUCION => [TipoMovimientoPersonal::RESTITUCION, null],
            self::NOMBRAMIENTO_DEFINITIVO => [TipoMovimientoPersonal::NOMBRAMIENTO_DEFINITIVO, null],
            self::ASCENSO => [TipoMovimientoPersonal::ASCENSO, null],
            self::INICIO_PERIODO => [TipoMovimientoPersonal::INICIO_PERIODO, $causal],
            self::LICENCIA_CONSEJO => [TipoMovimientoPersonal::LICENCIA_CONSEJO, null],
            self::ASUNCION_DEFINITIVA => [TipoMovimientoPersonal::ASUNCION_DEFINITIVA, null],
            self::ADENDA => [TipoMovimientoPersonal::ADENDA, null],
            self::CAMBIO_LUGAR => [TipoMovimientoPersonal::CAMBIO_LUGAR, null],
            self::TRASPASO_PUESTO => [TipoMovimientoPersonal::TRASPASO_PUESTO, null],
            self::REVISION_CLASIFICACION => [TipoMovimientoPersonal::REVISION_CLASIFICACION, $causal],
        };
    }

    /**
     * La clase de una acción ya guardada, a partir de su tipo y su subtipo
     * efectivo. Null solo si el tipo no tiene clase: hasta la fase 1.2 era la
     * bitácora del expediente, que desde entonces vive en `eventos_vinculo`.
     *
     * La subrogación devuelve SUBROGACION: si es un encargo solo lo sabe la fila
     * de `subrogaciones`, así que `SubrogacionService` fija la clase al crear la
     * acción y la migración la rellenó desde esa fila.
     *
     * Los tipos planos antiguos se resuelven por su subtipo equivalente, igual
     * que el resto del módulo los opera: el `traslado` plano es hoy un traslado
     * administrativo —entre instituciones— y por eso cae en el intercambio.
     */
    public static function desde(
        ?TipoMovimientoPersonal $tipo,
        ?SubtipoMovimientoPersonal $subtipo
    ): ?self {
        // Toda causal de cesación —las de la tabla 4.3 y las que vengan— es una
        // cesación: se pregunta por la regla y no por la lista, que en la fase
        // 2.1 creció de seis a quince.
        if ($subtipo?->cierraVinculo()) {
            return self::CESACION;
        }

        if ($subtipo?->esLicenciaSinRemuneracion()) {
            return self::LICENCIA_SIN_REMUNERACION;
        }

        if (in_array($subtipo, TipoMovimientoPersonal::REVISION_CLASIFICACION->subtiposPermitidos(), true)) {
            return self::REVISION_CLASIFICACION;
        }

        // Por elección o por designación del Consejo (2026-10-20).
        if (in_array($subtipo, TipoMovimientoPersonal::INICIO_PERIODO->subtiposPermitidos(), true)) {
            return self::INICIO_PERIODO;
        }

        return match ($subtipo) {
            SubtipoMovimientoPersonal::TRASPASO                  => self::TRASLADO,
            SubtipoMovimientoPersonal::TRASLADO_ADMINISTRATIVO   => self::INTERCAMBIO_VOLUNTARIO,
            SubtipoMovimientoPersonal::COMISION_CON_REMUNERACION => self::COMISION_CON_REMUNERACION,
            SubtipoMovimientoPersonal::COMISION_SIN_REMUNERACION => self::COMISION_SIN_REMUNERACION,
            SubtipoMovimientoPersonal::SANCION_DISCIPLINARIA,
            SubtipoMovimientoPersonal::AMONESTACION_ESCRITA,
            SubtipoMovimientoPersonal::SANCION_PECUNIARIA,
            SubtipoMovimientoPersonal::SUSPENSION_SIN_REMUNERACION => self::SANCION,

            null => match ($tipo) {
                TipoMovimientoPersonal::INGRESO                   => self::INGRESO,
                TipoMovimientoPersonal::PRESTACION_SERVICIOS      => self::TRASLADO,
                TipoMovimientoPersonal::LICENCIA_SIN_REMUNERACION => self::LICENCIA_SIN_REMUNERACION,
                TipoMovimientoPersonal::INCREMENTO_REMUNERACION   => self::INCREMENTO_REMUNERACION,
                TipoMovimientoPersonal::CAMBIO_DENOMINACION       => self::CAMBIO_OCUPACION,
                TipoMovimientoPersonal::SUBROGACION               => self::SUBROGACION,
                // Una cesación o sanción sin subtipo no la crea el sistema desde
                // la taxonomía de dos niveles, pero se reconoce igual.
                TipoMovimientoPersonal::CESACION_FUNCIONES        => self::CESACION,
                TipoMovimientoPersonal::REGIMEN_DISCIPLINARIO     => self::SANCION,
                TipoMovimientoPersonal::REINTEGRO                 => self::REINTEGRO,
                TipoMovimientoPersonal::RESTITUCION               => self::RESTITUCION,
                TipoMovimientoPersonal::NOMBRAMIENTO_DEFINITIVO   => self::NOMBRAMIENTO_DEFINITIVO,
                TipoMovimientoPersonal::ASCENSO                   => self::ASCENSO,
                TipoMovimientoPersonal::INICIO_PERIODO            => self::INICIO_PERIODO,
                TipoMovimientoPersonal::LICENCIA_CONSEJO          => self::LICENCIA_CONSEJO,
                TipoMovimientoPersonal::ASUNCION_DEFINITIVA       => self::ASUNCION_DEFINITIVA,
                TipoMovimientoPersonal::ADENDA                    => self::ADENDA,
                TipoMovimientoPersonal::CAMBIO_LUGAR              => self::CAMBIO_LUGAR,
                TipoMovimientoPersonal::TRASPASO_PUESTO           => self::TRASPASO_PUESTO,
                TipoMovimientoPersonal::REVISION_CLASIFICACION    => self::REVISION_CLASIFICACION,
                default                                           => null,
            },
        };
    }

    // ── Lo que pide el formulario ───────────────────────────────

    /**
     * Situación actual frente a situación propuesta: puesto, unidad, R.M.U. y
     * partida de destino. La pide el ingreso, donde nace el vínculo, y el
     * traslado y el ascenso, que reubican al servidor dentro de él.
     */
    public function pideSituacionPropuesta(): bool
    {
        return in_array($this, [self::INGRESO, self::TRASLADO, self::ASCENSO, self::INICIO_PERIODO], true);
    }

    /**
     * ¿El acto lleva a la persona a un sitio, y tiene que decir a cuál?
     *
     * El ingreso, el traslado y el ascenso: los que proponen una situación,
     * salvo el inicio del período de una autoridad, que no tiene lugar de
     * trabajo que elegir. El cambio de lugar del obrero lo pide por su lado
     * (`ContratoDeTrabajoService`), junto con la ocupación.
     *
     * Era opcional en todos (observación O2 de Talento Humano), y vacío el
     * documento dejaba en blanco el lugar de la situación propuesta.
     */
    public function pideLugarDeTrabajo(): bool
    {
        return $this->pideSituacionPropuesta() && $this !== self::INICIO_PERIODO;
    }

    /**
     * Lo que cambia la adenda del contrato civil (fase 4.2): la unidad y el
     * puesto, el plazo y los honorarios, cada uno si cambia. No es la situación
     * propuesta, que exige el puesto: la adenda puede no tocarlo.
     */
    public function pideAdenda(): bool
    {
        return $this === self::ADENDA;
    }

    /**
     * Qué cambia del contrato de trabajo de un obrero, por adenda (fase 4.3):
     * la ocupación, el lugar o la remuneración. Cada uno tiene su bloque en el
     * formulario. Null en las demás clases.
     */
    public function cambioDelObrero(): ?string
    {
        return match ($this) {
            self::CAMBIO_OCUPACION        => 'ocupacion',
            self::CAMBIO_LUGAR            => 'lugar',
            self::INCREMENTO_REMUNERACION => 'remuneracion',
            default                       => null,
        };
    }

    /**
     * La base legal que imprime la hoja de registro interno de un obrero
     * cuando el acto no tiene causal propia (diseño, 9.15). Null si no hay una
     * que citar.
     */
    public function baseLegalEnElCodigoDelTrabajo(): ?string
    {
        return match ($this) {
            self::INGRESO                 => 'Código del Trabajo, Arts. 11, 14 y 15',
            self::CAMBIO_OCUPACION,
            self::CAMBIO_LUGAR            => 'Código del Trabajo, Art. 192',
            self::INCREMENTO_REMUNERACION => 'Código del Trabajo, Art. 118; contrato colectivo',
            self::SANCION                 => 'Código del Trabajo, Arts. 44 y 64; reglamento interno',
            // Solo el obrero llega aquí: su restitución es el reintegro por
            // despido ineficaz (fase 4.5b).
            self::RESTITUCION             => 'Código del Trabajo, Arts. 195.1 a 195.3',
            default                       => null,
        };
    }

    /**
     * La base legal que la acción de personal imprime en su explicación (diseño,
     * 4.2 y 6.5; fase 6.1). La de la causal, si la tiene, es más precisa —dice
     * la letra del Art. 47 o del 28— y la reemplaza. Null en las clases que no
     * se formalizan con este formulario.
     *
     * El nombramiento hace falta porque hay causales compartidas entre
     * regímenes (fase 4.1c): lo pasa para que la causal elija su norma.
     */
    public function baseLegal(
        ?SubtipoMovimientoPersonal $causal = null,
        ?TipoNombramiento $nombramiento = null
    ): ?string {
        if ($causal?->baseLegal($nombramiento)) {
            return $causal->baseLegal($nombramiento);
        }

        /*
        | La tabla de abajo es la de la LOSEP, y a una autoridad electa la rigen
        | la Constitución y el COOTAD. Sus cinco causales de cesación ya traen
        | la suya, así que aquí solo llega un acto sin causal —uno registrado
        | antes de la fase 4.1—: se queda sin base legal impresa, que es
        | preferible a imprimirle una ley que no le toca.
        */
        if ($nombramiento === TipoNombramiento::ELECCION_POPULAR && $this === self::CESACION) {
            return null;
        }

        // El contrato de servicios ocasionales no es un nombramiento: su base es
        // el Art. 58, no los Arts. 16 a 18 (hallazgo T15 de la tercera prueba).
        if ($nombramiento === TipoNombramiento::SERVICIOS_OCASIONALES && $this === self::INGRESO) {
            return 'LOSEP Art. 58';
        }

        return match ($this) {
            self::INGRESO                   => 'LOSEP Arts. 16 a 18; Reglamento a la LOSEP Art. 19',
            self::NOMBRAMIENTO_DEFINITIVO   => 'LOSEP Art. 17 b.5; Reglamento a la LOSEP Arts. 224 a 227',
            self::REINTEGRO                 => 'LOSEP Art. 32',
            self::RESTITUCION               => 'LOSEP Art. 46',
            self::ASCENSO                   => 'LOSEP Art. 68; Reglamento a la LOSEP Arts. 190 y 191',
            self::TRASLADO                  => 'LOSEP Arts. 35 y 36',
            self::TRASPASO_PUESTO           => 'LOSEP Art. 37; Reglamento a la LOSEP Art. 69',
            self::REVISION_CLASIFICACION    => 'LOSEP Arts. 61 y 62; Reglamento a la LOSEP Arts. 163 y 173',
            self::INTERCAMBIO_VOLUNTARIO    => 'LOSEP Arts. 39 y 40',
            self::COMISION_CON_REMUNERACION => 'LOSEP Art. 30',
            self::COMISION_SIN_REMUNERACION => 'LOSEP Art. 31',
            self::LICENCIA_SIN_REMUNERACION => 'LOSEP Art. 28',
            self::SUBROGACION               => 'LOSEP Art. 126; Reglamento a la LOSEP Art. 270',
            self::ENCARGO                   => 'LOSEP Art. 127; Reglamento a la LOSEP Art. 271',
            self::SANCION                   => 'LOSEP Art. 43; Reglamento a la LOSEP Art. 87',
            self::CESACION                  => 'LOSEP Art. 47',

            /*
            | Las tres de la autoridad electa (fase 4.1c). Antes devolvían null
            | y su constancia salía sin base legal, que es el único documento
            | que Talento Humano firma sin decir de dónde nace el acto.
            |
            | El Art. 51 dice que el Viceprefecto subroga «en los casos
            | expresamente señalados en la ley»; el caso es el Art. 52 núm. 1,
            | y es ese el que se cita.
            */
            self::INICIO_PERIODO            => 'Constitución Art. 252; COOTAD Art. 49',
            self::LICENCIA_CONSEJO          => 'COOTAD Art. 47 s',
            self::ASUNCION_DEFINITIVA       => 'COOTAD Art. 52 núm. 1',

            default                         => null,
        };
    }

    /**
     * La casilla del formulario del Ministerio que marca la acción (diseño,
     * 4.2; fase 6.1). La cesación toma la de su causal; la sanción y las clases
     * que el formulario no nombra van en «Otro», con su nombre.
     */
    public function casilla(?SubtipoMovimientoPersonal $causal = null): CasillaAccionPersonal
    {
        return match ($this) {
            self::INGRESO                   => CasillaAccionPersonal::INGRESO,
            self::NOMBRAMIENTO_DEFINITIVO   => CasillaAccionPersonal::NOMBRAMIENTO,
            self::REINTEGRO                 => CasillaAccionPersonal::REINTEGRO,
            self::RESTITUCION               => CasillaAccionPersonal::RESTITUCION,
            self::ASCENSO                   => CasillaAccionPersonal::ASCENSO,
            self::TRASLADO                  => CasillaAccionPersonal::TRASLADO,
            self::TRASPASO_PUESTO           => CasillaAccionPersonal::TRASPASO,
            self::REVISION_CLASIFICACION    => CasillaAccionPersonal::deLaRevision($causal),
            self::INTERCAMBIO_VOLUNTARIO    => CasillaAccionPersonal::INTERCAMBIO,
            self::COMISION_CON_REMUNERACION,
            self::COMISION_SIN_REMUNERACION => CasillaAccionPersonal::COMISION_SERVICIOS,
            self::LICENCIA_SIN_REMUNERACION => CasillaAccionPersonal::LICENCIA,
            self::SUBROGACION               => CasillaAccionPersonal::SUBROGACION,
            self::ENCARGO                   => CasillaAccionPersonal::ENCARGO,
            self::CESACION                  => CasillaAccionPersonal::deLaCesacion($causal),
            default                         => CasillaAccionPersonal::OTRO,
        };
    }

    /**
     * ¿Lleva el acta de posesión del cargo? Solo lo que pone al servidor en un
     * puesto que ejerce: el ingreso, el ascenso, el nombramiento definitivo y
     * el encargo (diseño, 6.4). El documento la imprimía en todas, también en
     * las sanciones y las cesaciones.
     */
    public function llevaPosesion(): bool
    {
        return in_array($this, [self::INGRESO, self::ASCENSO, self::NOMBRAMIENTO_DEFINITIVO, self::ENCARGO], true);
    }

    /**
     * La credencial del CNE, el acta de posesión y el fin del período: los
     * pide el inicio del período de una autoridad electa [TH 2; fase 4.1].
     */
    public function pideDatosDelPeriodo(): bool
    {
        return $this === self::INICIO_PERIODO;
    }

    /**
     * El acta final del concurso (número y fecha). El ascenso se gana en
     * concurso (LOSEP Art. 68; fase 3.3). El ingreso también la pide, pero solo
     * si es de prueba: eso lo decide su supuesto, no la clase.
     */
    public function pideActaConcurso(): bool
    {
        return $this === self::ASCENSO;
    }

    /**
     * Desde y hasta: las comisiones y, desde la fase 2.2, la licencia sin
     * remuneración, que siempre lleva fechas [TH 16]. Sin ellas la licencia no
     * salía en «Ausencias y reemplazos», que lista por período.
     */
    public function pidePeriodo(): bool
    {
        return in_array($this, [self::LICENCIA_SIN_REMUNERACION, self::LICENCIA_CONSEJO], true)
            || (bool) $this->tipoYSubtipo()[1]?->esComisionDeServicios();
    }

    /**
     * Si la licencia es con o sin remuneración —lo dice la resolución del
     * Consejo— y la causa de la prórroga cuando pasa de los 60 días (fase
     * 4.1b).
     */
    public function pideDatosDeLicenciaDelConsejo(): bool
    {
        return $this === self::LICENCIA_CONSEJO;
    }

    /**
     * La entidad del Estado a la que va el servidor: la comisión de servicios
     * es servir en otra (LOSEP 30 y 31), y el intercambio voluntario es entre
     * instituciones (LOSEP 39). Fase 2.3.
     */
    public function pideInstitucionDestino(): bool
    {
        return in_array($this, [
            self::COMISION_CON_REMUNERACION,
            self::COMISION_SIN_REMUNERACION,
            self::INTERCAMBIO_VOLUNTARIO,
        ], true);
    }

    /**
     * Si la comisión con remuneración es para estudios o eventos: al volver,
     * el servidor debe servir un tiempo igual al de la comisión (LOSEP 30).
     */
    public function admiteParaEstudiosOEventos(): bool
    {
        return $this === self::COMISION_CON_REMUNERACION;
    }

    /** Nombramiento, contrato, plazo y marcación: solo existen en el ingreso. */
    public function pideContratacion(): bool
    {
        return $this === self::INGRESO;
    }

    /**
     * La causa judicial —número, unidad judicial, sentencia y ejecutoría— y
     * las remuneraciones dejadas de percibir [TH N15; fase 2.6]. El puesto y
     * el nombramiento no se piden: vuelve al que tenía.
     */
    public function pideDatosJudiciales(): bool
    {
        return $this === self::RESTITUCION;
    }

    /**
     * A quién le pide el traslado el informe técnico de la UATH, y con él las
     * demás reglas del Art. 35 (fase 3.1): a todos los que lo tienen, que son
     * de la LOSEP. Servicios Profesionales, que no lo es, se cambia de unidad
     * con la adenda de su contrato desde la fase 4.2.
     *
     * @return list<TipoNombramiento>
     */
    public function pideInformeUathPara(): array
    {
        return $this === self::TRASLADO ? $this->nombramientosElegibles() : [];
    }

    /**
     * Si la casilla «Requiere ficha de salud ocupacional» abre marcada. Es el
     * mismo valor que aplica el servicio cuando la petición no lo trae.
     */
    public function dictamenMedicoPorDefecto(?SubtipoMovimientoPersonal $causal = null): bool
    {
        [$tipo, $subtipo] = $this->tipoYSubtipo(null, $causal);

        return $subtipo
            ? $subtipo->requiereDictamenMedicoPorDefecto()
            : $tipo->requiereDictamenMedicoPorDefecto();
    }

    /**
     * Lo que conviene saber antes de llenar el formulario. La regla que
     * describe la valida `MovimientoPersonalService`; el texto viaja con el
     * catálogo para que la pantalla no tenga que repetirla.
     */
    public function aviso(): ?string
    {
        return match (true) {
            $this === self::LICENCIA_SIN_REMUNERACION =>
                'Siempre con fechas, y con el tope de su causal: asuntos particulares hasta '
                    .'60 días al año; estudios de posgrado con 2 años de servicio; cuidado de '
                    .'hijos hasta 12 meses, dentro de los primeros 15 meses de vida.',
            // La regla legal desde la fase 2.3 [TH N5]. La de 2 años de
            // antigüedad y 1 a 6 de duración para las dos venía de la LOIP,
            // anulada por la Corte Constitucional (52-25-IN/25).
            $this === self::COMISION_CON_REMUNERACION =>
                'Con 1 año de servicio a la fecha de inicio, y hasta 2 años. Si es para estudios '
                    .'o eventos, al volver el servidor debe servir un tiempo igual al de la comisión '
                    .'(LOSEP Art. 30).',
            $this === self::COMISION_SIN_REMUNERACION =>
                'Con 1 año de servicio a la fecha de inicio, y hasta 6 años sumados en toda la '
                    .'carrera. Nunca para un puesto del nivel jerárquico superior (LOSEP Art. 31).',
            $this === self::TRASLADO =>
                'A otro puesto vacante de la institución, con igual remuneración y previo informe de la UATH '
                    .'(LOSEP Art. 35), que deja constancia de que el servidor cumple el perfil (Art. 36).',
            $this === self::CAMBIO_OCUPACION =>
                'A otro puesto del catálogo de obreros, con el consentimiento escrito del trabajador: sin él, el '
                    .'cambio equivale a un despido intempestivo (Código del Trabajo, Art. 192). La remuneración '
                    .'puede subir, nunca bajar. Se registra con el número de la adenda firmada.',
            $this === self::CAMBIO_LUGAR =>
                'A otra unidad, en un puesto de la misma denominación, o a otro lugar de trabajo, por adenda '
                    .'firmada por el empleador y el trabajador. La ocupación y la remuneración no cambian.',
            $this === self::INCREMENTO_REMUNERACION =>
                'Un monto nuevo, mayor que el actual: la remuneración del obrero nunca baja. Se registra con '
                    .'el número de la adenda firmada y el dictamen presupuestario.',
            $this === self::ADENDA =>
                'Cambia el contrato de Servicios Profesionales en lo que diga la adenda firmada: la unidad y el '
                    .'puesto, el plazo —dentro del año calendario del contrato— o los honorarios. No lleva acción de '
                    .'personal ni firmantes: el número de la adenda va en el documento firmado.',
            $this === self::ASCENSO =>
                'Al puesto ganado en concurso, de una escala superior a la del que ocupa (LOSEP Art. 68). '
                    .'Entra con nombramiento provisional de prueba por seis meses y su puesto queda reservado: '
                    .'si no supera la prueba, vuelve a él con su remuneración anterior (Art. 17 b.5). '
                    .'A los 65 años ya no se asciende (Art. 81).',
            $this === self::LICENCIA_CONSEJO =>
                'La concede el Consejo Provincial por resolución, con o sin remuneración: hasta 60 días acumulados '
                    .'en el año, prorrogables por enfermedad catastrófica o calamidad doméstica (COOTAD Art. 47 s). '
                    .'Si es del Prefecto y pasa de tres días, se prepara la subrogación por ley del Viceprefecto.',
            $this === self::INICIO_PERIODO =>
                'Del Prefecto o el Viceprefecto electos: rige desde la posesión, con la credencial del CNE, y se '
                    .'cierra solo al terminar el período, de hasta cuatro años. Si fue reelegido, el período nuevo '
                    .'empieza cuando termina el anterior, sin cortar su antigüedad. Si falta el Viceprefecto, el '
                    .'Consejo Provincial lo designa por resolución, de una terna del Prefecto (COOTAD Art. 47 n): '
                    .'termina con el período del Prefecto. No lleva acción de personal ni firmantes.',
            $this === self::RESTITUCION =>
                'Por sentencia ejecutoriada (LOSEP Art. 46): deja sin efecto la cesación que cerró '
                    .'su último nombramiento permanente y lo devuelve al mismo puesto, sin perder la '
                    .'antigüedad. Si lo ocupa un provisional, se le prepara la remoción. Al obrero, por '
                    .'despido ineficaz (Código del Trabajo, Arts. 195.1 a 195.3): basta la providencia que '
                    .'ordena el reintegro inmediato, y vuelve con su contrato y su remuneración.',
            default => null,
        };
    }
}
