'use client'

import { Stack, Text, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { fromDateValueOrNull, hoyIso, toDateValue } from '@/lib/fecha'
import { usePagosDeLaSalida } from '../hooks/useDesvinculaciones'
import {
  devolucionIndemnizacionSchema, type DevolucionIndemnizacionFormData,
} from '../schemas/desvinculacion.schema'

interface Props {
  opened: boolean
  onClose: () => void
  desvinculacionId: number
}

/**
 * La devolución de la indemnización, que levanta la prohibición de reingreso
 * (fase 7.4b). Era un `SgthModal` con los botones en un `Group` a mano, el
 * asterisco fijo y «Registrar» gris hasta escribir tres caracteres, sin decir
 * por qué (revisión de diseño, 2026-12-02).
 */
export function DevolucionIndemnizacionModal({ opened, ...props }: Props) {
  return opened ? <Formulario {...props} /> : null
}

function Formulario({ onClose, desvinculacionId }: Omit<Props, 'opened'>) {
  const contained = useContainedInput()
  const { devolucion } = usePagosDeLaSalida(desvinculacionId)

  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<DevolucionIndemnizacionFormData>({
    resolver: zodResolver(devolucionIndemnizacionSchema),
    defaultValues: { fecha: hoyIso(), documento: '' },
  })
  const { obligatorio } = useCamposObligatorios(devolucionIndemnizacionSchema, control)

  const enviar = (v: DevolucionIndemnizacionFormData) =>
    devolucion.mutateAsync(v).then(onClose).catch((error) =>
      erroresAlFormulario(error, setError, Object.keys(devolucionIndemnizacionSchema.shape), 'No se pudo registrar la devolución'))

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Devolución de la indemnización"
      onSubmit={handleSubmit(enviar)}
      submitLabel="Registrar la devolución"
      submitting={devolucion.isPending}
      size="sm"
    >
      <Stack gap="sm">
        <Text size="sm">Con la devolución registrada, puede reingresar al sector público.</Text>
        <Controller
          name="fecha"
          control={control}
          render={({ field }) => (
            <DatePickerInput
              label="Fecha de la devolución"
              withAsterisk={obligatorio('fecha')}
              valueFormat="DD/MM/YYYY"
              maxDate={hoyIso()}
              error={errors.fecha?.message}
              {...contained}
              value={toDateValue(field.value)}
              onChange={(d) => field.onChange(fromDateValueOrNull(d) ?? '')}
            />
          )}
        />
        <TextInput
          label="Documento"
          description="El depósito o la resolución que la respalda."
          withAsterisk={obligatorio('documento')}
          placeholder="Ej: Depósito 0045871"
          error={errors.documento?.message}
          {...contained}
          {...register('documento')}
        />
      </Stack>
    </FormModal>
  )
}
