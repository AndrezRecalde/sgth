import { Box, Group, Text } from '@mantine/core'
import {
  IconCalendarPlus, IconChartBar, IconLock, IconPencil, IconTrash,
} from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import type { CampanaDocumentos } from '@/types/api'
import { TONO_ESTADO_CAMPANA } from '../constants/documentosIdentidad'

interface Acciones {
  onAvance:    (c: CampanaDocumentos) => void
  onEditar:    (c: CampanaDocumentos) => void
  onProrrogar: (c: CampanaDocumentos) => void
  onCerrar:    (c: CampanaDocumentos) => void
  onEliminar:  (c: CampanaDocumentos) => void
}

/** «Todos», o las unidades y los regímenes elegidos (diseño, 4.4). */
export function alcanceDe(c: CampanaDocumentos): string {
  const partes = [
    c.alcance.unidades.map((u) => u.nombre).join(', '),
    c.alcance.regimenes.map((r) => r.etiqueta).join(', '),
  ].filter(Boolean)

  return partes.length ? partes.join(' · ') : 'Todos los servidores'
}

/**
 * La lista de campañas de documentos
 * (docs/diseno-actualizacion-documentos-identidad.md, 7.2): qué piden, a
 * quién, cuándo y cómo van.
 */
export function getCampanasDocumentosColumns(a: Acciones): DataTableColumn<CampanaDocumentos>[] {
  return [
    {
      accessor: 'nombre',
      title: 'Campaña',
      // Sin ancho mínimo, las columnas fijas la dejaban en unos 100px y el
      // nombre se partía en cuatro o cinco líneas, también a 1280px.
      render: (c) => (
        <Box miw={200}>
          <Text size="sm" fw={500}>{c.nombre}</Text>
          <Text size="xs" c="dimmed">{c.tipos_documento.map((d) => d.etiqueta).join(' y ')}</Text>
        </Box>
      ),
    },
    {
      accessor: 'alcance',
      title: 'A quién',
      render: (c) => <Text size="sm" lineClamp={2} miw={180}>{alcanceDe(c)}</Text>,
    },
    {
      accessor: 'abre_el',
      title: 'Fechas',
      width: 130,
      render: (c) => (
        <div>
          <Text size="sm">{formatFecha(c.abre_el)}</Text>
          <Text size="sm">al {formatFecha(c.cierra_el)}</Text>
        </div>
      ),
    },
    {
      accessor: 'estado',
      title: 'Estado',
      width: 120,
      render: (c) => <StatusBadge tone={TONO_ESTADO_CAMPANA[c.estado]}>{c.estado_etiqueta}</StatusBadge>,
    },
    {
      accessor: 'resumen',
      title: 'Entregaron todo',
      width: 130,
      render: ({ resumen }) => (resumen
        ? (
          <Group gap={4} wrap="nowrap">
            <Text size="sm" fw={500}>{resumen.completos}</Text>
            <Text size="sm" c="dimmed">de {resumen.alcanzados}</Text>
          </Group>
        )
        : <Text size="xs" c="dimmed">Todavía no abre</Text>),
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (c) => (
        <TableActions
          actions={[
            { label: 'Ver avance', icon: <IconChartBar size={14} />, onClick: () => a.onAvance(c) },
            {
              label: c.estado === 'abierta' ? 'Cambiar nombre e instrucciones' : 'Editar',
              icon: <IconPencil size={14} />,
              hidden: c.estado === 'cerrada',
              onClick: () => a.onEditar(c),
            },
            {
              label: 'Prorrogar',
              icon: <IconCalendarPlus size={14} />,
              hidden: c.estado !== 'abierta',
              onClick: () => a.onProrrogar(c),
            },
            {
              label: 'Cerrar ahora',
              icon: <IconLock size={14} />,
              hidden: c.estado !== 'abierta',
              onClick: () => a.onCerrar(c),
            },
            {
              label: 'Eliminar',
              icon: <IconTrash size={14} />,
              color: 'red',
              hidden: c.estado !== 'programada',
              onClick: () => a.onEliminar(c),
            },
          ]}
        />
      ),
    },
  ]
}
