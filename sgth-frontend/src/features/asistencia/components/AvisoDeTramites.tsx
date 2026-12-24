'use client'

import { Alert, Text } from '@mantine/core'
import { IconInfoCircle } from '@tabler/icons-react'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useTramitesEnCurso } from '../hooks/useFeriados'
import type { TramitesEnCurso } from '../services/feriadoService'

/** En el orden en que se leen: los permisos primero, que son los que pasan a falta. */
const TRAMITES: Record<keyof TramitesEnCurso, [uno: string, varios: string]> = {
  permisos:   ['permiso pendiente', 'permisos pendientes'],
  vacaciones: ['solicitud de vacaciones autorizada', 'solicitudes de vacaciones autorizadas'],
  ingresos:   ['ingreso por posesionarse', 'ingresos por posesionarse'],
  sumarios:   ['sumario en prueba', 'sumarios en prueba'],
  tickets:    ['ticket sin resolver', 'tickets sin resolver'],
}

interface Props {
  /** El día que cambia, `YYYY-MM-DD`; vacío mientras no se elige. */
  fecha: string
  /** Al mover un descanso, el día que deja de serlo. */
  anterior?: string
  /** El día vuelve a ser hábil: a nadie se le acorta el plazo. */
  vuelveAContar?: boolean
}

/**
 * Los trámites en curso con ese día en su plazo, antes de guardar
 * (docs/diseno-feriados.md, sección 5): su fecha ya está puesta y no se
 * recalcula. Sin trámites, no dice nada.
 */
export function AvisoDeTramites({ fecha, anterior, vuelveAContar = false }: Props) {
  const { data, isError } = useTramitesEnCurso(fecha, anterior)

  if (isError) {
    return (
      <Text size="xs" c="dimmed">
        No se pudo comprobar si hay trámites en curso con ese día en su plazo. Puede guardar igual: los que ya
        tienen su fecha no cambian.
      </Text>
    )
  }

  const claves = (Object.keys(TRAMITES) as (keyof TramitesEnCurso)[]).filter((clave) => data?.[clave])
  if (!data || claves.length === 0) return null

  const total = claves.reduce((suma, clave) => suma + data[clave], 0)
  const lista = claves.map((clave) => `${data[clave]} ${TRAMITES[clave][data[clave] === 1 ? 0 : 1]}`).join(', ')

  return (
    <Alert variant="light" color={SEMANTIC_COLOR.info} icon={<IconInfoCircle size={16} />}>
      <Text size="sm">
        <b>{total === 1 ? 'Este trámite ya tiene su fecha y no cambia:' : 'Estos trámites ya tienen su fecha y no cambian:'}</b>{' '}
        {lista}.
      </Text>
      {data.permisos > 0 && !vuelveAContar && (
        <Text size="sm" mt={4}>
          Confirme a tiempo {data.permisos === 1 ? 'el permiso: si vence, pasa' : 'los permisos: si vencen, pasan'} a falta
          injustificada.
        </Text>
      )}
    </Alert>
  )
}
