<?php

namespace App\Services\Estructura;

/**
 * El nombre de la unidad a cuyo nombre sale un documento: el que va en el
 * membrete, debajo del nombre oficial de la institución.
 *
 * Es el de la unidad que Estructura marca, tal cual. Los documentos lo
 * escribían a mano, y de tres formas que no eran la de Estructura; si la
 * unidad cambiaba de nombre en el orgánico, los papeles no se enteraban
 * (revisión de los PDF, A2; 2026-12-08).
 *
 * Sin ninguna unidad marcada sale el texto por omisión. Las vistas lo usan
 * también cuando se rinden sueltas, sin que nadie les pase la dependencia.
 */
class DependenciaDelDocumento
{
    /** El que dejó el #782 en la acción de personal. */
    public const TALENTO_HUMANO = 'Talento Humano';

    /** El que llevaban los documentos del viático y el rol de pago. */
    public const FINANCIERA = 'Dirección Financiera';

    public function __construct(
        private readonly FirmanteOrganigramaService $organigrama,
    ) {
    }

    public function talentoHumano(): string
    {
        return $this->organigrama->unidadAnclada('es_unidad_talento_humano')?->nombre
            ?? self::TALENTO_HUMANO;
    }

    public function financiera(): string
    {
        return $this->organigrama->unidadAnclada('es_unidad_financiera')?->nombre
            ?? self::FINANCIERA;
    }
}
