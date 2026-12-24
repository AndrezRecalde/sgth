'use client'

import { Stack, Text, TextInput } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { useConfirmarCalendario } from '../hooks/useFeriados'
import type { CalendarioDeFeriados } from '../services/feriadoService'
import { confirmarCalendarioSchema, type ConfirmarCalendarioFormData } from './feriado.schema'

interface Props {
  opened: boolean
  onClose: () => void
  calendario: CalendarioDeFeriados
}

/**
 * Talento Humano comparó el año con el cronograma oficial
 * (docs/diseno-feriados.md, 4.4). La norma es opcional: puede confirmarse antes
 * de que salga el decreto y ponerla después, con este mismo formulario.
 */
export function ConfirmarCalendarioModal({ opened, onClose, calendario }: Props) {
  return opened ? <Formulario onClose={onClose} calendario={calendario} /> : null
}

function Formulario({ onClose, calendario }: Omit<Props, 'opened'>) {
  const { anio, confirmado_en, norma } = calendario
  const contained = useContainedInput()
  const confirmar = useConfirmarCalendario(anio)

  const { register, handleSubmit, setError, formState: { errors } } = useForm<ConfirmarCalendarioFormData>({
    resolver: zodResolver(confirmarCalendarioSchema),
    defaultValues: { norma: norma ?? '' },
  })

  const guardar = async (v: ConfirmarCalendarioFormData) => {
    try {
      await confirmar.mutateAsync(v.norma || null)
      onClose()
    } catch (error) {
      const campos = erroresDeCampo(error)
      if (campos?.norma) setError('norma', { type: 'server', message: campos.norma })
    }
  }

  return (
    <FormModal
      opened
      onClose={onClose}
      title={confirmado_en ? `Norma del calendario de ${anio}` : `Confirmar el calendario de ${anio}`}
      onSubmit={handleSubmit(guardar)}
      submitLabel={confirmado_en ? 'Guardar la norma' : 'Confirmar calendario'}
      submitting={confirmar.isPending}
      size="md"
    >
      <Stack gap="sm">
        <Text size="sm">
          {confirmado_en
            ? 'El calendario quedará confirmado por usted, con la fecha de hoy.'
            : 'Confirme cuando los días de la tabla coincidan con el cronograma oficial. Después podrá corregirlos si algo cambia.'}
        </Text>
        <TextInput
          label="Norma del cronograma"
          placeholder="Opcional. Ej.: Decreto Ejecutivo 600"
          error={errors.norma?.message}
          {...contained}
          {...register('norma')}
        />
      </Stack>
    </FormModal>
  )
}
