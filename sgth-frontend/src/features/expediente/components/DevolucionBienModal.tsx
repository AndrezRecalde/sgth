'use client'

import { Stack, Text, Textarea } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { fromDateValueOrNull, hoyIso, toDateValue } from '@/lib/fecha'
import { useDevolverBien } from '../hooks/useDesvinculaciones'
import { devolucionBienSchema, type DevolucionBienFormData } from '../schemas/desvinculacion.schema'

interface Props {
  desvinculacionId: number
  /** El bien que se devuelve; sin él, el modal está cerrado. */
  bien: { asignacionId: number; bien: string } | null
  onClose: () => void
}

/**
 * La devolución de un bien a cargo de quien sale (fase 7.4a). Era un
 * `SgthModal` con los botones en un `Group` a mano, los campos en `useState` y
 * el asterisco fijo; el 422 solo llegaba a una notificación (revisión de
 * diseño, 2026-12-02).
 */
export function DevolucionBienModal({ desvinculacionId, bien, onClose }: Props) {
  return bien ? <Formulario key={bien.asignacionId} desvinculacionId={desvinculacionId} bien={bien} onClose={onClose} /> : null
}

function Formulario({ desvinculacionId, bien, onClose }: Omit<Props, 'bien'> & { bien: NonNullable<Props['bien']> }) {
  const contained = useContainedInput()
  const devolver = useDevolverBien(desvinculacionId)

  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<DevolucionBienFormData>({
    resolver: zodResolver(devolucionBienSchema),
    defaultValues: { fecha_devolucion: hoyIso(), observaciones: '' },
  })
  const { obligatorio } = useCamposObligatorios(devolucionBienSchema, control)

  const enviar = (v: DevolucionBienFormData) =>
    devolver
      .mutateAsync({ asignacionId: bien.asignacionId, fecha: v.fecha_devolucion, observaciones: v.observaciones || undefined })
      .then(onClose)
      .catch((error) =>
        erroresAlFormulario(error, setError, Object.keys(devolucionBienSchema.shape), 'No se pudo registrar la devolución'))

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Registrar la devolución"
      onSubmit={handleSubmit(enviar)}
      submitLabel="Registrar la devolución"
      submitting={devolver.isPending}
      size="sm"
    >
      <Stack gap="sm">
        <Text size="sm">{bien.bien}</Text>
        <Controller
          name="fecha_devolucion"
          control={control}
          render={({ field }) => (
            <DatePickerInput
              label="Fecha de devolución"
              withAsterisk={obligatorio('fecha_devolucion')}
              valueFormat="DD/MM/YYYY"
              maxDate={hoyIso()}
              error={errors.fecha_devolucion?.message}
              {...contained}
              value={toDateValue(field.value)}
              onChange={(d) => field.onChange(fromDateValueOrNull(d) ?? '')}
            />
          )}
        />
        <Textarea
          label="Observaciones"
          description="El acta de Tecnologías de la Información y el estado en que se recibe."
          withAsterisk={obligatorio('observaciones')}
          autosize
          minRows={2}
          error={errors.observaciones?.message}
          {...contained}
          {...register('observaciones')}
        />
      </Stack>
    </FormModal>
  )
}
