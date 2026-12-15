'use client'

import { Stack } from '@mantine/core'
import { DetailList, ModalFooter, SgthDrawer, SgthTable } from '@/components/ui'
import type { PuestoConRelaciones } from '@/types/api'
import { ordenarOcupantes } from '../utils/ocupantesPorModalidad'
import { PuestoOcupantes, PuestoPlazas } from './PuestoOcupacionCeldas'
import { puestoOcupanteColumns } from './puestoOcupante.columns'

type Props = {
  opened: boolean
  onClose: () => void
  /** La fila abierta. Se conserva al cerrar, para que el cajón no se vacíe mientras sale. */
  puesto: PuestoConRelaciones | null
}

/**
 * Quiénes ocupan un puesto, desde «Ver ocupantes» en el menú de la fila: la
 * tabla de puestos solo los cuenta por modalidad. Los ve quien ve la
 * estructura, igual que cuando la columna traía los nombres.
 */
export function PuestoOcupantesDrawer({ opened, onClose, puesto }: Props) {
  const ocupantes = puesto?.ocupantes ?? []
  const descripcion = [puesto?.cargo?.nombre, puesto?.unidad_administrativa?.nombre].filter(Boolean).join(' · ')

  return (
    <SgthDrawer opened={opened} onClose={onClose} title="Ocupantes del puesto" description={descripcion || undefined}>
      {puesto && (
        <Stack gap="md">
          <DetailList
            items={[
              // El mismo resumen de la columna: sus grupos no se parten al final de la línea.
              { label: 'Ocupantes', value: <PuestoOcupantes puesto={puesto} /> },
              { label: 'Plazas', value: <PuestoPlazas puesto={puesto} /> },
            ]}
          />
          <SgthTable records={ordenarOcupantes(ocupantes)} columns={puestoOcupanteColumns} minHeight={0} />
        </Stack>
      )}
      <ModalFooter onCancel={onClose} cancelLabel="Cerrar" sinPrincipal />
    </SgthDrawer>
  )
}
