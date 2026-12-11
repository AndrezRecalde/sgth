import { Text } from '@mantine/core'
import { modals } from '@mantine/modals'

interface Opciones {
  title: string
  /** Qué va a pasar exactamente. Nombrar el registro afectado. */
  message: React.ReactNode
  confirmLabel?: string
  cancelLabel?: string
  /** `true` para acciones destructivas: el botón de confirmar se pone en rojo. */
  destructiva?: boolean
  /**
   * Si devuelve una promesa, el diálogo sigue abierto con el botón cargando
   * hasta que se cumple; si falla, vuelve a habilitarse para reintentar o
   * cancelar. Sin promesa, se cierra al instante, como siempre.
   */
  onConfirm: () => unknown
}

/**
 * Diálogo de confirmación para acciones irreversibles.
 *
 * Se usa SIEMPRE en lugar del `confirm()` del navegador o de un modal escrito
 * a mano, para que borrar un servidor y anular un viático se pregunten igual.
 *
 *   confirmar({
 *     title: 'Eliminar extensión',
 *     message: <>Se eliminará la extensión <b>{ext.numero}</b>. No se puede deshacer.</>,
 *     destructiva: true,
 *     onConfirm: () => eliminar.mutate(ext.id),
 *   })
 *
 * Si el paso tarda (aprobar un préstamo), `onConfirm` devuelve la promesa
 * —`mutateAsync`— y el botón muestra la espera: antes el diálogo se cerraba y
 * la fila seguía igual sin ninguna señal (prueba funcional de Tecnologías).
 *
 * Requiere `ModalsProvider`, que ya monta `app/Providers.tsx`.
 */
export function confirmar({
  title,
  message,
  confirmLabel = 'Confirmar',
  cancelLabel = 'Cancelar',
  destructiva = false,
  onConfirm,
}: Opciones) {
  const confirmProps = { color: destructiva ? 'red' : undefined, variant: 'light' as const }
  const cancelProps = { variant: 'default' as const }
  const esperando = (si: boolean) => modals.updateModal({
    modalId: id,
    confirmProps: { ...confirmProps, loading: si },
    cancelProps: { ...cancelProps, disabled: si },
    closeOnClickOutside: !si,
    closeOnEscape: !si,
    withCloseButton: !si,
  })

  const id = modals.openConfirmModal({
    title,
    centered: true,
    radius: 'xl',
    children: (
      <Text size="sm" c="dimmed">
        {message}
      </Text>
    ),
    labels: { confirm: confirmLabel, cancel: cancelLabel },
    confirmProps,
    cancelProps,
    closeOnConfirm: false,
    onConfirm: () => {
      const resultado = onConfirm()
      if (!(resultado instanceof Promise)) {
        modals.close(id)
        return
      }
      esperando(true)
      resultado.then(() => modals.close(id), () => esperando(false))
    },
  })
}
