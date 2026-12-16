'use client'

import { Group, Stack, Text } from '@mantine/core'
import { StatusBadge } from '@/components/ui'
import { FotoServidor } from '@/features/comunicacion/components/FotoServidor'
import { REGIMEN_LABELS } from '@/lib/regimen'
import { etiquetaNombramiento } from '../utils/tipoNombramientoOptions'
import type { EncabezadoServidor } from '@/types/api'
import classes from './ServidorEncabezado.module.css'

interface Props {
  /** La ficha del expediente, o lo que ve Trabajo Social en «Familia y condición». */
  servidor: EncabezadoServidor
  /**
   * El nombre como primera línea. En el expediente va en el título de la
   * página; en «Familia y condición» el título es el de la pantalla, así que
   * lo lleva la cabecera.
   */
  conNombre?: boolean
}

export function nombreCompletoDe(servidor: EncabezadoServidor): string {
  return [
    servidor.apellido,
    servidor.segundo_apellido,
    servidor.nombre,
    servidor.segundo_nombre,
  ].filter(Boolean).join(' ')
}

const iniciales = (servidor: EncabezadoServidor): string =>
  [servidor.nombre?.charAt(0), servidor.apellido?.charAt(0)]
    .filter(Boolean).join('').toUpperCase() || '?'

/**
 * Dónde trabaja la persona y bajo qué figura.
 *
 * El nombre, la cédula y la situación viven en el título de la página, así
 * que aquí no se repiten: esto responde lo siguiente que pregunta Talento
 * Humano —qué puesto ocupa, en qué unidad y con qué vínculo—.
 */
export function ServidorEncabezado({ servidor, conNombre = false }: Props) {
  const anios = servidor.anios_servicio
  const cargo = servidor.contrato_vigente?.puesto?.cargo?.nombre
    ?? servidor.puesto?.cargo?.nombre
  const unidad = servidor.contrato_vigente?.unidad_administrativa?.nombre
    ?? servidor.unidad_administrativa?.nombre

  const regimen = servidor.regimen_laboral
    ? REGIMEN_LABELS[servidor.regimen_laboral] ?? servidor.regimen_laboral
    : null
  // «Servicios Profesionales» y «Código del Trabajo» son a la vez régimen y
  // tipo de nombramiento, así que la misma palabra salía dos veces seguidas.
  const nombramientoCrudo = etiquetaNombramiento(servidor.contrato_vigente?.tipo_nombramiento)
  const nombramiento = nombramientoCrudo === regimen ? null : nombramientoCrudo

  return (
    <Group p="md" className={classes.encabezado} wrap="nowrap">
      <FotoServidor
        fotografiaId={servidor.fotografia?.id}
        nombre={nombreCompletoDe(servidor)}
        iniciales={iniciales(servidor)}
        size={52}
        radius="xl"
        fw={700}
      />

      <Stack gap={4} style={{ flex: 1, minWidth: 0 }}>
        {conNombre && <Text fw={700} size="lg">{nombreCompletoDe(servidor)}</Text>}
        <Text fw={600}>
          {cargo ?? 'Sin puesto asignado'}
        </Text>
        <Text size="sm" c="dimmed">
          {unidad ?? 'Sin unidad administrativa'}
        </Text>

        <Group gap="xs" mt={4}>
          {regimen && <StatusBadge size="xs">{regimen}</StatusBadge>}
          {nombramiento && <StatusBadge size="xs">{nombramiento}</StatusBadge>}
          {anios != null && (
            <StatusBadge size="xs" variant="dot">
              {anios} {anios === 1 ? 'año de servicio' : 'años de servicio'}
            </StatusBadge>
          )}
        </Group>
      </Stack>
    </Group>
  )
}
