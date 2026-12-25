import { Box, Stack, Text } from '@mantine/core'
import { IconArrowBackUp, IconCircleCheck, IconFileDownload, IconTrash } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { formatFecha, formatFechaHora } from '@/lib/fecha'
import { plural } from '@/lib/plural'
import type { EnvioDeclaraciones } from '@/types/api'

interface Acciones {
  onDescargar:    (e: EnvioDeclaraciones) => void
  onMarcarSubido: (e: EnvioDeclaraciones) => void
  onQuitarSubido: (e: EnvioDeclaraciones) => void
  onDescartar:    (e: EnvioDeclaraciones) => void
}

/** Los archivos generados para la Contraloría (docs/diseno-declaraciones-juramentadas.md, 4.4). */
export function getEnviosDeDeclaracionesColumns(a: Acciones): DataTableColumn<EnvioDeclaraciones>[] {
  return [
    {
      accessor: 'desde',
      title: 'Archivo',
      render: (e) => (
        <Box miw={170}>
          <Text size="sm" fw={500}>{formatFecha(e.desde)} al {formatFecha(e.hasta)}</Text>
          <Text size="xs" c="dimmed">{plural(e.filas, 'declaración', 'declaraciones')}</Text>
        </Box>
      ),
    },
    {
      accessor: 'subido_en',
      title: 'Estado',
      width: 210,
      render: (e) => (
        <Stack gap={2} align="flex-start">
          <StatusBadge tone={e.subido_en ? 'success' : 'warning'}>{e.subido_en ? 'Subido' : 'Por subir'}</StatusBadge>
          {e.subido_en && (
            <Text size="xs" c="dimmed">{[formatFecha(e.subido_en), e.subido_por].filter(Boolean).join(' · ')}</Text>
          )}
        </Stack>
      ),
    },
    {
      accessor: 'generado_en',
      title: 'Generado',
      width: 190,
      render: (e) => (
        <Stack gap={2}>
          <Text size="sm">{formatFechaHora(e.generado_en)}</Text>
          {e.generado_por && <Text size="xs" c="dimmed">{e.generado_por}</Text>}
        </Stack>
      ),
    },
    {
      accessor: 'nota',
      title: 'Nota',
      render: ({ nota }) => <Box miw={160}><Text size="sm" c={nota ? undefined : 'dimmed'}>{nota ?? '—'}</Text></Box>,
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (e) => (
        <TableActions actions={[
          { label: 'Descargar', icon: <IconFileDownload size={14} />, onClick: () => a.onDescargar(e) },
          { label: 'Marcar como subido', icon: <IconCircleCheck size={14} />, hidden: !!e.subido_en, onClick: () => a.onMarcarSubido(e) },
          { label: 'Quitar la marca', icon: <IconArrowBackUp size={14} />, hidden: !e.subido_en, onClick: () => a.onQuitarSubido(e) },
          { label: 'Descartar', icon: <IconTrash size={14} />, color: 'red', hidden: !!e.subido_en, onClick: () => a.onDescartar(e) },
        ]} />
      ),
    },
  ]
}
