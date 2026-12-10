'use client'

import { Anchor, Collapse, Group, Stack, Text } from '@mantine/core'
import { useDisclosure } from '@mantine/hooks'
import { IconCircleCheck, IconCircleX } from '@tabler/icons-react'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import classes from './CapturaDocumento.module.css'

const EJEMPLOS = [
  { archivo: 'bien',    titulo: 'Así sí',        bien: true },
  { archivo: 'borrosa', titulo: 'Borrosa',       bien: false },
  { archivo: 'reflejo', titulo: 'Con reflejo',   bien: false },
  { archivo: 'cortada', titulo: 'Cortada',       bien: false },
  { archivo: 'de-lado', titulo: 'De lado',       bien: false },
]

interface Props {
  /** Abierto desde el principio: cuando a alguien ya le rechazaron por «No se lee». */
  abierto?: boolean
}

/**
 * Cómo se toma la foto (diseño, 6.3): un ejemplo bien tomado y cuatro mal
 * tomados. Son dibujos, nunca la cédula de una persona real (sección 8).
 */
export function EjemplosDeFoto({ abierto = false }: Props) {
  const [visible, { toggle }] = useDisclosure(abierto)

  return (
    <Stack gap="xs">
      <Anchor component="button" type="button" size="sm" onClick={toggle} ta="left">
        {visible ? 'Ocultar cómo tomar la foto' : 'Cómo tomar la foto'}
      </Anchor>
      <Collapse expanded={visible}>
        <Stack gap="sm">
          <div className={classes.ejemplos}>
            {EJEMPLOS.map((e) => (
              <figure key={e.archivo} className={classes.ejemplo}>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={`/ayuda/documentos/${e.archivo}.svg`} alt={`Ejemplo de foto: ${e.titulo.toLowerCase()}`} />
                <Group gap={4} mt={4} wrap="nowrap">
                  {e.bien
                    ? <IconCircleCheck size={14} color={`var(--mantine-color-${SEMANTIC_COLOR.success}-6)`} />
                    : <IconCircleX size={14} color={`var(--mantine-color-${SEMANTIC_COLOR.danger}-6)`} />}
                  <Text size="xs">{e.titulo}</Text>
                </Group>
              </figure>
            ))}
          </div>
          <Text size="sm" c="dimmed">
            Tome la foto sobre una superficie lisa y oscura, con buena luz y sin flash. Que se vean los cuatro bordes.
            Si sabe hacerlo, también puede escanearla con Google Drive o con la app Archivos del iPhone y subir el PDF.
          </Text>
        </Stack>
      </Collapse>
    </Stack>
  )
}
