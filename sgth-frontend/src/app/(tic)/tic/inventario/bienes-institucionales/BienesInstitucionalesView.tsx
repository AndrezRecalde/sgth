'use client'

import { useState } from 'react'
import { Button } from '@mantine/core'
import { useDebouncedValue } from '@mantine/hooks'
import { IconFileSpreadsheet, IconPackages } from '@tabler/icons-react'
import { DataState, PAGINACION_ES, PageHeader, PageShell, SgthTable } from '@/components/ui'
import { BienInstitucionalDrawer } from '@/features/inventario-ti/components/BienInstitucionalDrawer'
import { BienesInstitucionalesFiltros, type TextosBienesInstitucionales } from '@/features/inventario-ti/components/BienesInstitucionalesFiltros'
import { columnasBienesInstitucionales } from '@/features/inventario-ti/components/bienesInstitucionales.columns'
import { useBienesInstitucionales, useDescargarExcelBienesInstitucionales } from '@/features/inventario-ti/hooks/useBienesInstitucionales'
import type { FiltrosBienesInstitucionales } from '@/features/inventario-ti/services/bienesInstitucionalesService'
import type { BienInstitucional } from '@/types/api'

const RETARDO_BUSQUEDA_MS = 300
const SIN_TEXTOS: TextosBienesInstitucionales = { codigo: '', servidor: '' }

/**
 * «Bienes institucionales» (docs/diseno-bienes-olympo.md, 5.2): todos los
 * bienes del registro de Activos Fijos y Bodega, con su custodio y sus
 * traspasos. Solo consulta: se asignan, traspasan y dan de baja en el sistema
 * financiero.
 */
export function BienesInstitucionalesView() {
  const [page, setPage] = useState(1)
  const [filtros, setFiltros] = useState<FiltrosBienesInstitucionales>({})
  const [textos, setTextos] = useState<TextosBienesInstitucionales>(SIN_TEXTOS)
  const [debounced] = useDebouncedValue(textos, RETARDO_BUSQUEDA_MS)
  const [abierto, setAbierto] = useState<BienInstitucional | null>(null)

  const consulta: FiltrosBienesInstitucionales = {
    ...filtros,
    ...(debounced.codigo.trim() ? { codigo: debounced.codigo.trim() } : {}),
    // El nombre a partir de dos letras; una cédula se busca desde el comienzo.
    ...(debounced.servidor.trim().length >= 2 ? { servidor: debounced.servidor.trim() } : {}),
  }
  const { data, isLoading, isFetching, error, refetch } = useBienesInstitucionales(consulta, page)
  const excel = useDescargarExcelBienesInstitucionales()

  const hayFiltros = textos.codigo.trim() !== '' || textos.servidor.trim() !== ''
    || Object.values(filtros).some((v) => v !== undefined)

  // Cambiar un filtro vuelve a la primera página: la actual del resultado
  // filtrado casi siempre está vacía.
  const cambiar = (cambio: Partial<FiltrosBienesInstitucionales>) => {
    setFiltros((f) => ({ ...f, ...cambio }))
    setPage(1)
  }
  const escribir = (cambio: Partial<TextosBienesInstitucionales>) => {
    setTextos((t) => ({ ...t, ...cambio }))
    setPage(1)
  }
  const limpiar = () => {
    setFiltros({})
    setTextos(SIN_TEXTOS)
    setPage(1)
  }

  return (
    <PageShell>
      <PageHeader
        title="Bienes institucionales"
        description="Todos los bienes del registro de Activos Fijos y Bodega, con su custodio. Solo consulta: se administran en el sistema financiero."
        actions={(
          // Lo que muestra la tabla con sus filtros, todas las páginas (D6).
          <Button
            variant="light"
            leftSection={<IconFileSpreadsheet size={16} />}
            loading={excel.isPending}
            disabled={!data?.total}
            onClick={() => excel.mutate(consulta)}
          >
            Descargar Excel{data?.total ? ` (${data.total})` : ''}
          </Button>
        )}
      />

      <BienesInstitucionalesFiltros
        filtros={filtros}
        textos={textos}
        onTextos={escribir}
        onCambiar={cambiar}
        onLimpiar={limpiar}
        hayFiltros={hayFiltros}
      />

      <DataState
        loading={isLoading}
        error={error}
        errorTitle="No se pudieron cargar los bienes"
        onRetry={() => refetch()}
        empty={!data?.data.length}
        page={page}
        emptyProps={hayFiltros ? {
          icon: IconPackages,
          title: 'Ningún bien coincide con los filtros',
          description: 'Pruebe con otro término o quite alguno de los filtros.',
          action: <Button variant="subtle" onClick={limpiar}>Quitar los filtros</Button>,
        } : {
          icon: IconPackages,
          title: 'El sistema financiero no tiene bienes vigentes',
          description: 'Si esperaba verlos, consulte a Activos Fijos y Bodega.',
        }}
      >
        <SgthTable
          {...PAGINACION_ES}
          records={data?.data ?? []}
          columns={columnasBienesInstitucionales(setAbierto)}
          totalRecords={data?.total ?? 0}
          recordsPerPage={15}
          page={page}
          onPageChange={setPage}
          onRowClick={({ record }) => setAbierto(record)}
          fetching={isFetching && !isLoading}
          minHeight={200}
        />
      </DataState>

      <BienInstitucionalDrawer
        id={abierto?.id ?? null}
        titulo={abierto ? `${abierto.codigo} · ${abierto.nombre}` : undefined}
        onClose={() => setAbierto(null)}
      />
    </PageShell>
  )
}
