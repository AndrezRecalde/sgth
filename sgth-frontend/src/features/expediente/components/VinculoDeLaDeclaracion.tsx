'use client'

import { useEffect } from 'react'
import { Alert, Select, Skeleton, Text } from '@mantine/core'
import { IconAlertTriangle, IconInfoCircle } from '@tabler/icons-react'
import { useContainedInput } from '@/hooks/useContainedInput'
import { formatFecha } from '@/lib/fecha'
import { getApiErrorMessage, type TipoDeclaracion, type VinculoParaDeclarar } from '@/types/api'
import { useVinculosDeDeclaracion } from '../hooks/useDeclaraciones'

interface Props {
  servidorId: number | undefined
  tipo:       TipoDeclaracion
  fecha:      string
  /** El que se eligió; `null` si va el que propone el sistema. */
  value:      number | null
  onChange:   (contratoId: number | null) => void
  error?:     string
  /** Si ya se respondió que sí es persona expuesta, no hace falta recordarlo. */
  esPersonaExpuesta: boolean
}

const conSuCargo = (v: VinculoParaDeclarar) => [v.etiqueta, v.cargo].filter(Boolean).join(' · ')

const conSusFechas = (v: VinculoParaDeclarar) =>
  `${conSuCargo(v)} (${formatFecha(v.desde)} – ${v.hasta ? formatFecha(v.hasta) : 'hoy'})`

/**
 * Con qué vínculo y cargo irá la declaración en el archivo de la Contraloría.
 * Se ve al registrarla y no al subir el archivo: quien cambia de contrato
 * presenta su fin de gestión cuando ya tiene el vínculo nuevo, y ahí es fácil
 * que salga con el equivocado.
 */
export function VinculoDeLaDeclaracion({
  servidorId, tipo, fecha, value, onChange, error, esPersonaExpuesta,
}: Props) {
  const contained = useContainedInput()
  const { data, isLoading, error: fallo } = useVinculosDeDeclaracion(servidorId, tipo, fecha)

  // El que se eligió pudo cancelarse después: el backend ya no lo admite, y con
  // un solo vínculo no hay ni un campo donde decirlo. Vuelve al propuesto.
  const yaNoEsta = value !== null && data !== undefined && !data.vinculos.some((v) => v.id === value)
  useEffect(() => {
    if (yaNoEsta) onChange(null)
  }, [yaNoEsta, onChange])

  if (servidorId === undefined || fecha === '') return null
  if (isLoading) return <Skeleton height={48} radius="md" />
  if (fallo) {
    return (
      <Alert color="red" variant="light" icon={<IconAlertTriangle size={16} />}>
        No se pudo consultar con qué vínculo se informará. {getApiErrorMessage(fallo)}
      </Alert>
    )
  }
  if (!data?.vinculos.length) {
    return (
      <Alert color="amber" variant="light" icon={<IconAlertTriangle size={16} />}>
        Este servidor no tiene ningún vínculo registrado. Si se queda así, en el archivo de la
        Contraloría irá sin nombramiento, contrato ni cargo.
      </Alert>
    )
  }

  const { vinculos, propuesto_id } = data
  const elegidoId = value ?? propuesto_id
  const elegido = vinculos.find((v) => v.id === elegidoId)

  return (
    <>
      {vinculos.length === 1 ? (
        <Text size="sm">
          <Text span c="dimmed">Se informará como: </Text>
          {conSuCargo(vinculos[0])}
        </Text>
      ) : (
        <Select
          label="Se informará con este vínculo"
          description={elegidoId === propuesto_id
            ? 'Lo propone el sistema por el tipo y la fecha. Cámbielo si es de otro.'
            : 'No es el que propone el sistema por el tipo y la fecha. Revise que sea el correcto.'}
          data={vinculos.map((v) => ({ value: String(v.id), label: conSusFechas(v) }))}
          allowDeselect={false}
          {...contained}
          value={elegidoId === null ? null : String(elegidoId)}
          // Solo se guarda el que se aparta de la propuesta: así una
          // declaración sigue a la regla si después se corrige el vínculo.
          onChange={(v) => onChange(v === null || Number(v) === propuesto_id ? null : Number(v))}
          error={error}
        />
      )}

      {elegido?.nivel_jerarquico_superior && !esPersonaExpuesta && (
        <Alert color="ocean" variant="light" icon={<IconInfoCircle size={16} />}>
          Su puesto es del nivel jerárquico superior: revise en la constancia si declaró ser
          Persona Expuesta Políticamente.
        </Alert>
      )}
    </>
  )
}
