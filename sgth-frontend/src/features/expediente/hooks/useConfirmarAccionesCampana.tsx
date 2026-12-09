import { confirmar } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import type { CampanaDocumentos } from '@/types/api'
import { useAccionesCampana } from './useCampanasDocumentos'

/**
 * Cerrar antes de tiempo y eliminar se confirman, con lo que pasa después
 * (diseño, 7.2; D6). Lo usan la lista y el avance.
 */
export function useConfirmarAccionesCampana(alEliminar?: () => void) {
  const { cerrar, eliminar } = useAccionesCampana()

  const confirmarCierre = (c: CampanaDocumentos) => confirmar({
    title: 'Cerrar la campaña ahora',
    message: (
      <>
        «{c.nombre}» iba a cerrar el {formatFecha(c.cierra_el)}. Desde ahora los servidores ya no
        podrán entregar por el Portal. Lo que está por validar se sigue revisando. No se puede reabrir:
        para pedir de nuevo, se crea otra campaña.
      </>
    ),
    confirmLabel: 'Cerrar campaña',
    onConfirm: () => cerrar.mutate(c),
  })

  const confirmarEliminacion = (c: CampanaDocumentos) => confirmar({
    title: 'Eliminar la campaña',
    message: <>Se eliminará «{c.nombre}», que iba a abrir el {formatFecha(c.abre_el)}. Ningún servidor la vio todavía.</>,
    confirmLabel: 'Eliminar',
    destructiva: true,
    onConfirm: () => eliminar.mutate(c, { onSuccess: alEliminar }),
  })

  return { confirmarCierre, confirmarEliminacion }
}
