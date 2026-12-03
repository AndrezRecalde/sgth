import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import {
  desvinculacionService, type ConceptoIndemnizacion, type EstadoPasoDesvinculacion, type FiltrosDesvinculaciones,
  type PasoDesvinculacion,
} from '../services/desvinculacionService'

/** Las desvinculaciones, por estado y por páginas (fase 7.4a). */
export function useDesvinculaciones(filtros: FiltrosDesvinculaciones) {
  return useQuery({
    queryKey: ['desvinculaciones', 'listado', filtros],
    queryFn: () => desvinculacionService.listar(filtros),
    staleTime: 1000 * 30,
    placeholderData: keepPreviousData,
  })
}

/** Lo que tiene a su cargo quien va a salir, para el aviso al preparar la cesación (D8). */
export function useBienesACargo(servidorId: number) {
  return useQuery({
    queryKey: ['desvinculaciones', 'bienes-a-cargo', servidorId],
    queryFn: () => desvinculacionService.bienesACargo(servidorId),
    staleTime: 1000 * 60,
  })
}

/** Una desvinculación, con sus pasos: los que se leen de su módulo, al día. */
export function useDesvinculacion(id: number | null) {
  return useQuery({
    queryKey: ['desvinculaciones', 'detalle', id],
    queryFn: () => desvinculacionService.obtener(id as number),
    enabled: id !== null,
    staleTime: 0,
  })
}

export function useMarcarPaso(id: number) {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: ({ paso, estado, nota }: { paso: PasoDesvinculacion; estado: EstadoPasoDesvinculacion; nota?: string }) =>
      desvinculacionService.marcar(id, paso, estado, nota),
    onSuccess: (r) => {
      notificar.exito(r.datos.estado === 'cerrada' ? 'Desvinculación completa' : 'Paso actualizado', r.mensaje)
      qc.invalidateQueries({ queryKey: ['desvinculaciones'] })
    },
    onError: notificar.alFallar('No se pudo actualizar el paso'),
  })
}

/** Lo que paga la salida (fase 7.4b): la liquidación, la indemnización y su devolución. */
export function usePagosDeLaSalida(id: number) {
  const qc = useQueryClient()
  const alTerminar = (titulo: string) => (r: { mensaje: string }) => {
    notificar.exito(titulo, r.mensaje)
    qc.invalidateQueries({ queryKey: ['desvinculaciones'] })
    qc.invalidateQueries({ queryKey: ['novedades-nomina'] })
  }

  return {
    confirmar: useMutation({
      mutationFn: () => desvinculacionService.confirmarLiquidacion(id),
      onSuccess: alTerminar('Liquidación confirmada'),
      onError: notificar.alFallar('No se pudo confirmar la liquidación'),
    }),
    indemnizacion: useMutation({
      mutationFn: (datos: { concepto: ConceptoIndemnizacion; monto: number; resolucion: string }) =>
        desvinculacionService.registrarIndemnizacion(id, datos),
      onSuccess: alTerminar('Indemnización registrada'),
      // Lo que es de un campo lo pinta el formulario (`IndemnizacionModal`).
      onError: notificar.alFallarSalvoCampos('No se pudo registrar la indemnización'),
    }),
    devolucion: useMutation({
      mutationFn: (datos: { fecha: string; documento: string }) => desvinculacionService.registrarDevolucion(id, datos),
      onSuccess: alTerminar('Devolución de la indemnización registrada'),
      onError: notificar.alFallarSalvoCampos('No se pudo registrar la devolución de la indemnización'),
    }),
  }
}

export function useDevolverBien(id: number) {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: ({ asignacionId, fecha, observaciones }: { asignacionId: number; fecha: string; observaciones?: string }) =>
      desvinculacionService.devolverBien(id, asignacionId, fecha, observaciones),
    onSuccess: (r) => {
      notificar.exito('Devolución del bien registrada', r.mensaje)
      qc.invalidateQueries({ queryKey: ['desvinculaciones'] })
    },
    // Lo que es de un campo lo pinta el formulario (`DevolucionBienModal`).
    onError: notificar.alFallarSalvoCampos('No se pudo registrar la devolución del bien'),
  })
}
