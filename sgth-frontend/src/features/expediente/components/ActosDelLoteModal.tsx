'use client'

import { DataState, ModalFooter, SgthModal, SgthTable } from '@/components/ui'
import { useLoteAccion } from '../hooks/useContratoColectivo'
import { getActosDelLoteColumns } from './actosDelLote.columns'

/**
 * Los actos de un lote, con su estado y su número. Lo abren la pestaña «Actos
 * en lote» y, desde la fase 7.2, la ficha de cualquier acto que nació en uno.
 */
export function ActosDelLoteModal({ loteId, onClose }: { loteId: number | null; onClose: () => void }) {
  const { data, isLoading, error, refetch } = useLoteAccion(loteId)
  const columnas = getActosDelLoteColumns(data?.tipo)

  return (
    // El título dice qué lote, y es una consulta: se cierra con «Cerrar» (regla 06).
    <SgthModal opened={loteId != null} onClose={onClose} title={loteId != null ? `Actos del lote #${loteId}` : 'Actos del lote'} size="xl">
      <DataState loading={isLoading} error={error} errorTitle="No se pudo cargar el lote" onRetry={refetch}>
        <SgthTable
          records={data?.actos ?? []}
          columns={columnas}
          idAccessor="movimiento_id"
          minHeight={120}
          maxHeight={480}
          noRecordsText="El lote no tiene actos."
        />
      </DataState>
      <ModalFooter onCancel={onClose} cancelLabel="Cerrar" sinPrincipal />
    </SgthModal>
  )
}
