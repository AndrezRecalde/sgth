'use client'

import { Button, Group, Stack, Text, Textarea } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { useContainedInput } from '@/hooks/useContainedInput'
import type { DocumentoDeIdentidad } from '@/types/api'
import { MOTIVOS_RECHAZO } from '../constants/documentosIdentidad'
import { rechazoEntregaSchema, type RechazoEntregaFormData } from '../schemas/rechazoEntrega.schema'

export const FORM_RECHAZO_ENTREGA = 'rechazo-entrega'

interface Props {
  documento: DocumentoDeIdentidad
  onRechazar: (motivo: string) => void
}

/**
 * El motivo del rechazo (diseño, 4.5): uno frecuente con un clic, o uno
 * propio. El servidor lo lee en el Portal, así que se le habla a él.
 */
export function RechazoEntrega({ documento, onRechazar }: Props) {
  const contained = useContainedInput()
  const { register, handleSubmit, setValue, formState: { errors } } = useForm<RechazoEntregaFormData>({
    resolver: zodResolver(rechazoEntregaSchema),
    defaultValues: { motivo: '' },
  })

  return (
    <form id={FORM_RECHAZO_ENTREGA} noValidate onSubmit={handleSubmit((v) => onRechazar(v.motivo.trim()))}>
      <Stack gap="sm">
        <Text size="sm">Elija un motivo frecuente o escriba uno propio. El servidor lo verá en el Portal.</Text>
        <Group gap="xs">
          {MOTIVOS_RECHAZO[documento].map((m) => (
            <Button key={m} size="xs" variant="light" onClick={() => setValue('motivo', m, { shouldValidate: true })}>
              {m}
            </Button>
          ))}
        </Group>
        <Textarea label="Motivo del rechazo" withAsterisk autosize minRows={2} error={errors.motivo?.message}
          {...contained} {...register('motivo')} />
      </Stack>
    </form>
  )
}
