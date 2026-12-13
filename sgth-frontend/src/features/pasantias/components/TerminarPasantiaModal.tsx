'use client'

import { Select, Stack, Text, Textarea } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { OPCIONES_MOTIVO_TERMINACION } from '../constants/pasantias'
import { useTerminarPasantia } from '../hooks/useCierre'
import { terminarSchema, type TerminarFormData } from '../schemas/pasantia.schema'
import type { Pasantia } from '../services/tiposPasantia'
import { CampoFecha } from './CampoFecha'

const CAMPOS = Object.keys(terminarSchema.shape)

/**
 * Terminar antes de tiempo, con el día que dejó de asistir y el motivo
 * (docs/diseno-pasantias.md, 6.3; D7). Su asistencia se confirma hasta ese
 * día; con incumplimiento no se entrega la constancia de horas.
 */
export function TerminarPasantiaModal({ pasantia, onClose }: { pasantia: Pasantia; onClose: () => void }) {
  const contained = useContainedInput()
  const terminar = useTerminarPasantia(pasantia.id)
  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<TerminarFormData>({
    resolver: zodResolver(terminarSchema),
    defaultValues: { fecha_fin_real: '', detalle: '' },
  })
  const { obligatorio, contexto } = useCamposObligatorios(terminarSchema, control)

  const enviar = (v: TerminarFormData) =>
    terminar.mutateAsync(v).then(onClose).catch((e) => erroresAlFormulario(e, setError, CAMPOS, null))

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Terminar antes de tiempo"
      onSubmit={handleSubmit(enviar)}
      submitLabel="Terminar la pasantía"
      submitting={terminar.isPending}
      destructiva
    >
      <CamposObligatorios value={contexto}>
        <Stack gap="sm">
          <Text size="sm" c="dimmed">
            Desde ese día la pasantía deja de correr. Su asistencia se confirma hasta ahí: de ella sale la constancia de horas,
            que no se entrega si terminó por incumplimiento.
          </Text>
          <CampoFecha control={control} name="fecha_fin_real" label="Día que dejó de asistir" error={errors.fecha_fin_real?.message} pasada />
          <Controller
            name="motivo"
            control={control}
            render={({ field }) => (
              <Select
                label="Motivo"
                placeholder="Elija el motivo"
                data={OPCIONES_MOTIVO_TERMINACION}
                allowDeselect={false}
                withAsterisk={obligatorio('motivo')}
                error={errors.motivo?.message}
                {...contained}
                value={field.value ?? null}
                onChange={(v) => field.onChange(OPCIONES_MOTIVO_TERMINACION.find((o) => o.value === v)?.value)}
              />
            )}
          />
          <Textarea label="Detalle" placeholder="Ej: Dejó de asistir sin justificar desde el 10 de marzo" autosize minRows={2} withAsterisk={obligatorio('detalle')} error={errors.detalle?.message} {...contained} {...register('detalle')} />
        </Stack>
      </CamposObligatorios>
    </FormModal>
  )
}
