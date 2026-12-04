'use client'

import { useRouter } from 'next/navigation'
import { IconSchool } from '@tabler/icons-react'
import { DataState, PageHeader, PageShell, SgthTable } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { getColumnasPasantiasPortal } from '@/features/pasantias/components/portal.columns'
import { useMisPasantes } from '@/features/pasantias/hooks/useSeguimiento'

const COLUMNAS = getColumnasPasantiasPortal()

/**
 * «Mis pasantes» (docs/diseno-pasantias.md, 6.5): los estudiantes que tiene a
 * cargo como tutor, con el avance de cada uno. Cada fila abre su asistencia.
 */
export function MisPasantesView() {
  const router = useRouter()
  const { data = [], isLoading, error, refetch } = useMisPasantes()

  return (
    <PageShell>
      <PageHeader
        title="Mis pasantes"
        description="Los estudiantes que tiene a su cargo como tutor. Al terminar cada mes, confirme su asistencia con la hoja de firmas."
      />

      <DataState
        loading={isLoading}
        error={error}
        onRetry={refetch}
        empty={!data.length}
        emptyProps={{
          icon: IconSchool,
          title: 'No tiene estudiantes a su cargo',
          description: 'Aparecen aquí cuando el jefe de la unidad lo designa como tutor.',
        }}
      >
        <SgthTable
          records={data}
          columns={COLUMNAS}
          idAccessor="id"
          onRowClick={({ record }) => router.push(ROUTES.PORTAL.MI_PASANTE(record.id))}
        />
      </DataState>
    </PageShell>
  )
}
