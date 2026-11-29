import { Text } from '@mantine/core'
import { IconEye, IconFileDownload } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { TableActions } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { puedeDescargarPdf } from '../utils/estadoAccionPersonal'
import type { MovimientoPersonal } from '@/types/api'
import { EstadoAccionBadge } from './EstadoAccionBadge'

type Handlers = {
  onVerDetalle: (movimiento: MovimientoPersonal) => void
  onDescargarPdf: (movimiento: MovimientoPersonal) => void
  /** Id de la acción cuyo PDF se está generando, para deshabilitar su opción. */
  descargandoId: number | null
}

export const getMovimientoColumns = ({
  onVerDetalle, onDescargarPdf, descargandoId,
}: Handlers): DataTableColumn<MovimientoPersonal>[] => [
  {
    accessor: 'etiqueta',
    title: 'Tipo',
    render: ({ etiqueta, causal_etiqueta }) => (
      <div>
        <Text size="sm" fw={500}>{etiqueta}</Text>
        {causal_etiqueta && (
          <Text size="xs" c="dimmed">{causal_etiqueta}</Text>
        )}
      </div>
    ),
  },
  {
    accessor: 'descripcion',
    title: 'Descripción',
    render: ({ descripcion }) => (
      <Text size="sm" c="dimmed" lineClamp={2}>{descripcion}</Text>
    ),
  },
  {
    accessor: 'periodo',
    title: 'Período',
    width: 190,
    render: (m) => (
      <Text size="sm">
        {m.fecha_inicio
          ? `${formatFecha(m.fecha_inicio)} → ${formatFecha(m.fecha_fin)}`
          : formatFecha(m.fecha_efectiva)}
      </Text>
    ),
  },
  {
    accessor: 'autorizado_por_usuario',
    title: 'Autorizado por',
    render: (m) => (
      <Text size="sm" c="dimmed">
        {m.autorizado_por_usuario?.nombre_completo ?? '—'}
      </Text>
    ),
  },
  {
    accessor: 'estado',
    title: 'Estado',
    width: 150,
    render: (m) => <EstadoAccionBadge m={m} />,
  },
  {
    accessor: 'acciones',
    title: '',
    width: 50,
    // El detalle concentra revisar, editar, avanzar y descargar; se deja
    // aparte solo el atajo de PDF, que es la acción más frecuente sobre
    // acciones ya registradas.
    render: (m) => (
      <TableActions
        actions={[
          {
            label: 'Ver detalle',
            icon: <IconEye size={14} />,
            onClick: () => onVerDetalle(m),
          },
          {
            // No siempre es una acción de personal: a una autoridad electa no
            // se le emite —lleva su constancia— y el obrero lleva su hoja de
            // registro interno. El menú las llamaba a las tres «Acción de
            // Personal», el mismo error que el nombre del archivo (N1).
            label: puedeDescargarPdf(m)
              ? 'Descargar el documento'
              : 'Sin documento imprimible',
            icon: <IconFileDownload size={14} />,
            disabled: descargandoId === Number(m.id)
              || !puedeDescargarPdf(m),
            onClick: () => onDescargarPdf(m),
          },
        ]}
      />
    ),
  },
]
