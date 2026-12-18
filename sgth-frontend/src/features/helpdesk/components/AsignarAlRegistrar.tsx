'use client'

import { Grid, Select, Switch } from '@mantine/core'
import { Controller, useWatch, type Control, type UseFormClearErrors, type UseFormSetValue } from 'react-hook-form'
import { useContainedInput } from '@/hooks/useContainedInput'
import type { RegistroTicketFormData } from '../schemas/ticket.schema'
import type { Opcion } from '../utils/tecnicos'

interface Props {
  control: Control<RegistroTicketFormData>
  setValue: UseFormSetValue<RegistroTicketFormData>
  clearErrors: UseFormClearErrors<RegistroTicketFormData>
  error?: string
  /** Los del área del ticket primero, con lo que tiene cada uno en curso (`tecnicosPorSubunidad`). */
  tecnicos: { group: string; items: Opcion[] }[]
}

/**
 * «Asignarlo ahora a un técnico» (2026-12-14), para quien reparte: el ticket
 * queda asignado y el técnico recibe el aviso, sin pasar por «Sin asignar».
 * Salió de RegistrarTicketModal cuando llegó «Es un mantenimiento» (2026-12-18).
 */
export function AsignarAlRegistrar({ control, setValue, clearErrors, error, tecnicos }: Props) {
  const contained = useContainedInput()
  const asignar = useWatch({ control, name: 'asignar' })

  return (
    <>
      <Grid.Col span={12}>
        <Controller name="asignar" control={control} render={({ field }) => (
          <Switch label="Asignarlo ahora a un técnico" description="Queda asignado y el técnico recibe el aviso, sin pasar por «Sin asignar»"
            checked={field.value} onChange={(e) => {
              field.onChange(e.currentTarget.checked)
              if (!e.currentTarget.checked) setValue('tecnico_id', null)
              clearErrors('tecnico_id')
            }} />
        )} />
      </Grid.Col>
      {asignar && (
        <Grid.Col span={12}>
          <Controller name="tecnico_id" control={control} render={({ field }) => (
            <Select label="Técnico" placeholder="Elija el técnico" withAsterisk searchable {...contained} error={error}
              data={tecnicos}
              value={field.value ? String(field.value) : null} onChange={(v) => field.onChange(v ? Number(v) : null)} />
          )} />
        </Grid.Col>
      )}
    </>
  )
}
