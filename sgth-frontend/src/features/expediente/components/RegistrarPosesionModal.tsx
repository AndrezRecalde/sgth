'use client'

import { Stack, Text, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { useMemo } from 'react'
import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { formatFecha, fromDateValueOrNull, hoyIso, toDateValue } from '@/lib/fecha'
import { useRegistrarPosesion } from '../hooks/useRegistrarPosesion'
import { crearPosesionSchema, type PosesionFormData } from '../schemas/posesion.schema'
import type { MovimientoPersonal } from '@/types/api'

interface Props {
  opened: boolean
  movimiento: MovimientoPersonal
  onClose: () => void
}

/**
 * Registrar la posesión (fase 6.4): una sola vez, desde el día en que rige. En
 * el ocasional es el día en que se presentó a laborar, sin lugar: su registro
 * del contrato no tiene documento que lo imprima.
 */
export function RegistrarPosesionModal({ opened, movimiento, onClose }: Props) {
  return opened ? <Formulario movimiento={movimiento} onClose={onClose} /> : null
}

function Formulario({ movimiento, onClose }: Omit<Props, 'opened'>) {
  const contained = useContainedInput()
  const esContrato = movimiento.instrumento === 'registro_contrato'
  const registrar = useRegistrarPosesion(esContrato)
  // «Tenía hasta…» solo si el plazo ya pasó; decía «Tenía» también con días
  // por delante. Vence el mismo día que en el backend: antes de hoy.
  const vence = movimiento.presentacion_vence_el
  const plazo = vence ? `${vence < hoyIso() ? 'Tenía' : 'Tiene'} hasta el ${formatFecha(vence)} para presentarse` : null

  const esquema = useMemo(() => crearPosesionSchema(!esContrato), [esContrato])

  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<PosesionFormData>({
    resolver: zodResolver(esquema),
    defaultValues: { fecha_posesion: hoyIso(), lugar_posesion: esContrato ? null : 'Esmeraldas' },
  })
  // El asterisco de cada campo, del esquema que lo valida (observación O1).
  const { obligatorio } = useCamposObligatorios(esquema, control)

  const enviar = async (v: PosesionFormData) => {
    try {
      await registrar.mutateAsync({
        id: Number(movimiento.id),
        fecha_posesion: v.fecha_posesion,
        lugar_posesion: esContrato ? null : v.lugar_posesion?.trim() || null,
      })
      onClose()
    } catch (error) {
      for (const [campo, mensaje] of Object.entries(erroresDeCampo(error) ?? {})) {
        if (campo === 'fecha_posesion' || campo === 'lugar_posesion') setError(campo, { type: 'server', message: mensaje })
      }
    }
  }

  return (
    <FormModal
      opened
      onClose={onClose}
      title={esContrato ? 'Registrar que se presentó a laborar' : 'Registrar la posesión'}
      onSubmit={handleSubmit(enviar)}
      submitLabel="Registrar"
      submitting={registrar.isPending}
    >
      <Stack gap="sm">
        {plazo && (
          <Text size="sm" c="dimmed">
            {esContrato
              ? `${plazo}: 24 horas desde el registro del contrato.`
              : `${plazo} (Reglamento a la LOSEP, Art. 20).`}
          </Text>
        )}
        <Controller
          name="fecha_posesion"
          control={control}
          render={({ field }) => (
            <DatePickerInput
              label={esContrato ? 'Se presentó el' : 'Fecha de la posesión'}
              withAsterisk={obligatorio('fecha_posesion')}
              valueFormat="DD/MM/YYYY"
              minDate={toDateValue(movimiento.fecha_efectiva) ?? undefined}
              maxDate={new Date()}
              value={toDateValue(field.value)}
              onChange={(d) => field.onChange(fromDateValueOrNull(d) ?? '')}
              error={errors.fecha_posesion?.message}
              {...contained}
            />
          )}
        />
        {!esContrato && (
          <TextInput
            label="Lugar"
            withAsterisk={obligatorio('lugar_posesion')}
            description="Lo imprime el documento, en «Posesión del cargo»."
            error={errors.lugar_posesion?.message}
            {...contained}
            {...register('lugar_posesion')}
          />
        )}
      </Stack>
    </FormModal>
  )
}
