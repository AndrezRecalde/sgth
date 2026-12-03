'use client'

import { Alert, Text } from '@mantine/core'
import { IconPackages } from '@tabler/icons-react'
import { useBienesACargo } from '../hooks/useDesvinculaciones'

/** Cuánto, en palabras: «1 bien», «3 bienes». */
function cuantos(n: number, uno: string, varios: string): string | null {
  return n === 0 ? null : n === 1 ? `1 ${uno}` : `${n} ${varios}`
}

/** «a», «a y b», «a, b y c». */
function enumerar(partes: string[]): string {
  return partes.length <= 1 ? (partes[0] ?? '') : `${partes.slice(0, -1).join(', ')} y ${partes[partes.length - 1]}`
}

/**
 * Lo que tiene a su cargo quien va a salir, al preparar la cesación
 * (docs/diseno-bienes-olympo.md, 5.3, D8): los equipos de TIC, los préstamos y
 * lo que Olympo tiene a su nombre. Es solo un aviso: la acción se registra
 * igual, porque el cese es un hecho, y los bienes se reciben después en el paso
 * «Devolución de los bienes» de la salida. Sin bienes, no dice nada.
 */
export function AvisoBienesDeLaSalida({ servidorId }: { servidorId: number }) {
  const { data, isError } = useBienesACargo(servidorId)

  // Si la consulta falla, se dice: callar se leía como «no tiene nada a su
  // cargo» justo en una cesación (revisión de diseño, 2026-12-02).
  if (isError) {
    return (
      <Alert variant="light" color="amber" icon={<IconPackages size={16} />}>
        <Text size="sm">
          No se pudo consultar lo que tiene a su cargo. La acción se registra igual: los bienes se reciben
          después, en el paso «Devolución de los bienes» de su salida.
        </Text>
      </Alert>
    )
  }

  if (!data) {
    return null
  }

  const partes = [
    cuantos(data.tic, 'equipo a su cargo en el Inventario TI', 'equipos a su cargo en el Inventario TI'),
    cuantos(data.olympo ?? 0, 'bien en el registro de Activos Fijos y Bodega', 'bienes en el registro de Activos Fijos y Bodega'),
    cuantos(data.prestamos, 'préstamo de TIC sin devolver', 'préstamos de TIC sin devolver'),
  ].filter((p): p is string => p !== null)
  const noRespondio = data.olympo_conectado && data.olympo === null

  if (partes.length === 0 && !noRespondio) {
    return null
  }

  return (
    <Alert variant="light" color="amber" icon={<IconPackages size={16} />}>
      <Text size="sm">
        {partes.length > 0 && <>Tiene {enumerar(partes)}. </>}
        {noRespondio && 'No se pudo consultar el registro de Activos Fijos y Bodega. '}
        La acción se registra igual: los bienes se reciben después, en el paso «Devolución de los bienes» de su salida.
      </Text>
    </Alert>
  )
}
