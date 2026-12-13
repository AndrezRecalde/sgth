'use client'

import { useState } from 'react'
import { Select, Stack, Text } from '@mantine/core'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import type { TutorPosible } from '../services/tiposPasantia'

interface Props {
  unidad: string | null
  actual: number | null
  tutores: TutorPosible[]
  cargando: boolean
  guardando: boolean
  onDesignar: (tutorServidorId: number) => Promise<unknown>
  onClose: () => void
}

/**
 * Elegir al tutor entre los servidores con vínculo vigente de la unidad y de
 * las que dependen de ella (docs/diseno-pasantias.md, 6.4). Lo usan Talento
 * Humano, desde la ficha, y el jefe, desde «Mi equipo» (D13).
 */
export function ElegirTutorModal({ unidad, actual, tutores, cargando, guardando, onDesignar, onClose }: Props) {
  const contained = useContainedInput()
  const [tutorId, setTutorId] = useState<string | null>(actual ? String(actual) : null)
  const [error, setError] = useState<string | undefined>()

  const enviar = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    if (!tutorId) return setError('Elija al tutor')

    onDesignar(Number(tutorId)).then(onClose).catch((err) => setError(erroresDeCampo(err)?.tutor_servidor_id))
  }

  return (
    <FormModal opened onClose={onClose} title="Designar tutor" onSubmit={enviar} submitLabel="Designar" submitting={guardando}>
      <Stack gap="sm">
        <Text size="sm" c="dimmed">
          Servidores con vínculo vigente en {unidad ?? 'la unidad'} y en las unidades que dependen de ella.
        </Text>
        <Select
          label="Tutor"
          placeholder="Escriba el nombre para buscarlo"
          searchable
          withAsterisk
          disabled={cargando}
          nothingFoundMessage="Nadie con ese nombre en la unidad"
          data={tutores.map((t) => ({ value: String(t.id), label: t.unidad ? `${t.nombre} · ${t.unidad}` : t.nombre }))}
          error={error}
          {...contained}
          value={tutorId}
          onChange={(v) => { setTutorId(v); setError(undefined) }}
        />
      </Stack>
    </FormModal>
  )
}
