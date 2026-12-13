'use client'

import { Stack, Text, Textarea } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { formatFecha } from '@/lib/fecha'
import { useAmpliarPasantia } from '../hooks/useAccionesPasantia'
import { ampliarSchema, type AmpliarFormData } from '../schemas/pasantia.schema'
import type { Pasantia } from '../services/tiposPasantia'
import { CampoFecha } from './CampoFecha'

const CAMPOS = Object.keys(ampliarSchema.shape)

/**
 * Amplía la fecha de fin mientras está registrada (docs/diseno-pasantias.md,
 * 6.3). La del Ministerio del Trabajo no pasa de 6 meses, y el convenio tiene
 * que regir hasta la nueva fecha: lo comprueba el backend.
 */
export function AmpliarPlazoModal({ pasantia, onClose }: { pasantia: Pasantia; onClose: () => void }) {
  const contained = useContainedInput()
  const ampliar = useAmpliarPasantia(pasantia.id)
  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<AmpliarFormData>({
    resolver: zodResolver(ampliarSchema),
    defaultValues: { fecha_fin_prevista: '', motivo: '' },
  })
  const { obligatorio, contexto } = useCamposObligatorios(ampliarSchema, control)

  // El backend pone bajo la fecha lo que impide ampliar; si algo llegara con
  // otro campo, se notifica en vez de perderse (revisión del #761).
  const enviar = (v: AmpliarFormData) =>
    ampliar.mutateAsync(v).then(onClose).catch((e) => erroresAlFormulario(e, setError, CAMPOS, 'No se pudo ampliar el plazo'))

  return (
    <FormModal opened onClose={onClose} title="Ampliar el plazo" onSubmit={handleSubmit(enviar)} submitLabel="Ampliar" submitting={ampliar.isPending}>
      <CamposObligatorios value={contexto}>
        <Stack gap="sm">
          <Text size="sm" c="dimmed">Hoy termina el {formatFecha(pasantia.fecha_fin_prevista)}.</Text>
          <CampoFecha control={control} name="fecha_fin_prevista" label="Nueva fecha de fin" error={errors.fecha_fin_prevista?.message} />
          <Textarea
            label="Motivo"
            placeholder="Ej: La institución pidió completar las horas del semestre"
            autosize
            minRows={2}
            withAsterisk={obligatorio('motivo')}
            error={errors.motivo?.message}
            {...contained}
            {...register('motivo')}
          />
        </Stack>
      </CamposObligatorios>
    </FormModal>
  )
}
