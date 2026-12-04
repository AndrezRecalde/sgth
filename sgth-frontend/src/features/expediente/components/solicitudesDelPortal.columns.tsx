import { Text } from '@mantine/core'
import { IconBan, IconFileText, IconPlayerPlay } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions, type TableAction } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import type { SolicitudAccion } from '@/features/portal/services/misSolicitudesService'
import { TONO_SOLICITUD_ACCION } from '@/features/portal/utils/estadoSolicitudAccion'

const nombre = (s: SolicitudAccion) => [s.servidor?.apellido, s.servidor?.nombre].filter(Boolean).join(' ') || '—'

/** Las columnas de «Solicitudes del portal». */
export function getSolicitudesDelPortalColumns(
  { accionesDe }: { accionesDe: (s: SolicitudAccion) => TableAction[] },
): DataTableColumn<SolicitudAccion>[] {
  return [
    {
      accessor: 'servidor',
      title: 'Servidor',
      render: (s) => (
        <div>
          <Text size="sm" fw={500}>{nombre(s)}</Text>
          <Text size="xs" c="dimmed">{s.servidor?.cedula}</Text>
        </div>
      ),
    },
    {
      accessor: 'tipo',
      title: 'Solicitud',
      render: (s) => (
        <div>
          <Text size="sm">{s.tipo_etiqueta}{s.causal_etiqueta ? ` — ${s.causal_etiqueta}` : ''}</Text>
          <Text size="xs" c="dimmed">{s.folio} · presentada el {formatFecha(s.fecha_presentacion)}</Text>
        </div>
      ),
    },
    {
      accessor: 'fecha_desde',
      // Muestra el rango «del … al …»: «Desde» nombraba solo la mitad.
      title: 'Período',
      width: 170,
      render: (s) => (s.fecha_hasta ? `${formatFecha(s.fecha_desde)} al ${formatFecha(s.fecha_hasta)}` : formatFecha(s.fecha_desde)),
    },
    {
      accessor: 'estado',
      title: 'Estado',
      width: 230,
      render: (s) => (
        <div>
          <StatusBadge tone={TONO_SOLICITUD_ACCION[s.estado]}>{s.estado_etiqueta}</StatusBadge>
          {s.aceptada_por_el_plazo && (
            <Text size="xs" c="dimmed" mt={2}>Se tiene por aceptada (Reglamento a la LOSEP, Art. 102)</Text>
          )}
          {s.estado === 'rechazada' && s.motivo_rechazo && <Text size="xs" c="dimmed" mt={2}>{s.motivo_rechazo}</Text>}
          {s.accion && <Text size="xs" c="dimmed" mt={2}>Acción {s.accion.codigo_registro ?? 'en borrador'}</Text>}
        </div>
      ),
    },
    { accessor: 'acciones', title: '', width: 50, render: (s) => <TableActions actions={accionesDe(s)} /> },
  ]
}

/*
| Las acciones de una fila. Por el estado de la solicitud se deshabilitan; se
| esconden solo por permiso (regla 06). Antes «Preparar» y «Rechazar»
| desaparecían fuera de «pendiente», y se ofrecían en la solicitud propia de
| quien mira, que el backend rechaza: nadie tramita sus propios actos (TH 24),
| como en las demás pestañas (revisión de diseño, 2026-12-02).
*/
export function accionesDeLaSolicitud(
  s: SolicitudAccion,
  { puedePreparar, onVerRespaldo, onPreparar, onRechazar }: {
    puedePreparar: (servidorId?: number | null) => boolean
    onVerRespaldo: (s: SolicitudAccion) => void
    onPreparar: (s: SolicitudAccion) => void
    onRechazar: (s: SolicitudAccion) => void
  },
): TableAction[] {
  const atendible = s.estado === 'pendiente'
  const sinPermiso = !puedePreparar(s.servidor?.id ?? null)

  return [
    { label: 'Ver el respaldo', icon: <IconFileText size={14} />, onClick: () => onVerRespaldo(s) },
    {
      label: 'Preparar la acción',
      icon: <IconPlayerPlay size={14} />,
      disabled: !atendible,
      hidden: sinPermiso,
      onClick: () => onPreparar(s),
    },
    {
      label: 'Rechazar',
      icon: <IconBan size={14} />,
      color: 'red',
      // La que venció el plazo se tiene por aceptada (Reglamento a la LOSEP, Art. 102).
      disabled: !atendible || s.aceptada_por_el_plazo,
      hidden: sinPermiso,
      onClick: () => onRechazar(s),
    },
  ]
}
