'use client'

import { useState } from 'react'
import { ActionIcon, Group, Loader, SegmentedControl, Stack, Text } from '@mantine/core'
import { IconZoomIn, IconZoomOut } from '@tabler/icons-react'
import { useUrlDeBlob } from '@/hooks/useUrlDeBlob'
import type { EntregaDocumento } from '@/types/api'
import { useArchivoEntrega } from '../hooks/useDocumentosPorValidar'
import classes from './VisorEntrega.module.css'

interface Props {
  entrega: EntregaDocumento
}

const ZOOM = [0.5, 0.75, 1, 1.5, 2, 3]

/**
 * El documento en grande, para leerlo (diseño, 7.3): la foto con zoom, o el
 * PDF en el visor del navegador. La cédula en dos fotos se ve cara por cara.
 * Cada cara abierta queda en la bitácora (T5).
 */
export function VisorEntrega({ entrega }: Props) {
  const [cara, setCara] = useState<'archivo' | 'reverso'>('archivo')
  const [zoom, setZoom] = useState(2)
  const { data: blob, isLoading, error } = useArchivoEntrega(entrega, cara)
  const url = useUrlDeBlob(blob)
  const esPdf = blob?.type === 'application/pdf'

  return (
    <Stack gap="xs">
      <Group justify="space-between" gap="sm">
        {entrega.tiene_reverso
          ? (
            <SegmentedControl size="xs" value={cara} onChange={(v) => setCara(v === 'reverso' ? 'reverso' : 'archivo')}
              data={[{ value: 'archivo', label: 'Frente' }, { value: 'reverso', label: 'Reverso' }]} />
          )
          : <Text size="sm" c="dimmed">{entrega.es_pdf ? 'PDF' : 'Foto'}</Text>}
        {!esPdf && (
          <Group gap={4}>
            <ActionIcon variant="default" aria-label="Alejar" disabled={zoom === 0}
              onClick={() => setZoom((z) => Math.max(0, z - 1))}>
              <IconZoomOut size={16} />
            </ActionIcon>
            <Text size="xs" w={44} ta="center">{Math.round(ZOOM[zoom] * 100)} %</Text>
            <ActionIcon variant="default" aria-label="Acercar" disabled={zoom === ZOOM.length - 1}
              onClick={() => setZoom((z) => Math.min(ZOOM.length - 1, z + 1))}>
              <IconZoomIn size={16} />
            </ActionIcon>
          </Group>
        )}
      </Group>

      <div className={classes.visor}>
        {isLoading || !url
          ? (
            <div className={classes.centro}>
              {error ? <Text size="sm" c="red">No se pudo abrir el archivo de la entrega.</Text> : <Loader size="sm" />}
            </div>
          )
          : esPdf
            ? <iframe src={url} title={entrega.tipo_documento_etiqueta} className={classes.pdf} />
            : (
              // Una URL local del archivo traído del API: next/image no aplica.
              // eslint-disable-next-line @next/next/no-img-element
              <img src={url} alt={`${entrega.tipo_documento_etiqueta}, ${cara === 'reverso' ? 'reverso' : 'frente'}`}
                className={classes.imagen} style={{ width: `${ZOOM[zoom] * 100}%` }} />
            )}
      </div>
    </Stack>
  )
}
