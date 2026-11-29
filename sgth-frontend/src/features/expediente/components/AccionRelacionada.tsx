'use client'

import { Alert } from '@mantine/core'
import { IconArrowBackUp } from '@tabler/icons-react'
import { formatFecha, sumarDias } from '@/lib/fecha'
import type { MovimientoPersonal } from '@/types/api'
import { ESTADO_LABELS } from '../utils/estadoAccionPersonal'

/**
 * El acto con que se enlaza esta acción:
 * - el reintegro dice qué ausencia cierra y hasta cuándo dura (fase 2.4);
 * - la salida del reemplazo, de qué reintegro nació;
 * - la restitución, qué cesación deja sin efecto por sentencia (fase 2.6);
 * - la remoción del provisional, de qué restitución salió;
 * - y la cesación, si una sentencia la dejó sin efecto.
 *
 * Cualquier otro enlace se nombra sin interpretarlo: decir de más era el
 * hallazgo H14 —el cajón afirmaba un reintegro que no existía—.
 *
 * Sin enlace no pinta nada.
 */
export function AccionRelacionada({ m }: { m: MovimientoPersonal }) {
  const texto = textoDelEnlace(m)
  if (!texto) return null

  return (
    <Alert variant="light" color="ocean" icon={<IconArrowBackUp size={16} />}>
      {texto}
    </Alert>
  )
}

function textoDelEnlace(m: MovimientoPersonal): string | null {
  const restitucion = m.restituida_por
  if (restitucion) {
    // En el obrero, el reintegro por despido ineficaz (fase 4.5b).
    return `Dejada sin efecto por orden judicial: ${restitucion.etiqueta.toLowerCase()}`
      + ` ${restitucion.codigo_registro ?? 'en trámite'} (${ESTADO_LABELS[restitucion.estado].toLowerCase()}).`
  }

  const otro = m.relacionado
  if (!otro) return null

  const codigo = otro.codigo_registro ? ` ${otro.codigo_registro}` : ''

  if (m.clase === 'reintegro') {
    return `Cierra la ${otro.etiqueta ?? 'ausencia'}${codigo}`
      + (m.fecha_efectiva
        ? `: termina el ${formatFecha(sumarDias(m.fecha_efectiva, -1))}, la víspera del regreso.`
        : '.')
  }

  if (m.clase === 'restitucion') {
    return `Deja sin efecto por orden judicial la ${otro.etiqueta?.toLowerCase() ?? 'cesación'}${codigo}`
      + (otro.fecha_efectiva ? `, que rigió desde el ${formatFecha(otro.fecha_efectiva)}.` : '.')
  }

  if (otro.clase === 'restitucion') {
    return `Remoción del provisional: la preparó la restitución${codigo} de quien vuelve a este puesto por sentencia.`
  }

  /*
  | La salida del reemplazo es la cesación que nace del reintegro del titular
  | (`ReintegroService`), y por eso se nombra el reintegro.
  |
  | Hasta aquí este `return` no tenía condición, así que la frase le caía a
  | cualquier acto enlazado y le afirmaba un reintegro que no existe: la
  | asunción definitiva, la subrogación por ley, el reintegro del período de
  | prueba. Se vio en vivo en una asunción definitiva, que decía haber nacido
  | «del reintegro AU-2026-0005» cuando AU-2026-0005 era la cesación por
  | renuncia de la Prefecta y nadie volvía a ningún puesto.
  */
  if (otro.clase === 'reintegro') {
    return `Salida del reemplazo: la preparó el reintegro${codigo} del titular, que vuelve a su puesto.`
  }

  // Los demás enlaces se nombran sin decir qué papel cumplen. El enlace es
  // cierto; qué significa lo cuenta la descripción del propio acto, que para
  // eso se redacta.
  return `Se enlaza con la ${otro.etiqueta?.toLowerCase() ?? 'acción'}${codigo}.`
}
