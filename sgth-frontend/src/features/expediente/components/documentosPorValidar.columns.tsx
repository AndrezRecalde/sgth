import { Box, Group, Stack, Text } from '@mantine/core'
import { IconAlertTriangle, IconFolder, IconSearch } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import type { EntregaDocumento } from '@/types/api'

interface Acciones {
  onRevisar:    (e: EntregaDocumento) => void
  onExpediente: (e: EntregaDocumento) => void
}

export const nombreDelServidor = (e: EntregaDocumento) =>
  [e.servidor?.apellido, e.servidor?.segundo_apellido, e.servidor?.nombre, e.servidor?.segundo_nombre].filter(Boolean).join(' ')

/** Lo que conviene saber antes de abrirla: la guía no la midió, o advirtió. */
export function avisosDeLaEntrega(e: EntregaDocumento): string[] {
  return [
    e.es_pdf && 'PDF subido por el servidor, sin revisión de la guía.',
    e.advertida_por_nitidez && 'La guía advirtió que una foto parecía borrosa y el servidor la envió así.',
  ].filter((a): a is string => Boolean(a))
}

/**
 * La bandeja «Documentos por validar»
 * (docs/diseno-actualizacion-documentos-identidad.md, 7.3): de quién es cada
 * entrega, qué es, de qué campaña y cuándo llegó.
 */
export function getDocumentosPorValidarColumns(a: Acciones): DataTableColumn<EntregaDocumento>[] {
  return [
    {
      accessor: 'servidor',
      title: 'Servidor',
      render: (e) => (
        <Box miw={200}>
          <Text size="sm" fw={500}>{nombreDelServidor(e)}</Text>
          <Text size="xs" c="dimmed">{e.servidor?.cedula}{e.servidor?.unidad ? ` · ${e.servidor.unidad}` : ''}</Text>
        </Box>
      ),
    },
    {
      accessor: 'tipo_documento',
      title: 'Documento',
      width: 210,
      render: (e) => (
        <Stack gap={2}>
          <Text size="sm">{e.tipo_documento_etiqueta}</Text>
          {e.tipo_certificado_etiqueta && <Text size="xs" c="dimmed">{e.tipo_certificado_etiqueta}</Text>}
          {e.es_pdf && <StatusBadge size="xs" variant="outline">PDF</StatusBadge>}
        </Stack>
      ),
    },
    {
      accessor: 'campana',
      title: 'Campaña',
      render: (e) => <Text size="sm" lineClamp={2} miw={140}>{e.campana?.nombre ?? 'Fuera de campaña'}</Text>,
    },
    {
      accessor: 'created_at',
      title: 'Llegó',
      width: 110,
      render: (e) => <Text size="sm">{formatFecha(e.created_at)}</Text>,
    },
    {
      accessor: 'avisos',
      title: 'Antes de revisar',
      width: 260,
      render: (e) => {
        const avisos = avisosDeLaEntrega(e)
        return avisos.length
          ? (
            <Stack gap={4}>
              {avisos.map((aviso) => (
                <Group key={aviso} gap={4} wrap="nowrap" align="flex-start">
                  <Text c={SEMANTIC_COLOR.warning} lh={1} mt={2}><IconAlertTriangle size={12} /></Text>
                  <Text size="xs" c={SEMANTIC_COLOR.warning}>{aviso}</Text>
                </Group>
              ))}
            </Stack>
          )
          : <Text size="xs" c="dimmed">Sin observaciones.</Text>
      },
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (e) => (
        <TableActions
          actions={[
            { label: 'Revisar', icon: <IconSearch size={14} />, onClick: () => a.onRevisar(e) },
            { label: 'Abrir expediente', icon: <IconFolder size={14} />, onClick: () => a.onExpediente(e) },
          ]}
        />
      ),
    },
  ]
}
