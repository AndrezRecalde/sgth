import { Text } from '@mantine/core'
import type { PasoDeLaDesvinculacion } from '../services/desvinculacionService'

interface Props {
  bienes: NonNullable<PasoDeLaDesvinculacion['bienes_olympo']>
  olympo: PasoDeLaDesvinculacion['olympo']
}

/**
 * Lo que Olympo, el registro de Activos Fijos y Bodega, tiene a nombre de quien
 * sale (docs/diseno-bienes-olympo.md, 5.3). Aquí no tiene acción: lo recibe
 * esa unidad allá, y sale de la lista cuando registra el traspaso. Si Olympo no
 * respondió, se dice: el paso sigue pendiente porque no se sabe.
 */
export function BienesEnOlympo({ bienes, olympo }: Props) {
  return (
    <>
      {bienes.map((b) => (
        <Text key={b.codigo} size="xs">
          {b.nombre} · {b.codigo}{b.codigo_anterior ? ` (anterior ${b.codigo_anterior})` : ''} · {b.categoria}.
          {' '}Lo recibe Activos Fijos y Bodega en Olympo.
        </Text>
      ))}
      {olympo === 'no_responde' && (
        <Text size="xs" c="amber">
          El registro de Activos Fijos y Bodega no respondió: vuelva a abrir la salida más tarde.
        </Text>
      )}
    </>
  )
}
