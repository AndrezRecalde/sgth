'use client'

import { Stack, Text, Textarea } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { formatFecha, fromDateValue, hoyIso, toDateValue } from '@/lib/fecha'
import { plural } from '@/lib/plural'
import type { EnvioDeclaraciones } from '@/types/api'
import { useEnvioMutations } from '../hooks/useEnviosDeDeclaraciones'
import { envioSubidoSchema, type EnvioSubidoFormData } from '../schemas/envioSubido.schema'

interface Props {
  envio: EnvioDeclaraciones
  onClose: () => void
}

/**
 * Talento Humano dice que la Contraloría aceptó el archivo: el sistema no tiene
 * cómo saberlo. Se monta al abrirlo, con el envío ya elegido.
 */
export function MarcarEnvioSubidoModal({ envio, onClose }: Props) {
  const contained = useContainedInput()
  const { marcarSubido } = useEnvioMutations()
  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<EnvioSubidoFormData>({
    resolver: zodResolver(envioSubidoSchema),
    // La nota se conserva si antes se le quitó la marca.
    defaultValues: { subido_en: hoyIso(), nota: envio.nota ?? '' },
  })
  const { obligatorio } = useCamposObligatorios(envioSubidoSchema, control)

  const guardar = (data: EnvioSubidoFormData) =>
    marcarSubido.mutateAsync({ id: envio.id, data }).then(onClose).catch((e) => erroresAlFormulario(
      e, setError, Object.keys(envioSubidoSchema.shape), 'No se pudo marcar el archivo como subido',
    ))

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Marcar como subido"
      size="md"
      onSubmit={handleSubmit(guardar)}
      submitLabel="Marcar como subido"
      submitting={marcarSubido.isPending}
    >
      <Stack gap="md">
        <Text size="sm">
          Márquelo cuando la Contraloría acepte el archivo del {formatFecha(envio.desde)} al {formatFecha(envio.hasta)}.{' '}
          {envio.filas === 1 ? 'Su declaración quedará informada.' : `Sus ${plural(envio.filas, 'declaración', 'declaraciones')} quedarán informadas.`}
        </Text>
        <Controller
          name="subido_en"
          control={control}
          render={({ field }) => (
            <DatePickerInput
              label="Día en que se subió"
              valueFormat="DD/MM/YYYY"
              withAsterisk={obligatorio('subido_en')}
              maxDate={hoyIso()}
              {...contained}
              value={toDateValue(field.value)}
              onChange={(d) => field.onChange(fromDateValue(d))}
              error={errors.subido_en?.message}
            />
          )}
        />
        <Textarea
          label="Nota"
          placeholder="Ej: la plataforma pidió corregir dos cédulas"
          autosize
          minRows={2}
          maxRows={5}
          {...contained}
          {...register('nota')}
          error={errors.nota?.message}
        />
      </Stack>
    </FormModal>
  )
}
