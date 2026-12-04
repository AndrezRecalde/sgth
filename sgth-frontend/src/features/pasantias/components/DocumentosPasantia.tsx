'use client'

import { useState } from 'react'
import { Button, Group, Stack, Text } from '@mantine/core'
import { IconDownload, IconFiles, IconTrash, IconUpload } from '@tabler/icons-react'
import { EmptyState, SectionCard, TableActions, confirmar } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import { useDescargarDocumento, useQuitarDocumento } from '../hooks/useDocumentosPasantia'
import type { DocumentoPasantia, Pasantia } from '../services/tiposPasantia'
import { SubirDocumentoModal } from './SubirDocumentoModal'

interface Props {
  pasantia: Pasantia
  puedeGestionar: boolean
}

/**
 * Los documentos de la pasantía (docs/diseno-pasantias.md, 6.4): los que pide
 * la lista de Talento Humano (D8) y los que se suben después. Se suben
 * mientras no esté anulada; se quitan mientras esté registrada.
 */
export function DocumentosPasantia({ pasantia, puedeGestionar }: Props) {
  const [subiendo, setSubiendo] = useState(false)
  const descargar = useDescargarDocumento(pasantia.id)
  const quitar = useQuitarDocumento(pasantia.id)
  const puedeSubir = puedeGestionar && pasantia.estado !== 'anulada'
  const puedeQuitar = puedeGestionar && pasantia.estado === 'registrada'

  const alQuitar = (d: DocumentoPasantia) =>
    confirmar({
      title: 'Quitar documento',
      message: `Se quita «${d.nombre}» (${d.tipo_etiqueta}). Úselo para un archivo subido por error.`,
      confirmLabel: 'Quitar',
      destructiva: true,
      onConfirm: () => quitar.mutate(d),
    })

  return (
    <SectionCard
      title="Documentos"
      // Sin documentos, el botón va en el vacío: dos iguales a la vista confunden.
      actions={puedeSubir && pasantia.documentos.length > 0 && (
        <Button variant="subtle" size="xs" leftSection={<IconUpload size={14} />} onClick={() => setSubiendo(true)}>Subir documento</Button>
      )}
    >
      <Stack gap="sm">
        {pasantia.documentos.length === 0 && (
          <EmptyState
            icon={IconFiles}
            title="Sin documentos"
            description="Suba el oficio de la institución educativa, la copia de la cédula y el certificado de matrícula."
            action={puedeSubir ? <Button variant="light" onClick={() => setSubiendo(true)}>Subir documento</Button> : undefined}
          />
        )}
        {pasantia.documentos.map((d) => (
          <Group key={d.id} justify="space-between" wrap="nowrap" gap="sm">
            <Stack gap={0} style={{ minWidth: 0 }}>
              <Text size="sm" fw={500}>{d.tipo_etiqueta}</Text>
              <Text size="xs" c="dimmed" truncate>
                {d.nombre}{d.subido_en ? ` · ${formatFecha(d.subido_en.slice(0, 10))}` : ''}{d.observacion ? ` · ${d.observacion}` : ''}
              </Text>
            </Stack>
            <TableActions
              actions={[
                { label: 'Descargar', icon: <IconDownload size={14} />, onClick: () => descargar.mutate(d) },
                { label: 'Quitar', icon: <IconTrash size={14} />, color: 'red', onClick: () => alQuitar(d), hidden: !puedeQuitar },
              ]}
            />
          </Group>
        ))}
        {pasantia.documentos_faltantes.length > 0 && pasantia.estado !== 'anulada' && (
          <Text size="xs" c={SEMANTIC_COLOR.warning}>
            Faltan: {pasantia.documentos_faltantes.map((f) => f.etiqueta.toLowerCase()).join(', ')}.
          </Text>
        )}
      </Stack>

      {subiendo && <SubirDocumentoModal pasantia={pasantia} onClose={() => setSubiendo(false)} />}
    </SectionCard>
  )
}
