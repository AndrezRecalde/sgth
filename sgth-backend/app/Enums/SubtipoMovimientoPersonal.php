<?php

namespace App\Enums;

/**
 * Subtipos de acción de personal. Talento Humano opera con dos niveles: un
 * tipo "paraguas" (Cambio Administrativo, Régimen Disciplinario, Cesación de
 * Funciones) y un subtipo que es el que realmente determina la elegibilidad
 * por tipo de nombramiento y el texto del documento impreso.
 *
 * Confirmado con TH (2026-07-27). Ver TipoMovimientoPersonal::subtiposPermitidos().
 */
enum SubtipoMovimientoPersonal: string
{
    // ── Cambio Administrativo ────────────────────────────────
    case TRASLADO_ADMINISTRATIVO   = 'traslado_administrativo';
    case TRASPASO                  = 'traspaso';
    case COMISION_CON_REMUNERACION = 'comision_con_remuneracion';
    case COMISION_SIN_REMUNERACION = 'comision_sin_remuneracion';

    // ── Régimen Disciplinario ────────────────────────────────
    // Las sanciones de LOSEP Art. 43 que llevan acción (diseño, 4.2; fase 2.5;
    // TH N13). La amonestación verbal no la lleva, y la destitución es una
    // cesación.
    case AMONESTACION_ESCRITA        = 'amonestacion_escrita';
    case SANCION_PECUNIARIA          = 'sancion_pecuniaria';
    case SUSPENSION_SIN_REMUNERACION = 'suspension_sin_remuneracion';
    // La de antes de la fase 2.5, que no decía cuál: queda para el histórico.
    case SANCION_DISCIPLINARIA = 'sancion_disciplinaria';

    // ── Cesación de Funciones ────────────────────────────────
    case RENUNCIA            = 'renuncia';
    case DESTITUCION         = 'destitucion';
    case JUBILACION          = 'jubilacion';
    case INCAPACIDAD         = 'incapacidad';
    case CONTRATO_FINALIZADO = 'contrato_finalizado';
    // Terminación con justa causa de un obrero, resuelta por el Inspector del
    // Trabajo (Art. 172 CT). Es el equivalente de la destitución para el
    // régimen de Código del Trabajo — ver VistoBuenoService.
    case VISTO_BUENO         = 'visto_bueno';
    // Las de la tabla 4.3 del diseño de Acciones de Personal (fase 2.1), cada
    // una con su base legal: LOSEP 47 y Reglamento 105 y 146.
    case REMOCION                   = 'remocion';
    case PERIODO_PRUEBA_NO_SUPERADO = 'periodo_prueba_no_superado';
    case FIN_DEL_PLAZO              = 'fin_del_plazo';
    case TERMINACION_UNILATERAL     = 'terminacion_unilateral';
    case MUTUO_ACUERDO              = 'mutuo_acuerdo';
    case EVALUACION_INSUFICIENTE    = 'evaluacion_insuficiente';
    case RETIRO_VOLUNTARIO          = 'retiro_voluntario';
    case PERDIDA_DERECHOS           = 'perdida_derechos_ciudadania';
    case FALLECIMIENTO              = 'fallecimiento';
    // Las de las autoridades electas (diseño, 9.14; fase 4.1). El fin del
    // período lo registra el sistema en su fecha [TH 1].
    case FIN_DEL_PERIODO            = 'fin_del_periodo';
    case REVOCATORIA_DEL_MANDATO    = 'revocatoria_del_mandato';
    case REMOCION_POR_EL_CONSEJO    = 'remocion_por_el_consejo';
    // Cómo empieza el período (2026-10-20): por elección, con la credencial
    // del CNE, o por designación del Consejo Provincial, de una terna del
    // Prefecto, cuando falta el Viceprefecto (COOTAD Art. 47 n).
    case ELECCION                   = 'eleccion';
    case DESIGNACION_DEL_CONSEJO    = 'designacion_del_consejo';
    // Las del contrato civil de Servicios Profesionales (diseño, 9.10; fase
    // 4.2), con base en el contrato y el Código Civil, no en la LOSEP. El
    // vencimiento del plazo es «Contrato finalizado».
    case TERMINACION_MUTUO_ACUERDO  = 'terminacion_mutuo_acuerdo';
    case TERMINACION_ANTICIPADA     = 'terminacion_anticipada';
    // Las del obrero (diseño, 9.15; fase 4.5), con base en el Código del
    // Trabajo. El visto bueno sigue naciendo en Disciplinario.
    case DESAHUCIO                  = 'desahucio';
    case ACUERDO_DE_PARTES          = 'acuerdo_de_partes';
    case CONCLUSION_DE_OBRA         = 'conclusion_de_obra';
    case PRUEBA_NO_SUPERADA_CT      = 'prueba_no_superada_ct';
    case DESPIDO_INTEMPESTIVO       = 'despido_intempestivo';
    case JUBILACION_CT              = 'jubilacion_ct';
    case RETIRO_VOLUNTARIO_CT       = 'retiro_voluntario_ct';
    case MUERTE_O_INCAPACIDAD       = 'muerte_o_incapacidad';
    case CASO_FORTUITO              = 'caso_fortuito';

    // ── Licencia sin remuneración ────────────────────────────
    // Las causales de LOSEP Art. 28 (diseño, 4.4; fase 2.2), con su tope. Solo
    // para permanentes [TH N9].
    case ASUNTOS_PARTICULARES = 'asuntos_particulares';
    case ESTUDIOS_POSGRADO    = 'estudios_posgrado';
    case SERVICIO_MILITAR     = 'servicio_militar';
    case REEMPLAZO_DIGNATARIO = 'reemplazo_dignatario';
    case CANDIDATURA          = 'candidatura';
    case CUIDADO_HIJOS        = 'cuidado_hijos';
    // Transitoria: los obreros tienen su licencia en su propio régimen (Código
    // del Trabajo), y su bloque todavía no existe. Hasta que llegue conservan
    // la que tenían, sin los topes de la LOSEP (decisión del 2026-10-10). Las
    // autoridades electas la tuvieron hasta la fase 4.1b: ahora tienen la
    // licencia del Consejo, y las suyas de antes quedan en el histórico.
    case SEGUN_SU_REGIMEN     = 'segun_su_regimen';

    // Las de la revisión de la clasificación (LOSEP Arts. 61 y 62; fase 7.1b).
    // Lo que distingue a cada una lo fija la norma técnica del Ministerio del
    // Trabajo [Pendiente: que TH lo confirme]; aquí, lo mínimo de cada una:
    // la revalorización sube el grado y conserva la denominación, la
    // reclasificación cambia la denominación, y la ubicación sitúa el puesto
    // en el grado y la denominación de un manual nuevo.
    case REVALORIZACION       = 'revalorizacion';
    case RECLASIFICACION      = 'reclasificacion';
    case UBICACION            = 'ubicacion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::TRASLADO_ADMINISTRATIVO   => 'Traslado Administrativo',
            self::TRASPASO                  => 'Traspaso',
            self::COMISION_CON_REMUNERACION => 'Comisión de Servicios con Remuneración',
            self::COMISION_SIN_REMUNERACION => 'Comisión de Servicios sin Remuneración',
            self::AMONESTACION_ESCRITA        => 'Amonestación escrita',
            self::SANCION_PECUNIARIA          => 'Sanción pecuniaria administrativa',
            self::SUSPENSION_SIN_REMUNERACION => 'Suspensión temporal sin goce de remuneración',
            self::SANCION_DISCIPLINARIA     => 'Sanción Disciplinaria',
            self::RENUNCIA                  => 'Renuncia',
            self::DESTITUCION               => 'Destitución',
            self::JUBILACION                => 'Jubilación',
            self::INCAPACIDAD               => 'Incapacidad absoluta y permanente',
            self::CONTRATO_FINALIZADO       => 'Contrato Finalizado',
            self::VISTO_BUENO               => 'Visto Bueno',
            self::REMOCION                   => 'Remoción',
            self::PERIODO_PRUEBA_NO_SUPERADO => 'No superar el período de prueba',
            self::FIN_DEL_PLAZO              => 'Terminación por cumplimiento del plazo',
            self::TERMINACION_UNILATERAL     => 'Terminación unilateral',
            self::MUTUO_ACUERDO              => 'Mutuo acuerdo',
            self::EVALUACION_INSUFICIENTE    => 'Evaluación regular o insuficiente',
            self::RETIRO_VOLUNTARIO          => 'Retiro voluntario o compra de renuncia',
            self::PERDIDA_DERECHOS           => 'Pérdida de los derechos de ciudadanía',
            self::FALLECIMIENTO              => 'Fallecimiento',
            self::FIN_DEL_PERIODO            => 'Fin del período',
            self::REVOCATORIA_DEL_MANDATO    => 'Revocatoria del mandato',
            self::REMOCION_POR_EL_CONSEJO    => 'Remoción por el Consejo Provincial',
            self::ELECCION                   => 'Elección',
            self::DESIGNACION_DEL_CONSEJO    => 'Designación del Consejo Provincial',
            self::TERMINACION_MUTUO_ACUERDO  => 'Terminación por mutuo acuerdo',
            self::TERMINACION_ANTICIPADA     => 'Terminación anticipada según el contrato',
            self::DESAHUCIO                  => 'Renuncia (desahucio)',
            self::ACUERDO_DE_PARTES          => 'Acuerdo de las partes',
            self::CONCLUSION_DE_OBRA         => 'Conclusión de la obra o del servicio',
            self::PRUEBA_NO_SUPERADA_CT      => 'No superar el período de prueba',
            self::DESPIDO_INTEMPESTIVO       => 'Despido intempestivo',
            self::JUBILACION_CT              => 'Jubilación',
            self::RETIRO_VOLUNTARIO_CT       => 'Retiro voluntario o compra de renuncia',
            self::MUERTE_O_INCAPACIDAD       => 'Muerte o incapacidad permanente',
            self::CASO_FORTUITO              => 'Caso fortuito o fuerza mayor',
            self::ASUNTOS_PARTICULARES       => 'Asuntos particulares',
            self::ESTUDIOS_POSGRADO          => 'Estudios de posgrado',
            self::SERVICIO_MILITAR           => 'Servicio militar',
            self::REEMPLAZO_DIGNATARIO       => 'Reemplazo de un dignatario electo',
            self::CANDIDATURA                => 'Candidatura a elección popular',
            self::CUIDADO_HIJOS              => 'Cuidado de hijos',
            self::SEGUN_SU_REGIMEN           => 'Según su régimen (Código del Trabajo)',
            self::REVALORIZACION             => 'Revalorización',
            self::RECLASIFICACION            => 'Reclasificación',
            self::UBICACION                  => 'Ubicación',
        };
    }

    /**
     * Base legal de la causal, para el documento y la ayuda del formulario
     * (diseño, 4.3). Null en las que no son de cesación.
     *
     * El régimen importa en las causales compartidas (fase 4.1c): la renuncia
     * y el fallecimiento cierran igual el vínculo de un servidor LOSEP, el
     * período de una autoridad electa y un contrato civil, pero cada uno se
     * rige por su propia norma. Sin el nombramiento se devuelve la de la LOSEP,
     * que es el caso general.
     */
    public function baseLegal(?TipoNombramiento $nombramiento = null): ?string
    {
        if ($propia = $this->baseLegalPorNombramiento()[$nombramiento?->value] ?? null) {
            return $propia;
        }

        return match ($this) {
            self::RENUNCIA                   => 'LOSEP Art. 47 a; Reglamento Art. 102',
            self::REMOCION                   => 'LOSEP Art. 47 e; Reglamento Art. 105',
            self::PERIODO_PRUEBA_NO_SUPERADO => 'LOSEP Art. 17 b.5',
            self::FIN_DEL_PLAZO              => 'Reglamento a la LOSEP Art. 146 a',
            self::TERMINACION_UNILATERAL     => 'Reglamento a la LOSEP Art. 146 f',
            self::MUTUO_ACUERDO              => 'Reglamento a la LOSEP Art. 146 b',
            self::EVALUACION_INSUFICIENTE    => 'Reglamento a la LOSEP Art. 146 g',
            self::DESTITUCION                => 'LOSEP Arts. 47 f y 48',
            self::JUBILACION                 => 'LOSEP Art. 47 j',
            self::RETIRO_VOLUNTARIO          => 'LOSEP Art. 47 i y k; Mandato Constituyente 2',
            self::INCAPACIDAD                => 'LOSEP Art. 47 b',
            self::PERDIDA_DERECHOS           => 'LOSEP Art. 47 d',
            self::FALLECIMIENTO              => 'LOSEP Art. 47 l',
            self::VISTO_BUENO                => 'Código del Trabajo Art. 172',
            self::REVOCATORIA_DEL_MANDATO    => 'Constitución Art. 105',
            self::REMOCION_POR_EL_CONSEJO    => 'COOTAD Arts. 333–336',
            // El período se acaba solo, el día que decía la credencial: no hay
            // artículo que citar, como no lo hay en el plazo de un contrato.
            // Sin esta línea caía en la de su clase, que es la LOSEP Art. 47.
            self::FIN_DEL_PERIODO            => 'El período para el que fue electa la autoridad',
            self::ELECCION                   => 'Constitución Art. 252; COOTAD Art. 49',
            // El contrato es ley para las partes, y solo lo invalida su
            // consentimiento mutuo o una causa legal (Código Civil Art. 1561).
            self::CONTRATO_FINALIZADO        => 'El plazo del contrato',
            self::TERMINACION_MUTUO_ACUERDO  => 'Código Civil Art. 1561',
            self::TERMINACION_ANTICIPADA     => 'La cláusula de terminación del contrato',
            self::DESAHUCIO                  => 'Código del Trabajo, Arts. 184 y 185',
            self::ACUERDO_DE_PARTES          => 'Código del Trabajo, Art. 169 núm. 2',
            self::CONCLUSION_DE_OBRA         => 'Código del Trabajo, Art. 169 núm. 3',
            self::PRUEBA_NO_SUPERADA_CT      => 'Código del Trabajo, Art. 15',
            self::DESPIDO_INTEMPESTIVO       => 'Código del Trabajo, Arts. 185 y 188',
            self::JUBILACION_CT              => 'Código del Trabajo, Art. 216; Mandato Constituyente 2',
            self::RETIRO_VOLUNTARIO_CT       => 'Mandato Constituyente 2, art. 8',
            self::MUERTE_O_INCAPACIDAD       => 'Código del Trabajo, Art. 169 núm. 5',
            self::CASO_FORTUITO              => 'Código del Trabajo, Art. 169 núm. 6',
            self::ASUNTOS_PARTICULARES       => 'LOSEP Art. 28 a',
            self::ESTUDIOS_POSGRADO          => 'LOSEP Art. 28 b',
            self::SERVICIO_MILITAR           => 'LOSEP Art. 28 c',
            self::REEMPLAZO_DIGNATARIO       => 'LOSEP Art. 28 d',
            self::CANDIDATURA                => 'LOSEP Art. 28 e',
            self::CUIDADO_HIJOS              => 'LOSEP Art. 28 f',
            self::AMONESTACION_ESCRITA        => 'LOSEP Art. 43 b',
            self::SANCION_PECUNIARIA          => 'LOSEP Art. 43 c',
            self::SUSPENSION_SIN_REMUNERACION => 'LOSEP Art. 43 d',
            self::DESIGNACION_DEL_CONSEJO     => 'COOTAD, Art. 47 literal n',
            default                          => null,
        };
    }

    /**
     * La base legal de esta causal en los regímenes que no son el de la LOSEP,
     * por el valor del nombramiento (fase 4.1c).
     *
     * Solo la renuncia y el fallecimiento la necesitan, porque son las dos
     * únicas causales que la elección popular y el contrato civil comparten con
     * el régimen LOSEP. Hasta el 2026-11-26 la renuncia de la Prefecta imprimía
     * «LOSEP Art. 47 a; Reglamento Art. 102» y su fallecimiento «LOSEP Art.
     * 47 l»: una ley que no la rige, en un documento que firma Talento Humano.
     *
     * El COOTAD no lista las causales por las que se pierde la dignidad: las
     * trata todas como **ausencia definitiva**, y de ahí salen las dos normas
     * que se citan —el Consejo la declara por resolución y notifica al CNE
     * (Art. 336, inciso final), y el Viceprefecto asume hasta terminar el
     * período (Art. 52 núm. 1)—. La revocatoria y la remoción sí tienen la suya
     * y no pasan por aquí.
     *
     * **Procuraduría Síndica confirmó la cita el 2026-11-27.** Se leyó del
     * texto del COOTAD, no de memoria, y se mandó a confirmar justamente
     * porque sale impresa en la constancia que firma Talento Humano.
     *
     * @return array<string, string>
     */
    public function baseLegalPorNombramiento(): array
    {
        $ausenciaDefinitiva = 'COOTAD Arts. 52 núm. 1 y 336';

        return match ($this) {
            self::RENUNCIA => [
                TipoNombramiento::ELECCION_POPULAR->value => $ausenciaDefinitiva,
            ],
            self::FALLECIMIENTO => [
                TipoNombramiento::ELECCION_POPULAR->value => $ausenciaDefinitiva,
                // El contrato civil no cesa por la LOSEP: se acaba porque se
                // murió quien lo iba a cumplir (fase 4.2).
                TipoNombramiento::SERVICIOS_PROFESIONALES->value => 'El contrato de servicios profesionales',
            ],
            default => [],
        };
    }

    /**
     * ¿Se registra desde el formulario de «Nueva acción de personal»? La
     * destitución y el visto bueno no: tienen un procedimiento previo y solo
     * los crea Disciplinario (diseño, 4.3). Hasta la fase 2.1 se podían
     * registrar a mano, sin sumario ni resolución del Inspector detrás.
     */
    public function seRegistraDesdeElFormulario(): bool
    {
        // Tampoco las sanciones (fase 2.5): las impone el sumario. Ni el fin
        // del período de una autoridad, que lo registra el sistema (fase 4.1).
        return ! in_array($this, [
            self::FIN_DEL_PERIODO,
            self::DESTITUCION,
            self::VISTO_BUENO,
            self::AMONESTACION_ESCRITA,
            self::SANCION_PECUNIARIA,
            self::SUSPENSION_SIN_REMUNERACION,
            self::SANCION_DISCIPLINARIA,
        ], true);
    }

    /**
     * Las causales en que una ocasional embarazada o en lactancia está
     * protegida: la Corte Constitucional (309-16-SEP-CC) condiciona el
     * Art. 146 del Reglamento. La terminación unilateral se bloquea; el fin
     * del plazo se avisa (TH 11).
     */
    public function protegeEmbarazoYLactancia(): bool
    {
        return in_array($this, [self::TERMINACION_UNILATERAL, self::FIN_DEL_PLAZO, self::DESPIDO_INTEMPESTIVO], true);
    }

    /**
     * ¿Vale esta causal para un provisional con ese supuesto (LOSEP 17 b;
     * fases 3.2 y 3.3)? La remoción es del provisional cuyo supuesto terminó, y
     * no superar la prueba, del de prueba. Al ascendido no le vale ninguna de
     * las dos: si no supera la prueba vuelve a su puesto con el reintegro. Sin
     * supuesto —los provisionales de antes de la fase 3.2— valen todas.
     *
     * Es la tabla de `MovimientoPersonalService::validarCausalSegunSupuesto`,
     * aquí para que el catálogo no ofrezca lo que después se rechaza (hallazgo
     * T8 de la tercera prueba).
     */
    public function admiteSupuesto(?SupuestoProvisional $supuesto): bool
    {
        return match (true) {
            $supuesto === null                         => true,
            $this === self::PERIODO_PRUEBA_NO_SUPERADO => $supuesto === SupuestoProvisional::DE_PRUEBA,
            $this === self::REMOCION                   => ! in_array($supuesto, [
                SupuestoProvisional::DE_PRUEBA, SupuestoProvisional::ASCENSO,
            ], true),
            default                                    => true,
        };
    }

    /**
     * Los supuestos del provisional que esta causal no admite: el formulario no
     * se la ofrece a ese provisional.
     *
     * @return list<SupuestoProvisional>
     */
    public function supuestosQueExcluye(): array
    {
        return array_values(array_filter(
            SupuestoProvisional::cases(),
            fn (SupuestoProvisional $supuesto) => ! $this->admiteSupuesto($supuesto),
        ));
    }

    /**
     * Las que no proceden si consta el embarazo o la lactancia: la terminación
     * unilateral de la ocasional (309-16-SEP-CC) y el despido intempestivo de
     * la obrera, que la ley hace ineficaz (Código del Trabajo, Art. 195.1;
     * fase 4.5). El fin del plazo solo se avisa.
     */
    public function seImpideAProtegida(): bool
    {
        return in_array($this, [self::TERMINACION_UNILATERAL, self::DESPIDO_INTEMPESTIVO], true);
    }

    /**
     * ¿La causal necesita el documento que la dispone para suscribirse?
     *
     * El despido intempestivo se ofrecía como una causal más, junto a la
     * renuncia y al acuerdo de partes, y era la única terminación del obrero
     * que compromete una indemnización sin pedir nada que la respalde
     * (observación O4 de Talento Humano). El desahucio lleva el aviso del
     * trabajador; el acuerdo, el acta; y el visto bueno, la resolución del
     * Inspector del Trabajo. Este, el oficio o la resolución de la autoridad
     * nominadora que lo dispone.
     *
     * Va en «Número de resolución», como la adenda del obrero y el documento
     * firmado del contrato civil, y se pide al suscribir.
     *
     * La incapacidad absoluta y permanente, el documento que la declara: así lo
     * respondió Talento Humano el 2026-11-30 (P6), en vez de la ficha del
     * dispensario, que no la declara (hallazgo T4 de la tercera prueba).
     */
    public function pideDocumentoQueLaDispone(): bool
    {
        return $this->documentoQueLaDispone() !== null;
    }

    /**
     * Qué documento la respalda, dicho para completar «Indique el …» y «…
     * N.º»; null si no pide ninguno.
     */
    public function documentoQueLaDispone(): ?string
    {
        return match ($this) {
            self::DESPIDO_INTEMPESTIVO => 'documento que dispone el despido',
            self::INCAPACIDAD          => 'documento que declara la incapacidad',
            default                    => null,
        };
    }

    /** Qué es ese documento, para la ayuda del campo. */
    public function ayudaDelDocumento(): ?string
    {
        return match ($this) {
            self::DESPIDO_INTEMPESTIVO => 'El oficio o la resolución de la autoridad nominadora que dispone la terminación.',
            self::INCAPACIDAD          => 'El documento que declara la incapacidad absoluta y permanente del servidor.',
            default                    => null,
        };
    }

    /**
     * Lo que hay que saber antes de elegir esta causal, o null si nada.
     *
     * La causal se queda —sin ella el reintegro por despido ineficaz no
     * tendría origen, ni el bloqueo por maternidad dónde verse—, pero no
     * puede aparecer en el menú como si fuera una más (observación O4).
     */
    public function avisoAlElegir(): ?string
    {
        return match ($this) {
            self::DESPIDO_INTEMPESTIVO => 'El despido sin causa legal obliga a pagar la indemnización del '
                .'Código del Trabajo, Art. 188, además de la bonificación por desahucio, y compromete '
                .'recursos públicos. Si hay una falta del trabajador, lo que corresponde es el visto bueno '
                .'ante el Inspector del Trabajo (Art. 172), que se tramita desde Régimen Disciplinario.',
            default => null,
        };
    }

    /**
     * Las causales del obrero, con su base en el Código del Trabajo: las de su
     * terminación (fase 4.5) y el visto bueno. La hoja de registro interno
     * imprime su base legal.
     */
    public function esDelCodigoDelTrabajo(): bool
    {
        return in_array($this, [
            self::VISTO_BUENO,
            self::DESAHUCIO,
            self::ACUERDO_DE_PARTES,
            self::CONCLUSION_DE_OBRA,
            self::PRUEBA_NO_SUPERADA_CT,
            self::DESPIDO_INTEMPESTIVO,
            self::JUBILACION_CT,
            self::RETIRO_VOLUNTARIO_CT,
            self::MUERTE_O_INCAPACIDAD,
            self::CASO_FORTUITO,
        ], true);
    }

    /**
     * Las que pagan la bonificación por desahucio, el 25 % de la última
     * remuneración por año de servicio (Código del Trabajo, Art. 185; fase 4.5).
     */
    public function pagaBonificacionPorDesahucio(): bool
    {
        return in_array($this, [self::DESAHUCIO, self::ACUERDO_DE_PARTES, self::DESPIDO_INTEMPESTIVO], true);
    }

    /**
     * La cláusula del contrato colectivo que paga una bonificación por esta
     * terminación, dentro de los topes del Mandato 2 (fase 4.6): la jubilación
     * y el retiro voluntario.
     *
     * @return 'jubilacion'|'retiro'|null
     */
    public function clausulaDelContratoColectivo(): ?string
    {
        return match ($this) {
            self::JUBILACION_CT        => 'jubilacion',
            self::RETIRO_VOLUNTARIO_CT => 'retiro',
            default                    => null,
        };
    }

    /**
     * Elegibilidad por tipo de nombramiento vigente del servidor, según las
     * reglas que dictó Talento Humano:
     * - Cambio administrativo (las cuatro variantes): solo Permanente.
     * - Sanción disciplinaria: Permanente, Provisional, Ocasional, Libre
     *   Nombramiento y, desde el 2026-10-04, obreros (solo la multa).
     * - Cesación por renuncia/destitución/jubilación/incapacidad: Permanente,
     *   Provisional y Ocasional.
     * - Contrato finalizado: exclusivo de Servicios Profesionales, porque es
     *   el vencimiento del contrato civil de un año calendario. Con él, desde
     *   la fase 4.2, sus otras dos terminaciones y el fallecimiento.
     */
    public function elegiblePara(TipoNombramiento $nombramiento): bool
    {
        return in_array($nombramiento, $this->nombramientosElegibles(), true);
    }

    /** @return list<TipoNombramiento> */
    public function nombramientosElegibles(): array
    {
        // Quienes pueden ser sancionados y cesados por la vía de la LOSEP.
        //
        // Libre Nombramiento y Remoción entró el 2026-09-29: al preguntarle a
        // TH si era correcto que se quedara sin NINGUNA acción de personal
        // disponible —consecuencia de las reglas del 2026-09-28— respondieron
        // que «es similar a un nombramiento ocasional, es decir tener las
        // acciones que tiene este último». Se le da exactamente eso.
        $conSancionYCesacionLosep = [
            TipoNombramiento::PERMANENTE,
            TipoNombramiento::PROVISIONAL,
            TipoNombramiento::SERVICIOS_OCASIONALES,
            TipoNombramiento::LIBRE_NOMBRAMIENTO,
        ];

        return match ($this) {
            self::TRASLADO_ADMINISTRATIVO,
            self::TRASPASO,
            self::COMISION_CON_REMUNERACION,
            self::COMISION_SIN_REMUNERACION => [TipoNombramiento::PERMANENTE],

            // Los obreros entran el 2026-10-04 (TH): la multa de un obrero
            // llega a Financiero con la misma acción que la de un servidor
            // LOSEP. Solo la multa —sin suspensión—, y eso lo vigila
            // DisciplinarioService, que es quien sabe qué sanción es.
            self::SANCION_DISCIPLINARIA => [...$conSancionYCesacionLosep, TipoNombramiento::CODIGO_TRABAJO],

            // Fase 2.5. Al obrero le llegan la multa y, desde la fase 4.4, la
            // amonestación escrita; no se le suspende.
            self::SANCION_PECUNIARIA => [...$conSancionYCesacionLosep, TipoNombramiento::CODIGO_TRABAJO],
            // Y su amonestación escrita desde la fase 4.4, con la hoja de
            // registro interno. Al obrero no se le suspende.
            self::AMONESTACION_ESCRITA => [...$conSancionYCesacionLosep, TipoNombramiento::CODIGO_TRABAJO],
            self::SUSPENSION_SIN_REMUNERACION => $conSancionYCesacionLosep,

            self::DESTITUCION,
            self::JUBILACION,
            self::INCAPACIDAD,
            self::PERDIDA_DERECHOS => $conSancionYCesacionLosep,

            // La renuncia y el fallecimiento también cierran el período de una
            // autoridad electa (diseño, 9.14; fase 4.1). Y el fallecimiento, el
            // contrato civil (fase 4.2).
            self::RENUNCIA => [...$conSancionYCesacionLosep, TipoNombramiento::ELECCION_POPULAR],
            self::FALLECIMIENTO => [
                ...$conSancionYCesacionLosep, TipoNombramiento::ELECCION_POPULAR, TipoNombramiento::SERVICIOS_PROFESIONALES,
            ],

            // Las propias de la autoridad electa. Las del inicio del período
            // valen para la reelección: quien llega por primera vez no tiene
            // vínculo que revisar.
            self::FIN_DEL_PERIODO,
            self::REVOCATORIA_DEL_MANDATO,
            self::REMOCION_POR_EL_CONSEJO,
            self::ELECCION,
            self::DESIGNACION_DEL_CONSEJO => [TipoNombramiento::ELECCION_POPULAR],

            // La remoción es del provisional cuyo supuesto terminó y del de
            // libre nombramiento (LOSEP 47 e; Reg. 105; TH 8).
            self::REMOCION => [TipoNombramiento::PROVISIONAL, TipoNombramiento::LIBRE_NOMBRAMIENTO],

            // Del provisional de prueba (b.5). Mientras el vínculo no diga el
            // supuesto del provisional (fase 3.2), vale para todo provisional.
            self::PERIODO_PRUEBA_NO_SUPERADO => [TipoNombramiento::PROVISIONAL],

            // Las del Reglamento Art. 146: solo del contrato ocasional.
            self::FIN_DEL_PLAZO,
            self::TERMINACION_UNILATERAL,
            self::MUTUO_ACUERDO,
            self::EVALUACION_INSUFICIENTE => [TipoNombramiento::SERVICIOS_OCASIONALES],

            self::RETIRO_VOLUNTARIO => [TipoNombramiento::PERMANENTE],

            self::ASUNTOS_PARTICULARES,
            self::ESTUDIOS_POSGRADO,
            self::SERVICIO_MILITAR,
            self::REEMPLAZO_DIGNATARIO,
            self::CANDIDATURA,
            self::CUIDADO_HIJOS => [TipoNombramiento::PERMANENTE],

            self::SEGUN_SU_REGIMEN => [TipoNombramiento::CODIGO_TRABAJO],

            self::CONTRATO_FINALIZADO,
            self::TERMINACION_MUTUO_ACUERDO,
            self::TERMINACION_ANTICIPADA => [TipoNombramiento::SERVICIOS_PROFESIONALES],

            // Las del obrero (fase 4.5).
            self::DESAHUCIO,
            self::ACUERDO_DE_PARTES,
            self::CONCLUSION_DE_OBRA,
            self::PRUEBA_NO_SUPERADA_CT,
            self::DESPIDO_INTEMPESTIVO,
            self::JUBILACION_CT,
            self::RETIRO_VOLUNTARIO_CT,
            self::MUERTE_O_INCAPACIDAD,
            self::CASO_FORTUITO => [TipoNombramiento::CODIGO_TRABAJO],

            // Exclusivo de obreros: es el procedimiento del Código del
            // Trabajo, no de la LOSEP.
            self::VISTO_BUENO => [TipoNombramiento::CODIGO_TRABAJO],

            // La revisión de la clasificación: quien recibe acción de personal
            // en un puesto de la escala (fase 7.1b). El obrero sube con el
            // incremento en lote; la autoridad, por ley.
            self::REVALORIZACION,
            self::RECLASIFICACION,
            self::UBICACION => $conSancionYCesacionLosep,
        };
    }

    /**
     * Las dos comisiones de servicios comparten las mismas restricciones de
     * antigüedad (≥ 2 años) y duración (1 a 6 años) — confirmado con TH: la
     * variante con remuneración no es más laxa que la de sin remuneración.
     */
    public function esComisionDeServicios(): bool
    {
        return in_array($this, [
            self::COMISION_CON_REMUNERACION,
            self::COMISION_SIN_REMUNERACION,
        ], true);
    }

    /**
     * Subtipos que reubican al servidor de forma permanente: cambian el puesto
     * y la unidad del vínculo vigente, sin crear uno nuevo — no hay contrato
     * ni nombramiento nuevo, así que el número y la resolución originales se
     * conservan.
     *
     * Solo el traspaso, que es «ocupar otro puesto que ya existe en otra unidad,
     * con la misma remuneración» (TH, 2026-09-28).
     *
     * Las comisiones de servicios quedan fuera a propósito: son ausencias
     * temporales, el servidor conserva su puesto y vuelve a él al terminar.
     *
     * Y el TRASLADO ADMINISTRATIVO salió de aquí el 2026-09-28. Estaba por un
     * malentendido de la figura: se había implementado como un movimiento
     * interno, igual que el traspaso, hasta el punto de que los dos subtipos
     * hacían exactamente lo mismo y solo cambiaba la palabra impresa. TH aclaró
     * que es lo contrario de lo que parecía — un traslado es el intercambio de
     * personal ENTRE INSTITUCIONES públicas, y no cierra el vínculo al salir ni
     * lo crea al entrar—, así que no tiene puesto de destino dentro del GAD que
     * ocupar: reubicarlo movía dentro de la casa a quien se marcha de ella, y
     * exigía un `puesto_destino_id` interno que para esta figura no existe.
     *
     * Queda como acto documental: se registra, se firma y se imprime, sin tocar
     * el vínculo. La institución de destino va por ahora en la explicación del
     * acto, que es texto libre y también se imprime; TH dice que la figura se
     * usa muy rara vez, así que no se le inventó una columna sin un caso real
     * delante.
     */
    public function modificaPuesto(): bool
    {
        return $this === self::TRASPASO;
    }

    /**
     * Subtipos que apartan temporalmente al servidor de su puesto sin tocar el
     * vínculo: la plaza sigue ocupada por él y regresa al vencer el período.
     * Alimentan el listado de ausencias que usa Talento Humano para cubrir el
     * hueco con personal temporal.
     */
    public function esAusenciaTemporal(): bool
    {
        return $this->esComisionDeServicios() || $this->esLicenciaSinRemuneracion();
    }

    /** Las causales de la licencia sin remuneración (fase 2.2). */
    public function esLicenciaSinRemuneracion(): bool
    {
        return in_array($this, TipoMovimientoPersonal::LICENCIA_SIN_REMUNERACION->subtiposPermitidos(), true);
    }

    /**
     * Subtipos que cierran el vínculo laboral vigente del servidor. Todos los
     * de Cesación de Funciones lo hacen; ninguno de los otros grupos.
     */
    public function cierraVinculo(): bool
    {
        return in_array($this, TipoMovimientoPersonal::CESACION_FUNCIONES->subtiposPermitidos(), true);
    }

    /**
     * Valor por defecto de 'requiere_dictamen_medico'. La jubilación lo trae
     * marcado. El resto nace desmarcado, y en todos los casos Talento Humano
     * puede cambiarlo desde el formulario mientras la acción esté en borrador.
     *
     * La incapacidad también lo traía, y su ficha la dejaba sin registrar: el
     * dictamen pedía aptitud, y quien tiene una incapacidad absoluta no es apto
     * (hallazgo T4 de la tercera prueba). La respalda el documento que la
     * declara, no la ficha del dispensario (TH, P6, 2026-11-30). Desde el
     * 2026-12-02 la cesación ya no pide aptitud, solo la ficha cerrada
     * (MovimientoPersonalStateService::validarDictamenMedico).
     */
    public function requiereDictamenMedicoPorDefecto(): bool
    {
        return $this === self::JUBILACION;
    }
}
