'use client'

import { useState } from 'react'
import { Alert, Select, Stack } from '@mantine/core'
import { IconInfoCircle, IconUserMinus } from '@tabler/icons-react'
import { DataState, PAGINACION_ES, SgthTable, Toolbar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useDesvinculaciones } from '../hooks/useDesvinculaciones'
import type { FiltrosDesvinculaciones } from '../services/desvinculacionService'
import { DesvinculacionDetalleDrawer } from './DesvinculacionDetalleDrawer'
import { getDesvinculacionesColumns } from './desvinculaciones.columns'

const POR_PAGINA = 15

const ESTADOS = [
  { value: 'abierta', label: 'Abiertas' },
  { value: 'cerrada', label: 'Completas' },
  { value: 'cancelada', label: 'Canceladas' },
  { value: 'todas', label: 'Todas' },
]

/**
 * Lo que pasa después de la salida (diseño, 9.9; fase 7.4a): una
 * desvinculación por cada cese que deja a la persona sin vínculo, con sus
 * pasos. Las abiertas primero.
 */
export function DesvinculacionesPanel() {
  const contained = useContainedInput('sm')
  const [estado, setEstado] = useState<NonNullable<FiltrosDesvinculaciones['estado']>>('abierta')
  const [pagina, setPagina] = useState(1)
  const [verId, setVerId] = useState<number | null>(null)
  const { data, isLoading, error, refetch } = useDesvinculaciones({ estado, page: pagina, per_page: POR_PAGINA })
  const filas = data?.data ?? []

  const columnas = getDesvinculacionesColumns({ onVer: (d) => setVerId(d.id) })

  return (
    <Stack gap="md">
      <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />}>
        Cuando un cese deja a la persona sin vínculo, empieza su desvinculación: la liquidación y la indemnización, que
        marca el Director; la devolución de los bienes, que reciben TIC y, los de Olympo, Activos Fijos y Bodega; la baja
        del usuario, que hace Tecnologías de la Información; el
        certificado laboral y la declaración patrimonial de fin de gestión. Lo que otro módulo registra queda hecho solo.
      </Alert>

      <Toolbar>
        <Select
          label="Estado"
          data={ESTADOS}
          value={estado}
          onChange={(v) => { setEstado((v ?? 'abierta') as typeof estado); setPagina(1) }}
          allowDeselect={false}
          {...contained}
          style={{ minWidth: 200 }}
        />
      </Toolbar>

      <DataState
        loading={isLoading}
        error={error}
        errorTitle="No se pudieron cargar las desvinculaciones"
        onRetry={refetch}
        empty={!filas.length}
        page={pagina}
        emptyProps={{
          icon: IconUserMinus,
          title: 'Sin desvinculaciones',
          // Se abren solas con el cese: lo que se puede hacer es mirar las demás.
          description: estado === 'abierta'
            ? 'Nadie tiene pasos pendientes de su salida. Las completas y las canceladas están en el filtro «Estado».'
            : 'Ninguna desvinculación está en ese estado. Elija «Todas» en el filtro para verlas todas.',
        }}
      >
        <SgthTable
          {...PAGINACION_ES}
          records={filas}
          columns={columnas}
          totalRecords={data?.total ?? 0}
          recordsPerPage={POR_PAGINA}
          page={pagina}
          onPageChange={setPagina}
          minHeight={200}
        />
      </DataState>

      <DesvinculacionDetalleDrawer desvinculacionId={verId} onClose={() => setVerId(null)} />
    </Stack>
  )
}
