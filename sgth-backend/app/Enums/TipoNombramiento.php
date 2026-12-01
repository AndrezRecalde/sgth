<?php

namespace App\Enums;

enum TipoNombramiento: string
{
    case PERMANENTE              = 'nombramiento_permanente';
    case PROVISIONAL             = 'nombramiento_provisional';
    case SERVICIOS_OCASIONALES   = 'servicios_ocasionales';
    case LIBRE_NOMBRAMIENTO      = 'libre_nombramiento_remocion';
    case CODIGO_TRABAJO          = 'codigo_trabajo';
    case SERVICIOS_PROFESIONALES = 'servicios_profesionales';
    case ELECCION_POPULAR        = 'eleccion_popular';

    public function etiqueta(): string
    {
        return match($this) {
            self::PERMANENTE            => 'Nombramiento Permanente',
            self::PROVISIONAL           => 'Nombramiento Provisional',
            self::SERVICIOS_OCASIONALES => 'Contrato de Servicios Ocasionales',
            self::LIBRE_NOMBRAMIENTO    => 'Libre Nombramiento y Remoción',
            self::CODIGO_TRABAJO        => 'Código del Trabajo',
            self::SERVICIOS_PROFESIONALES => 'Servicios Profesionales',
            self::ELECCION_POPULAR      => 'Elección Popular',
        };
    }

    public function esCodigoTrabajo(): bool
    {
        return $this === self::CODIGO_TRABAJO;
    }

    /**
     * ¿Este vínculo no puede quedarse sin fecha de término?
     *
     * Los contratos de servicios ocasionales y profesionales se pactan con
     * plazo. Hasta el 2026-10-03 la regla vivía en tres sitios con tres
     * listas distintas —la carga inicial pedía plazo al ocasional, reprogramar
     * solo al profesional, el ingreso a ninguno—, así que un ocasional podía
     * quedarse indefinido. Servicios Profesionales, si no se indica, recibe el
     * 31 de diciembre de su año al crearse.
     */
    public function exigePlazo(): bool
    {
        return in_array($this, [self::SERVICIOS_OCASIONALES, self::SERVICIOS_PROFESIONALES], true);
    }

    /**
     * ¿El vínculo nace de un contrato con número? El de servicios ocasionales,
     * el civil de servicios profesionales y el de trabajo del obrero. El
     * nombramiento —permanente, provisional, de libre nombramiento— y la
     * elección popular no: los respalda la acción de personal o la credencial.
     *
     * Hasta el 2026-11-30 el ingreso de un permanente pedía el número de
     * contrato para registrarse, y el formulario le enseñaba la fecha de
     * término del contrato (hallazgo T9 de la tercera prueba).
     */
    public function llevaNumeroDeContrato(): bool
    {
        return in_array($this, [
            self::SERVICIOS_OCASIONALES, self::SERVICIOS_PROFESIONALES, self::CODIGO_TRABAJO,
        ], true);
    }

    /**
     * ¿El plazo se pide ya al preparar la acción, o puede esperar al final?
     *
     * El del ocasional se pide desde el principio: es lo pactado y no hay de
     * dónde deducirlo. Hasta el 2026-11-29 no se exigía hasta el último paso
     * —al aprobar el vínculo, donde `exigePlazo()` lo mira—, así que Talento
     * Humano preparaba, suscribía y registraba la acción para toparse con la
     * falta al final (hallazgo H11).
     *
     * Servicios Profesionales lleva plazo igual, pero si no se indica toma el
     * 31 de diciembre de su año, así que no hay por qué detener el formulario.
     */
    public function exigePlazoAlProponer(): bool
    {
        return $this === self::SERVICIOS_OCASIONALES;
    }

    /**
     * Valor sugerido para 'puede_marcar' (marcación biométrica) al crear un
     * vínculo. Sigue la regla que dio Talento Humano: marcan los nombramientos
     * permanente, provisional y de servicios ocasionales.
     *
     * Es solo el valor por defecto del formulario, nunca una restricción: TH
     * lo edita caso por caso mientras la acción de personal está en borrador
     * —entre los obreros, por ejemplo, algunos marcan y otros no—. Servicios
     * Profesionales es el caso donde el default importa: es un contrato civil
     * sin relación de dependencia y no debería marcar nunca.
     */
    public function puedeMarcarPorDefecto(): bool
    {
        return $this->admiteMarcacion() && in_array($this, [
            self::PERMANENTE,
            self::PROVISIONAL,
            self::SERVICIOS_OCASIONALES,
        ], true);
    }

    /**
     * ¿Esta modalidad puede marcar biométrico, aunque sea de forma excepcional?
     *
     * Tres no admiten marcación en ningún caso, y por motivos distintos:
     *
     *  - **Servicios Profesionales**: contrato civil sin relación de
     *    dependencia. No hay jornada que controlar.
     *  - **Libre Nombramiento y Remoción** y **Elección Popular**: autoridades
     *    y personal de confianza, sin horario sujeto a control biométrico.
     *
     * Es distinto de `puedeMarcarPorDefecto()`, que solo sugiere un valor
     * inicial editable. Esto es una restricción: el formulario deshabilita la
     * casilla y el backend la fuerza a falso, así que no depende de que la
     * pantalla se comporte bien.
     *
     * Los obreros del Código del Trabajo SÍ quedan editables: entre ellos unos
     * marcan y otros no, según indicó Talento Humano.
     */
    public function admiteMarcacion(): bool
    {
        return ! in_array($this, [
            self::SERVICIOS_PROFESIONALES,
            self::LIBRE_NOMBRAMIENTO,
            self::ELECCION_POPULAR,
        ], true);
    }

    /**
     * ¿Este vínculo ocupa una de las plazas del puesto?
     *
     * La plaza es una partida del distributivo. La ocupan los nombramientos
     * —permanente, provisional, libre nombramiento, elección popular— y los
     * obreros del Código del Trabajo, que tienen sus propios puestos.
     *
     * No la ocupan tres modalidades, por motivos distintos:
     *
     *  - **Servicios Profesionales**: contrato civil, sin relación de
     *    dependencia. No hay plaza que ocupar.
     *  - **Servicios Ocasionales**: se financian con gasto corriente y no toman
     *    una plaza del distributivo permanente, así que el puesto sigue vacante
     *    para concurso mientras dure el contrato.
     *  - **Elección Popular** (fase 4.1): el Prefecto y el Viceprefecto no
     *    pasan por el control de plazas. El día del cambio de autoridades el
     *    saliente y el entrante coinciden (diseño, 9.14).
     *
     * Ambas SÍ se asignan a un puesto —de ahí salen las funciones, el EPP y el
     * puesto de la ficha médica ocupacional—, pero no descuentan de `plazas`.
     *
     * Existe como predicado y no como una lista de exclusiones repetida en cada
     * sitio: antes el «no consume plaza» estaba escrito dos veces, en
     * `Puesto::plazasOcupadas()` y en `ContratoServidorService::validarVacante()`,
     * y olvidar uno de los dos no falla ruidosamente — solo cuenta mal.
     */
    public function ocupaPlaza(): bool
    {
        return ! in_array($this, [
            self::SERVICIOS_PROFESIONALES,
            self::SERVICIOS_OCASIONALES,
            self::ELECCION_POPULAR,
        ], true);
    }

    /**
     * ¿Llena la plaza a la vista de Talento Humano? Es `ocupaPlaza()` más la
     * autoridad electa: no pasa por el control de plazas, porque el día del
     * relevo coinciden la saliente y la entrante, pero su plaza no está
     * vacante. Lo usan la Plantilla y las plazas ocupadas del listado de
     * puestos, que cuentan; la validación de vacante sigue con `ocupaPlaza()`.
     */
    public function llenaLaPlaza(): bool
    {
        return $this->ocupaPlaza() || $this === self::ELECCION_POPULAR;
    }

    /**
     * Los valores de las modalidades que no llenan la plaza (`llenaLaPlaza()`),
     * para excluirlas en SQL.
     *
     * @return list<string>
     */
    public static function valoresQueNoLlenanLaPlaza(): array
    {
        return array_values(array_map(
            fn (self $caso) => $caso->value,
            array_filter(self::cases(), fn (self $caso) => ! $caso->llenaLaPlaza())
        ));
    }

    /**
     * ¿Este vínculo cabe en un puesto de ese tipo? (P9 del diseño del Manual de
     * Puestos.)
     *
     * - Los nombramientos, los obreros y las autoridades electas van en
     *   puestos de plantilla: son el distributivo.
     * - Los servicios ocasionales [TH D11] y los profesionales [TH D12] van en
     *   puestos de contrato. Su contrato no ocupa plaza, y en uno de plantilla
     *   sus plazas se contaban como vacantes.
     * - Salvo el reemplazo [TH D13]: quien cubre la ausencia de un servidor
     *   entra al puesto del titular, hace sus funciones y no consume su plaza,
     *   porque queda ligado a la ausencia (`cubre_movimiento_id`). Solo un
     *   ocasional o un profesional puede ser reemplazo
     *   (`MovimientoPersonalService::validarReemplazo()`).
     */
    public function admitePuesto(TipoPuesto $tipo, bool $esReemplazo = false): bool
    {
        return match ($this) {
            self::SERVICIOS_OCASIONALES,
            self::SERVICIOS_PROFESIONALES => $tipo === TipoPuesto::CONTRATO || ($esReemplazo && $tipo === TipoPuesto::PLANTILLA),
            default                       => $tipo === TipoPuesto::PLANTILLA,
        };
    }

    /**
     * El régimen del puesto en que cabe esta modalidad.
     *
     * `puestos.regimen_laboral` es el marco legal del puesto en el
     * distributivo, y solo tiene dos valores: el del Código del Trabajo —el
     * catálogo de obreros— y el de la LOSEP. Un vínculo del Código del Trabajo
     * va en uno de obreros y en ninguno más; todos los demás van en uno de la
     * LOSEP, incluidos el ocasional y los servicios profesionales, que son de
     * contrato pero no son puestos de obrero.
     */
    public function regimenDePuesto(): RegimenLaboral
    {
        return $this === self::CODIGO_TRABAJO
            ? RegimenLaboral::CODIGO_TRABAJO
            : RegimenLaboral::LOSEP;
    }

    /**
     * ¿Cabe esta modalidad en un puesto de ese régimen?
     *
     * Es la otra mitad de `admitePuesto()`: aquella mira el tipo —plantilla o
     * contrato— y esta el régimen. Faltaba, y por eso un servidor LOSEP podía
     * quedar guardado en un puesto de obreros y un obrero en uno de la LOSEP,
     * en el ingreso y en todo lo que mueve el vínculo (hallazgo H13).
     *
     * El reemplazo entra al puesto del titular ausente [TH D13], sea del
     * régimen que sea: ahí manda el puesto que se cubre, no la modalidad con
     * que se contrata a quien lo cubre.
     */
    public function admiteRegimenDePuesto(RegimenLaboral $regimen, bool $esReemplazo = false): bool
    {
        return $esReemplazo || $regimen === $this->regimenDePuesto();
    }

    /**
     * Los valores de los nombramientos que NO ocupan plaza, para las consultas
     * que necesitan excluirlos en SQL.
     *
     * @return list<string>
     */
    public static function valoresSinPlaza(): array
    {
        return array_values(array_map(
            fn (self $caso) => $caso->value,
            array_filter(self::cases(), fn (self $caso) => ! $caso->ocupaPlaza())
        ));
    }

    /**
     * Régimen LOSEP vs Código de Trabajo, según la clasificación ya usada
     * en ContratoServidorService::sincronizarRegimenServidor(): Código de
     * Trabajo y Servicios Profesionales se liquidan bajo régimen de Código
     * de Trabajo; el resto (incluida Elección Popular) es LOSEP.
     */
    public function esLosep(): bool
    {
        return !in_array($this, [self::CODIGO_TRABAJO, self::SERVICIOS_PROFESIONALES], true);
    }

    /**
     * El régimen del vínculo, deducido de su tipo. `servidores.regimen_laboral`
     * es una copia en el servidor que puede quedar desincronizada, como pasó
     * con el puesto (`PlantillaService`): lo que manda es el contrato.
     */
    public function regimen(): RegimenLaboral
    {
        return match ($this) {
            self::CODIGO_TRABAJO          => RegimenLaboral::CODIGO_TRABAJO,
            self::SERVICIOS_PROFESIONALES => RegimenLaboral::SERVICIOS_PROFESIONALES,
            default                       => RegimenLaboral::LOSEP,
        };
    }
}
