'use client'

import { useMemo } from 'react'
import { Stack, Text } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { formatFecha, fromDateValue, sumarDias, toDateValue } from '@/lib/fecha'
import { getApiErrorMessage, type CampanaDocumentos } from '@/types/api'
import { useAccionesCampana } from '../hooks/useCampanasDocumentos'
import { prorrogarCampanaSchema, type ProrrogarCampanaFormData } from '../schemas/campanaDocumentos.schema'

interface Props {
  campana: CampanaDocumentos | null
  onClose: () => void
}

/** Más días para una campaña abierta (diseño, 7.2). */
export function ProrrogarCampanaModal({ campana, onClose }: Props) {
  return campana ? <Formulario key={campana.id} campana={campana} onClose={onClose} /> : null
}

function Formulario({ campana, onClose }: { campana: CampanaDocumentos; onClose: () => void }) {
  const contained = useContainedInput()
  const { prorrogar } = useAccionesCampana()
  const cierraEl = campana.cierra_el ?? ''
  const esquema = useMemo(() => prorrogarCampanaSchema(cierraEl), [cierraEl])

  const { control, handleSubmit, setError, formState: { errors } } = useForm<ProrrogarCampanaFormData>({
    resolver: zodResolver(esquema),
    defaultValues: { cierra_el: sumarDias(cierraEl, 7) },
  })
  const { obligatorio } = useCamposObligatorios(esquema, control)

  const enviar = async ({ cierra_el }: ProrrogarCampanaFormData) => {
    try {
      await prorrogar.mutateAsync({ id: campana.id, cierraEl: cierra_el })
      onClose()
    } catch (error) {
      // Un cruce con otra campaña (T2) llega como mensaje, no como campo.
      setError('cierra_el', {
        type: 'server',
        message: erroresDeCampo(error)?.cierra_el ?? getApiErrorMessage(error),
      })
    }
  }

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Prorrogar la campaña"
      size="md"
      onSubmit={handleSubmit(enviar)}
      submitLabel="Prorrogar"
      submitting={prorrogar.isPending}
    >
      <Stack gap="sm">
        <Text size="sm" c="dimmed">
          «{campana.nombre}» cierra el {formatFecha(cierraEl)}. Los servidores podrán entregar hasta la nueva fecha.
        </Text>
        <Controller
          name="cierra_el"
          control={control}
          render={({ field }) => (
            <DatePickerInput
              label="Nueva fecha de cierre"
              withAsterisk={obligatorio('cierra_el')}
              valueFormat="DD/MM/YYYY"
              minDate={toDateValue(sumarDias(cierraEl, 1)) ?? undefined}
              error={errors.cierra_el?.message}
              {...contained}
              value={toDateValue(field.value)}
              onChange={(v) => field.onChange(fromDateValue(v))}
            />
          )}
        />
      </Stack>
    </FormModal>
  )
}
