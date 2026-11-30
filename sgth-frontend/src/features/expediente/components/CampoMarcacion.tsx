'use client'

import { Group, Switch } from '@mantine/core'
import { StatusBadge } from '@/components/ui'
import { admiteMarcacion, consecuenciaDeLaMarcacion } from '../utils/nombramiento'
import { BloqueDetalle } from './BloqueDetalle'

interface Props {
  nombramiento: string | null | undefined
  value: boolean | null | undefined
  onChange: (marca: boolean) => void
  /**
   * Repite el resultado como etiqueta de color. Va en el modal de registro,
   * que es el último momento para notarlo antes de que nazca el vínculo.
   */
  conEtiqueta?: boolean
}

/**
 * La marcación biométrica de un vínculo, en su propio bloque (observación O6).
 *
 * Era un interruptor pelado al final de una pila larga de campos y pasaba
 * desapercibido; y su texto decía de dónde salía el valor, no lo que
 * provocaba. Se usa igual en los tres sitios donde nace un vínculo: el
 * ingreso, la carga inicial y el registro del ingreso.
 *
 * Servicios profesionales, libre nombramiento y elección popular no marcan
 * nunca: el interruptor se apaga y se bloquea, y el backend fuerza el valor
 * igualmente.
 */
export function CampoMarcacion({ nombramiento, value, onChange, conEtiqueta = false }: Props) {
  const admite = admiteMarcacion(nombramiento)
  const marca = admite && !!value
  const { descripcion, etiqueta, tono } = consecuenciaDeLaMarcacion(nombramiento, marca)

  return (
    <BloqueDetalle>
      <Group justify="space-between" align="flex-start" gap="sm">
        <Switch
          label="Marcación biométrica"
          description={descripcion}
          checked={marca}
          disabled={!admite}
          onChange={(e) => onChange(e.currentTarget.checked)}
          flex={1}
          miw={0}
        />
        {conEtiqueta && <StatusBadge tone={tono}>{etiqueta}</StatusBadge>}
      </Group>
    </BloqueDetalle>
  )
}
