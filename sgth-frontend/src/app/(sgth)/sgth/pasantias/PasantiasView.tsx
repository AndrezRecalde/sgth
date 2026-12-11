'use client'

import { useState } from 'react'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { Button, Group } from '@mantine/core'
import { useDebouncedValue } from '@mantine/hooks'
import { IconFileSpreadsheet, IconPlus, IconSchool } from '@tabler/icons-react'
import { DataState, PAGINACION_ES, PageHeader, PageShell, SgthTable } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { COLUMNAS_PASANTIAS } from '@/features/pasantias/components/pasantias.columns'
import { PasantiasFiltros } from '@/features/pasantias/components/PasantiasFiltros'
import { TarjetasPasantias } from '@/features/pasantias/components/TarjetasPasantias'
import { usePasantias } from '@/features/pasantias/hooks/usePasantias'
import { usePuedeGestionarPasantias } from '@/features/pasantias/hooks/usePuedeGestionarPasantias'
import { useExcelListadoPasantias } from '@/features/pasantias/hooks/useReportesPasantias'
import { POR_PAGINA } from '@/features/pasantias/services/pasantiasService'
import type { FiltrosPasantias } from '@/features/pasantias/services/tiposPasantia'

const RETARDO_BUSQUEDA_MS = 300

/**
 * Los estudiantes de pasantía y prácticas (docs/diseno-pasantias.md, 6.10).
 * Talento Humano los registra; el auditor los consulta. Cada fila abre la ficha.
 */
export function PasantiasView() {
  const router = useRouter()
  const puedeGestionar = usePuedeGestionarPasantias()

  const [buscar, setBuscar] = useState('')
  const [filtros, setFiltros] = useState<FiltrosPasantias>({})
  const [page, setPage] = useState(1)
  const [buscarConRetardo] = useDebouncedValue(buscar.trim(), RETARDO_BUSQUEDA_MS)

  const consulta = { ...filtros, buscar: buscarConRetardo || undefined }
  const { data, isLoading, error, refetch } = usePasantias(consulta, page)
  const excel = useExcelListadoPasantias()
  const hayFiltros = Boolean(buscarConRetardo || Object.values(filtros).some(Boolean))

  const cambiar = (cambio: Partial<FiltrosPasantias>) => {
    setFiltros((f) => ({ ...f, ...cambio }))
    setPage(1)
  }

  const registrar = puedeGestionar && (
    <Button component={Link} href={ROUTES.SGTH.PASANTIA_NUEVA} variant="light" leftSection={<IconPlus size={16} />}>
      Registrar pasantía
    </Button>
  )

  return (
    <PageShell>
      <PageHeader
        title="Pasantías"
        description="Los estudiantes de pasantía y prácticas preprofesionales: de dónde vienen, dónde están y hasta cuándo."
        actions={(
          <Group gap="xs">
            {/* Lo mismo que se ve, con estos filtros y sin paginar. */}
            <Button
              variant="default"
              leftSection={<IconFileSpreadsheet size={16} />}
              loading={excel.isPending}
              onClick={() => excel.mutate(consulta)}
            >
              Excel
            </Button>
            {registrar}
          </Group>
        )}
      />

      <TarjetasPasantias />

      <PasantiasFiltros
        buscar={buscar}
        onBuscar={(texto) => { setBuscar(texto); setPage(1) }}
        filtros={filtros}
        onCambiar={cambiar}
      />

      <DataState
        loading={isLoading}
        error={error}
        onRetry={refetch}
        empty={!data?.data.length}
        emptyProps={{
          icon: IconSchool,
          title: hayFiltros ? 'Ninguna pasantía con esos filtros' : 'Todavía no hay pasantías registradas',
          description: hayFiltros
            ? 'Cambie o quite los filtros.'
            : 'Registre a cada estudiante cuando llegue el oficio de su institución educativa.',
          action: !hayFiltros ? registrar || undefined : undefined,
        }}
      >
        <SgthTable
          {...PAGINACION_ES}
          records={data?.data ?? []}
          columns={COLUMNAS_PASANTIAS}
          idAccessor="id"
          totalRecords={data?.total ?? 0}
          recordsPerPage={POR_PAGINA}
          page={page}
          onPageChange={setPage}
          onRowClick={({ record }) => router.push(ROUTES.SGTH.PASANTIA(record.id))}
        />
      </DataState>
    </PageShell>
  )
}
