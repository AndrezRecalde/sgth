import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { clavesInventario } from '../constants/claves'
import { mantenimientosService } from '../services/mantenimientosService'
import type { FiltrosMantenimientos } from '../services/tipos'

export function useMantenimientos(filtros: FiltrosMantenimientos, page: number) {
  return useQuery({
    queryKey: clavesInventario.mantenimientos.lista(filtros, page),
    queryFn: () => mantenimientosService.listar(filtros, page),
    placeholderData: keepPreviousData,
  })
}

/** Quiénes pueden figurar como técnico: los que registran mantenimientos. */
export function useTecnicosTic(enabled = true) {
  return useQuery({
    queryKey: clavesInventario.mantenimientos.tecnicos,
    queryFn: mantenimientosService.tecnicos,
    staleTime: 1000 * 60 * 10,
    enabled,
  })
}

/**
 * Anular. Desde el 2026-12-18 el mantenimiento se registra al resolver su
 * ticket o en la campaña; aquí solo se anula el registrado por error.
 * Invalida también los equipos (la ficha, el historial y el listado).
 */
export function useMantenimientoMutations() {
  const qc = useQueryClient()
  const invalidar = () => {
    qc.invalidateQueries({ queryKey: clavesInventario.mantenimientos.todos })
    qc.invalidateQueries({ queryKey: clavesInventario.bienes.todos })
  }

  const anular = useMutation({
    mutationFn: ({ id, motivo }: { id: number; motivo: string }) => mantenimientosService.anular(id, motivo),
    onSuccess: () => {
      notificar.exito('Mantenimiento anulado', 'Queda en el historial del equipo con su motivo.')
      invalidar()
    },
    onError: notificar.alFallar('No se pudo anular el mantenimiento'),
  })

  return { anular }
}
