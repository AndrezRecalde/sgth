'use client'

import { Avatar, Card, Group, ScrollArea, Skeleton, Stack, Text, ThemeIcon } from '@mantine/core'
import { IconCake } from '@tabler/icons-react'
import { CountBadge, StatusBadge } from '@/components/ui'
import { inicialesDe } from '@/features/comunicacion/utils/iniciales'
import type { Cumpleanero } from '@/types/api'
import { useCumpleanosDeHoy } from '../hooks/useCumpleanosDeHoy'
import { diaYMes, nombrePropio } from '../utils/cumpleanos'
import classes from './CumpleanosDeHoyCard.module.css'

/**
 * Los cumpleaños de hoy en el inicio del Portal (2026-12-02): los servidores
 * activos de la institución que cumplen años, con su cargo y su unidad.
 *
 * Con iniciales y no con foto: la foto de otro servidor solo la ven él,
 * Talento Humano y Comunicación. Y sin edad: el API no la manda.
 */
export function CumpleanosDeHoyCard() {
  const { data, isLoading, isError } = useCumpleanosDeHoy()
  const cumpleaneros = data?.cumpleaneros ?? []

  return (
    <Card withBorder radius="xl" p="xl">
      <Stack gap="md">
        <Group gap="xs" wrap="nowrap">
          <ThemeIcon variant="light" size="md">
            <IconCake size={16} />
          </ThemeIcon>
          <Stack gap={0} style={{ flex: 1 }}>
            <Text fw={600} size="md">Cumpleaños de hoy</Text>
            {data && <Text size="xs" c="dimmed">{diaYMes(data.fecha)}</Text>}
          </Stack>
          {cumpleaneros.length > 0 && <CountBadge>{cumpleaneros.length}</CountBadge>}
        </Group>

        {isLoading ? (
          <Stack gap="sm">
            {[0, 1].map((i) => <Skeleton key={i} height={48} radius="md" />)}
          </Stack>
        ) : isError ? (
          <Text size="sm" c="dimmed">No se pudieron cargar los cumpleaños. Vuelva a intentarlo en un momento.</Text>
        ) : cumpleaneros.length === 0 ? (
          <Text size="sm" c="dimmed">Hoy nadie cumple años en la institución.</Text>
        ) : (
          // Solo vertical: con el eje x el nombre no se recortaba y salía una barra horizontal.
          <ScrollArea.Autosize mah={360} type="auto" scrollbars="y" offsetScrollbars="present">
            <ul className={classes.lista}>
              {cumpleaneros.map((c) => <FilaCumpleanero key={c.id} cumpleanero={c} />)}
            </ul>
          </ScrollArea.Autosize>
        )}
      </Stack>
    </Card>
  )
}

function FilaCumpleanero({ cumpleanero: c }: { cumpleanero: Cumpleanero }) {
  const nombre = nombrePropio(c.nombre)
  const detalle = [c.cargo, c.unidad].filter(Boolean).join(' · ')

  return (
    <li className={`${classes.fila} ${c.es_usted ? classes.usted : ''}`}>
      <Avatar radius="xl" size={40}>{inicialesDe(nombre)}</Avatar>
      <div className={classes.contenido}>
        <Group gap={6} wrap="nowrap">
          <Text size="sm" fw={600} truncate>{nombre}</Text>
          {c.es_usted && <StatusBadge className={classes.marca}>Usted</StatusBadge>}
        </Group>
        {detalle && <Text size="xs" c="dimmed" lineClamp={2}>{detalle}</Text>}
      </div>
    </li>
  )
}
