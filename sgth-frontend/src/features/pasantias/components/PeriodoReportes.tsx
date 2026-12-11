'use client'

import { MultiSelect } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Toolbar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { fromDateValueOrNull, toDateValue } from '@/lib/fecha'
import { useModalidades } from '../hooks/useModalidades'
import type { PeriodoPasantias } from '../services/reportesPasantiasService'

/**
 * El período y las modalidades de los reportes. Entran las pasantías que se
 * cruzan con el período; sin modalidades elegidas, todas.
 */
export function PeriodoReportes({ periodo, onCambiar }: { periodo: PeriodoPasantias; onCambiar: (p: PeriodoPasantias) => void }) {
  const compacto = useContainedInput('sm')
  const { data: modalidades = [] } = useModalidades()
  const cambiar = (cambio: Partial<PeriodoPasantias>) => onCambiar({ ...periodo, ...cambio })

  return (
    <Toolbar>
      <DatePickerInput
        label="Desde"
        valueFormat="DD/MM/YYYY"
        {...compacto}
        value={toDateValue(periodo.desde)}
        onChange={(v) => {
          const desde = fromDateValueOrNull(v)
          if (desde) cambiar({ desde })
        }}
      />
      <DatePickerInput
        label="Hasta"
        valueFormat="DD/MM/YYYY"
        minDate={toDateValue(periodo.desde) ?? undefined}
        {...compacto}
        value={toDateValue(periodo.hasta)}
        onChange={(v) => {
          const hasta = fromDateValueOrNull(v)
          if (hasta) cambiar({ hasta })
        }}
      />
      <MultiSelect
        label="Modalidades"
        placeholder={periodo.modalidades.length ? undefined : 'Todas'}
        clearable
        data={modalidades.map((m) => ({ value: m.modalidad, label: m.etiqueta }))}
        {...compacto}
        value={periodo.modalidades}
        onChange={(valores) => cambiar({
          modalidades: modalidades.filter((m) => valores.includes(m.modalidad)).map((m) => m.modalidad),
        })}
      />
    </Toolbar>
  )
}
