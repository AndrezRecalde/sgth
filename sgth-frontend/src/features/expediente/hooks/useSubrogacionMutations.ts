import { useMutation, useQueryClient } from '@tanstack/react-query'
import { subrogacionService } from '../services/subrogacionService'
import type { SubrogacionFormData } from '../schemas/subrogacion.schema'
import { laFigura } from '../utils/subrogaciones'
import { notificar } from '@/components/ui'
import type { TipoSubrogacion } from '@/types/api'

/** «Subrogación finalizada» o «Encargo finalizado»: el aviso concuerda con la figura. */
const hecho = (tipo: TipoSubrogacion, femenino: string, masculino: string) =>
  tipo === 'encargo' ? `Encargo ${masculino}` : `Subrogación ${femenino}`

export function useSubrogacionMutations() {
  const qc = useQueryClient()

  /**
   * Una subrogación no vive sola: cada una de estas tres operaciones escribe
   * también en `movimientos_personal` —registrar crea la Acción de Personal que
   * la respalda, y finalizar deja su constancia de cierre anticipado—, así que
   * la bandeja de acciones y el historial del servidor se quedaban mostrando lo
   * de antes hasta que su `staleTime` venciera.
   */
  const invalidar = () => {
    qc.invalidateQueries({ queryKey: ['subrogaciones-vigentes'] })
    // ['movimientos'] es prefijo de ['movimientos', servidorId], así que
    // alcanza también al historial de cada servidor.
    qc.invalidateQueries({ queryKey: ['movimientos'] })
    qc.invalidateQueries({ queryKey: ['bandeja-movimientos'] })
    // El organigrama pinta quién ejerce hoy por subrogación.
    qc.invalidateQueries({ queryKey: ['unidades'] })
    qc.invalidateQueries({ queryKey: ['unidades-todas'] })
  }

  const registrar = useMutation({
    mutationFn: (data: SubrogacionFormData) => subrogacionService.registrar(data),
    onSuccess: (_respuesta, data) => {
      notificar.exito(hecho(data.tipo, 'registrada', 'registrado'))
      invalidar()
    },
    // Los errores por campo los pinta el formulario debajo de cada casilla
    // (regla 07): notificarlos además obliga a leer lo mismo dos veces.
    onError: (error, data) =>
      notificar.alFallarSalvoCampos(`No se pudo registrar ${laFigura(data.tipo)}`)(error),
  })

  /*
  | Las dos reciben la figura de la fila: los avisos decían «Subrogación
  | finalizada» y «La subrogación/encargo fue finalizado» también de un encargo
  | (revisión del 2026-12-07).
  */
  const finalizar = useMutation({
    mutationFn: ({ id }: { id: number; tipo: TipoSubrogacion }) => subrogacionService.finalizar(id),
    onSuccess: (_respuesta, { tipo }) => {
      notificar.exito(hecho(tipo, 'finalizada', 'finalizado'), 'Termina con fecha de hoy.')
      invalidar()
    },
    onError: (error, { tipo }) => notificar.alFallar(`No se pudo finalizar ${laFigura(tipo)}`)(error),
  })

  const cancelar = useMutation({
    mutationFn: ({ id, motivo }: { id: number; tipo: TipoSubrogacion; motivo: string }) =>
      subrogacionService.cancelar(id, motivo),
    onSuccess: (_respuesta, { tipo }) => {
      notificar.exito(hecho(tipo, 'cancelada', 'cancelado'))
      invalidar()
    },
    onError: (error, { tipo }) => notificar.alFallar(`No se pudo cancelar ${laFigura(tipo)}`)(error),
  })

  return { registrar, finalizar, cancelar }
}
