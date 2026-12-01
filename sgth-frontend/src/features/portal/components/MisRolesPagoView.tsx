'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { Select } from '@mantine/core'
import { IconReceipt2 } from '@tabler/icons-react'
import { AvisoSinFicha, DataState, PageHeader, PageShell, SgthTable, Toolbar } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useTieneFicha } from '@/hooks/useTieneFicha'
import type { MiRolDePagoResumen } from '@/types/api'
import { useMisRolesPago } from '../hooks/useMisRolesPago'
import { mesDelRolTitulo } from '../utils/rolesPago'
import { columnasMisRolesPago } from './misRolesPago.columns'

/**
 * «Mis roles de pago» (docs/analisis-rol-de-pago-olympo.md): los roles que la
 * Dirección Financiera cerró en Olympo, el sistema financiero, desde enero de
 * 2024. El Mensual, el Extra Rol (los fondos de reserva) y el Pago Provisión
 * (los décimos). Se elige el mes —por defecto el más reciente— y se abre cada
 * rol. El selector ofrece solo los meses que tienen roles.
 */
export function MisRolesPagoView() {
  const router = useRouter()
  const tieneFicha = useTieneFicha()
  const compacto = useContainedInput('sm')
  const [mesElegido, setMesElegido] = useState<string | null>(null)
  const { data, isLoading, isFetching, error, refetch } = useMisRolesPago(mesElegido, tieneFicha)

  const abrir = (rol: MiRolDePagoResumen) => router.push(ROUTES.PORTAL.MI_ROL_PAGO(rol.id))

  const cabecera = (
    <PageHeader
      title="Mis roles de pago"
      description="Los que la Dirección Financiera cerró en el sistema financiero, desde enero de 2024"
    />
  )

  if (!tieneFicha) {
    return (
      <PageShell>
        {cabecera}
        <AvisoSinFicha motivo="Los roles de pago se buscan por la cédula de su expediente." />
      </PageShell>
    )
  }

  const meses = data?.meses ?? []
  const roles = data?.roles ?? []

  return (
    <PageShell>
      {cabecera}

      {meses.length > 0 && (
        <Toolbar>
          <Select
            label="Mes"
            data={meses.map((m) => ({ value: m, label: mesDelRolTitulo(`${m}-01`) }))}
            searchable
            nothingFoundMessage="Ningún mes con roles coincide"
            allowDeselect={false}
            {...compacto}
            value={data?.mes ?? null}
            onChange={(v) => v && setMesElegido(v)}
          />
        </Toolbar>
      )}

      <DataState
        loading={isLoading}
        error={error}
        errorTitle="No se pudieron cargar sus roles de pago"
        onRetry={() => refetch()}
        empty={!roles.length}
        emptyProps={meses.length
          ? { icon: IconReceipt2, title: data?.mensaje ?? 'No hay roles de pago este mes' }
          : {
            icon: IconReceipt2,
            title: 'No hay roles de pago a su nombre',
            description: 'Se buscan por su cédula en el sistema financiero, desde enero de 2024. '
              + 'Si ya cobró y no aparecen, consulte a la Dirección Financiera.',
          }}
      >
        <SgthTable
          records={roles}
          columns={columnasMisRolesPago(abrir)}
          onRowClick={({ record }) => abrir(record)}
          fetching={isFetching && !isLoading}
          minHeight={120}
        />
      </DataState>
    </PageShell>
  )
}
