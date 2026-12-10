'use client'

import { Alert, Anchor, Button, FileButton, Group, Input, Paper, Stack, Text } from '@mantine/core'
import { IconAlertTriangle, IconCamera, IconFileTypePdf, IconFolderOpen, IconReplace } from '@tabler/icons-react'
import type { DocumentoDeIdentidad } from '@/types/api'
import { useCapturaDocumento } from '../hooks/useCapturaDocumento'
import type { FotoCapturada } from '../schemas/entregaDocumento.schema'
import classes from './CapturaDocumento.module.css'
import { EncuadreDocumento } from './EncuadreDocumento'

interface Props {
  etiqueta: string
  documento: DocumentoDeIdentidad
  /** El frente de la cédula y la papeleta aceptan un PDF; el reverso, no. */
  admitePdf: boolean
  nombre: string
  valor: FotoCapturada | null
  onChange: (foto: FotoCapturada | null) => void
  error?: string
}

/**
 * Una foto por la guía de captura (docs/diseno-actualizacion-documentos-identidad.md,
 * 6.3): tomarla o elegirla, encuadrarla, revisar que se lea, y verla en
 * grande antes de enviarla.
 *
 * Dos botones y no uno: con `capture`, algunos celulares abren la cámara y no
 * dejan elegir de la galería.
 */
export function CapturaDocumento({ etiqueta, documento, admitePdf, nombre, valor, onChange, error }: Props) {
  const c = useCapturaDocumento({ admitePdf, nombre, onChange })
  const tipos = admitePdf ? 'image/jpeg,image/png,application/pdf' : 'image/jpeg,image/png'

  return (
    <Input.Wrapper label={etiqueta} withAsterisk error={error}>
      <Paper withBorder p="sm" mt={4} radius="md">
        {valor ? (
          <Stack gap="xs">
            {valor.esPdf || !valor.url ? (
              <Group gap="xs" wrap="nowrap">
                <IconFileTypePdf size={20} />
                <Text size="sm" truncate>{valor.archivo.name}</Text>
              </Group>
            ) : (
              <>
                {/* Una URL local de la foto recién recortada: next/image no aplica. */}
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={valor.url} alt={etiqueta} className={classes.resultado} />
                <Anchor href={valor.url} target="_blank" size="xs" ta="center">Verla en grande</Anchor>
              </>
            )}
            {valor.medida?.advertida && (
              <Text size="xs" c="dimmed">La envía aunque parecía borrosa: Talento Humano lo verá.</Text>
            )}
            <Group justify="center">
              <Button variant="default" size="xs" leftSection={<IconReplace size={14} />} onClick={() => c.quitar(valor)}>
                Cambiar
              </Button>
            </Group>
          </Stack>
        ) : c.borrosa?.url ? (
          <Stack gap="xs">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={c.borrosa.url} alt={etiqueta} className={classes.resultado} />
            <Alert variant="light" color="amber" icon={<IconAlertTriangle size={16} />}>
              La foto parece borrosa. ¿La toma de nuevo? Si los números se leen bien, puede usarla así.
            </Alert>
            <Group justify="center" gap="sm">
              <Button onClick={c.tomarOtra}>Tomar otra</Button>
              <Button variant="default" onClick={c.usarAsi}>Usarla así</Button>
            </Group>
          </Stack>
        ) : c.fuente ? (
          <EncuadreDocumento url={c.fuente} documento={documento} procesando={c.procesando}
            onListo={(area, rotacion) => void c.usarEncuadre(area, rotacion)} onOtra={c.soltarFuente} />
        ) : (
          <Stack gap="xs" align="center" py="xs">
            <Group gap="sm" justify="center">
              <FileButton onChange={c.elegir} accept="image/jpeg,image/png" capture="environment">
                {(props) => <Button leftSection={<IconCamera size={16} />} {...props}>Tomar foto</Button>}
              </FileButton>
              <FileButton onChange={c.elegir} accept={tipos}>
                {(props) => <Button variant="default" leftSection={<IconFolderOpen size={16} />} {...props}>Elegir archivo</Button>}
              </FileButton>
            </Group>
            <Text size="xs" c="dimmed" ta="center">
              {admitePdf ? 'Foto JPG o PNG, o un PDF, de hasta 10 MB.' : 'Foto JPG o PNG de hasta 10 MB.'}
            </Text>
          </Stack>
        )}
      </Paper>
    </Input.Wrapper>
  )
}
