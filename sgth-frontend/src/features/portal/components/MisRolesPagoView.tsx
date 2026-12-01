'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { MonthPickerInput } from '@mantine/dates'
import { IconReceipt2 } from '@tabler/icons-react'
import { AvisoSinFicha, DataState, PageHeader, PageShell, SgthTable, Toolbar } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useTieneFicha } from '@/hooks/useTieneFicha'
import { fromDateValue } from '@/lib/fecha'
import type { MiRolDePagoResumen } from '@/types/api'
import { useMisRolesPago } from '../hooks/useMisRolesPago'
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
  const conRoles = new Set(meses)
  const roles = data?.roles ?? []

  return (
    <PageShell>
      {cabecera}

      {meses.length > 0 && (
        <Toolbar>
          {/* Los meses van en cuadrícula por año. Solo se pueden elegir los
              que tienen roles: los demás salen apagados, y el calendario no
              pasa del primero ni del último. */}
          <MonthPickerInput
            label="Mes"
            valueFormat="MMMM [de] YYYY"
            minDate={`${meses[meses.length - 1]}-01`}
            maxDate={`${meses[0]}-01`}
            getMonthControlProps={(fecha) => ({ disabled: !conRoles.has(fecha.slice(0, 7)) })}
            {...compacto}
            style={{ minWidth: 200 }}
            value={data?.mes ? `${data.mes}-01` : null}
            onChange={(v) => { if (v) setMesElegido(fromDateValue(v).slice(0, 7)) }}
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
