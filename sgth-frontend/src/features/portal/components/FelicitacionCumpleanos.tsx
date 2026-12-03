'use client'

import { useId } from 'react'
import Image from 'next/image'
import { Card, Flex, Stack, Text } from '@mantine/core'
import { useIdentidadPublica, useUrlVariante } from '@/features/comunicacion/hooks/useIdentidadPublica'
import { nombrePropio } from '../utils/cumpleanos'
import classes from './FelicitacionCumpleanos.module.css'

/** Mientras llegan los datos de Identidad institucional, el nombre de siempre. */
const NOMBRE_INSTITUCION = 'Gobierno Autónomo Descentralizado Provincial de Esmeraldas'

/** Los papelitos del confeti: solo adorno, en tonos del color del Portal. */
const CONFETI = Array.from({ length: 9 }, (_, i) => i)

interface Props {
  /** El nombre de pila del servidor de la sesión; sin él, la felicitación va sin nombre. */
  nombre?: string | null
}

/**
 * La felicitación de la institución el día del cumpleaños del servidor
 * (2026-12-02): arriba del inicio del Portal, todo ese día, con el isotipo y
 * el nombre oficial de Identidad institucional.
 */
export function FelicitacionCumpleanos({ nombre }: Props) {
  const tituloId = useId()
  const { data: identidad } = useIdentidadPublica()
  const isotipo = useUrlVariante('isotipo') ?? '/logo.png'
  const institucion = identidad?.datos.nombre_oficial || NOMBRE_INSTITUCION
  const pila = nombre ? nombrePropio(nombre) : ''

  return (
    <Card
      component="section"
      aria-labelledby={tituloId}
      withBorder
      radius="xl"
      p="xl"
      className={classes.felicitacion}
    >
      <span className={classes.confeti} aria-hidden="true">
        {CONFETI.map((i) => <span key={i} />)}
      </span>

      {/* En el teléfono el isotipo va arriba, para no quitarle ancho al texto. */}
      <Flex gap="lg" direction={{ base: 'column', xs: 'row' }} align="flex-start" className={classes.cuerpo}>
        <Image src={isotipo} alt="" width={56} height={56} className={classes.isotipo} unoptimized />
        <Stack gap={6}>
          <Text size="xs" fw={600} tt="uppercase" c="dimmed">
            Felicitación de la institución
          </Text>
          <Text component="h2" id={tituloId} className={classes.titulo}>
            {pila ? `¡Feliz cumpleaños, ${pila}!` : '¡Feliz cumpleaños!'}
          </Text>
          <Text size="sm" maw={720}>
            Hoy celebramos con usted. Gracias por su compromiso y por el trabajo que cada día
            entrega a la provincia. Le deseamos un nuevo año de vida lleno de salud, alegría y
            éxitos junto a sus seres queridos.
          </Text>
          <Text size="sm" fw={600} c="dimmed">
            Con aprecio, {institucion}
          </Text>
        </Stack>
      </Flex>
    </Card>
  )
}
