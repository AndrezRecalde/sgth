import { useMutation, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { posesionService } from '../services/posesionService'
import type { RegistrarPosesionData } from '../services/movimiento.types'
import type { MovimientoPersonal } from '@/types/api'

/**
 * Lo que dice la notificación. El ocasional no toma posesión: se presenta a
 * laborar, y su registro del contrato no tiene documento que lo imprima. Fuera
 * del plazo no es un éxito sin más: hay que decidir si el vínculo sigue, y va
 * en ámbar (regla 08; revisión de diseño, 2026-12-02).
 */
export function avisoDeLaPosesion(m: Pick<MovimientoPersonal, 'instrumento' | 'posesion_fuera_de_plazo'>) {
  const esContrato = m.instrumento === 'registro_contrato'

  if (m.posesion_fuera_de_plazo) {
    return {
      aviso: true,
      titulo: esContrato ? 'Presentación registrada fuera de plazo' : 'Posesión registrada fuera de plazo',
      mensaje: esContrato
        ? 'Se presentó después del plazo: decida si el contrato sigue.'
        : 'Se registró fuera del plazo para presentarse: decida si el nombramiento sigue.',
    }
  }

  return esContrato
    ? { aviso: false, titulo: 'Presentación registrada', mensaje: 'Queda anotada en la acción.' }
    : { aviso: false, titulo: 'Posesión registrada', mensaje: 'Queda en la acción y la imprime el documento.' }
}

/**
 * Registra la posesión (fase 6.4). Los errores de campo los pinta el modal;
 * el resto —fuera de fecha, ya registrada, sobre sí mismo— va a la
 * notificación.
 */
export function useRegistrarPosesion(esContrato = false) {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: ({ id, ...datos }: { id: number } & RegistrarPosesionData) => posesionService.registrar(id, datos),
    onSuccess: (m) => {
      const { aviso, titulo, mensaje } = avisoDeLaPosesion(m)
      if (aviso) notificar.aviso(titulo, mensaje)
      else notificar.exito(titulo, mensaje)
      qc.invalidateQueries({ queryKey: ['movimiento'] })
      qc.invalidateQueries({ queryKey: ['movimientos'] })
      qc.invalidateQueries({ queryKey: ['bandeja-movimientos'] })
    },
    onError: notificar.alFallar(esContrato ? 'No se pudo registrar la presentación' : 'No se pudo registrar la posesión'),
  })
}
