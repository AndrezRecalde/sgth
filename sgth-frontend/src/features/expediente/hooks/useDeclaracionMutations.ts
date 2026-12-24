import { useMutation, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { declaracionService } from '../services/declaracionService'
import type { DeclaracionFormData } from '../schemas/declaracion.schema'
import { CLAVE_DECLARACIONES } from './useDeclaraciones'

/** El servidor va en cada llamada: la pantalla de todos registra las de varios. */
export function useDeclaracionMutations() {
  const qc = useQueryClient()
  const invalidar = () => qc.invalidateQueries({ queryKey: [CLAVE_DECLARACIONES] })

  const crear = useMutation({
    mutationFn: (data: DeclaracionFormData) => declaracionService.crear(data.servidor_id, data),
    onSuccess: () => {
      notificar.exito('Declaración registrada', 'La declaración juramentada fue registrada.')
      invalidar()
    },
    onError: notificar.alFallarSalvoCampos('No se pudo registrar la declaración'),
  })

  // Antes la edición llamaba al servicio directo y un fallo se tragaba sin
  // aviso; tampoco mostraba que estaba guardando.
  const editar = useMutation({
    mutationFn: ({ id, data }: { id: number; data: DeclaracionFormData }) =>
      declaracionService.editar(data.servidor_id, id, data),
    onSuccess: () => {
      notificar.exito('Declaración actualizada', 'La declaración fue actualizada correctamente.')
      invalidar()
    },
    onError: notificar.alFallarSalvoCampos('No se pudo actualizar la declaración'),
  })

  const eliminar = useMutation({
    mutationFn: ({ servidorId, id }: { servidorId: number; id: number }) =>
      declaracionService.eliminar(servidorId, id),
    onSuccess: () => {
      notificar.exito('Declaración eliminada', 'La declaración fue eliminada.')
      invalidar()
    },
    onError: notificar.alFallar('No se pudo eliminar la declaración'),
  })

  return { crear, editar, eliminar }
}
