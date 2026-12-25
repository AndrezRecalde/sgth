'use client'

import Link from 'next/link'
import { Anchor, Divider, Group, Stack, Text } from '@mantine/core'
import { SectionCard } from '@/components/ui'
import { BANDEJAS, BANDEJAS_DE_UNO, GRUPOS } from '../constants/etiquetas'
import { usePuedeAbrir } from '../hooks/usePuedeAbrir'
import type { FilaBandeja, GrupoBandeja } from '../services/inicioThService'

function Fila({ fila }: { fila: FilaBandeja }) {
  const puedeAbrir = usePuedeAbrir()
  const config = BANDEJAS[fila.clave]
  const etiqueta = config.etiqueta(fila)
  const href = typeof config.href === 'string' ? config.href : config.href(fila)
  const pista = config.pista?.(fila)

  return (
    <Group justify="space-between" gap="sm" wrap="nowrap" align="flex-start">
      <Stack gap={0} style={{ minWidth: 0 }}>
        {puedeAbrir(href)
          ? <Anchor size="sm" fw={500} component={Link} href={href}>{etiqueta}</Anchor>
          : <Text size="sm" fw={500}>{etiqueta}</Text>}
        {pista && <Text size="xs" c="dimmed">{pista}</Text>}
      </Stack>
      {/* Una bandeja vacía no se esconde: «Al día» dice que se revisó. No lo está
          la que sigue esperando a quien no ha presentado lo suyo. */}
      {fila.total === 0 && !fila.sin_presentar
        ? <Text size="sm" c="dimmed" style={{ whiteSpace: 'nowrap' }}>Al día</Text>
        : <Text size="lg" fw={700}>{BANDEJAS_DE_UNO.includes(fila.clave) ? 'Pendiente' : fila.total}</Text>}
    </Group>
  )
}

/**
 * «Por atender» (docs/diseno-inicio-talento-humano.md, 4.3): lo que espera en
 * cada bandeja, agrupado por módulo. El backend manda solo las filas que el
 * usuario puede abrir.
 */
export function PorAtenderTh({ filas }: { filas: FilaBandeja[] }) {
  const grupos = filas.reduce<Partial<Record<GrupoBandeja, FilaBandeja[]>>>((acc, fila) => {
    (acc[fila.grupo] ??= []).push(fila)
    return acc
  }, {})

  return (
    <SectionCard title="Por atender" description="Lo que espera en cada bandeja. Cada fila abre su listado.">
      <Stack gap="md">
        {(Object.keys(grupos) as GrupoBandeja[]).map((grupo, i) => (
          <Stack key={grupo} gap="sm">
            {i > 0 && <Divider />}
            <Text size="xs" fw={700} tt="uppercase" c="dimmed">{GRUPOS[grupo]}</Text>
            {grupos[grupo]!.map((fila) => <Fila key={fila.clave} fila={fila} />)}
          </Stack>
        ))}
      </Stack>
    </SectionCard>
  )
}
