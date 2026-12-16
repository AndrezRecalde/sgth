'use client'

import { Group, Stack, Text } from '@mantine/core'
import { FotoServidor } from '@/features/comunicacion/components/FotoServidor'
import type { ServidorBusqueda } from '@/types/api'
import classes from './ServidorEncabezado.module.css'

interface Props {
  servidor: ServidorBusqueda
}

/**
 * La cabecera del expediente, con lo que ve quien no lo abre: Trabajo Social
 * en «Familia y condición» (2026-12-16). Mismo aspecto que `ServidorEncabezado`
 * —la franja verde y el avatar— con el nombre, la unidad y la cédula.
 *
 * Sin el cargo, el nombramiento ni los años de servicio: son del vínculo, y
 * el buscador solo los da a quien abre el expediente. Sin la foto: la ve
 * quien puede ver al servidor o consulta las credenciales. En su lugar, las
 * iniciales, como cuando el servidor no tiene foto.
 */
export function ServidorEncabezadoBasico({ servidor }: Props) {
  const nombre = [
    servidor.apellido,
    servidor.segundo_apellido,
    servidor.nombre,
    servidor.segundo_nombre,
  ].filter(Boolean).join(' ')

  const iniciales = [servidor.nombre?.charAt(0), servidor.apellido?.charAt(0)]
    .filter(Boolean).join('').toUpperCase() || '?'

  return (
    <Group p="md" className={classes.encabezado} wrap="nowrap">
      <FotoServidor fotografiaId={null} nombre={nombre} iniciales={iniciales} size={52} radius="xl" fw={700} />

      <Stack gap={4} style={{ flex: 1, minWidth: 0 }}>
        <Text fw={600}>{nombre}</Text>
        <Text size="sm" c="dimmed">
          {servidor.unidad_administrativa?.nombre ?? 'Sin unidad administrativa'}
        </Text>
        <Text size="sm">Cédula {servidor.cedula}</Text>
      </Stack>
    </Group>
  )
}
