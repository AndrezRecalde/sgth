'use client'

import { useState } from 'react'
import { Select, Stack, Text } from '@mantine/core'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { useDesignarTutor, useTutoresPosibles } from '../hooks/useAccionesPasantia'
import type { Pasantia } from '../services/tiposPasantia'

/**
 * Talento Humano designa al tutor: un servidor con vínculo vigente en la
 * unidad o en las que dependen de ella. Lo normal es que lo haga el jefe desde
 * «Mi equipo» (D13); esto cubre la unidad sin jefe.
 */
export function DesignarTutorModal({ pasantia, onClose }: { pasantia: Pasantia; onClose: () => void }) {
  const contained = useContainedInput()
  const { data: tutores = [], isLoading } = useTutoresPosibles(pasantia.id, true)
  const designar = useDesignarTutor(pasantia.id)
  const [tutorId, setTutorId] = useState<string | null>(pasantia.tutor_servidor_id ? String(pasantia.tutor_servidor_id) : null)
  const [error, setError] = useState<string | undefined>()

  const enviar = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    if (!tutorId) return setError('Elija al tutor')

    designar
      .mutateAsync(Number(tutorId))
      .then(onClose)
      .catch((err) => setError(erroresDeCampo(err)?.tutor_servidor_id))
  }

  return (
    <FormModal opened onClose={onClose} title="Designar tutor" onSubmit={enviar} submitLabel="Designar" submitting={designar.isPending}>
      <Stack gap="sm">
        <Text size="sm" c="dimmed">
          Servidores con vínculo vigente en {pasantia.unidad ?? 'la unidad'} y en las unidades que dependen de ella.
        </Text>
        <Select
          label="Tutor"
          searchable
          withAsterisk
          disabled={isLoading}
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
