import { Text, Tooltip } from '@mantine/core'
import { IconArrowBackUp } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { TONO_EN_TRAMITE } from '../utils/estadoAccionPersonal'
import type { AusenciaTemporal, ReintegroAusencia } from '../services/ausenciaTemporalService'

/**
 * El plazo que resta, con dos matices: una ausencia puede no tener fin, y
 * puede no haber empezado todavía. En esa, «quedan N días» se leería como
 * tiempo de ausencia restante, y lo que importa es cuándo empieza (N6).
 */
function Restante({ dias, porVenir, desde }: { dias: number | null; porVenir: boolean; desde: string | null }) {
  if (porVenir) {
    return <StatusBadge tone="info">Empieza el {formatFecha(desde)}</StatusBadge>
  }

  if (dias === null) {
    return <StatusBadge>Sin fecha de fin</StatusBadge>
  }

  return (
    <StatusBadge tone={dias <= 30 ? 'warning' : 'neutral'}>
      {dias} día{dias === 1 ? '' : 's'}
    </StatusBadge>
  )
}

/** El reintegro de la fila: en trámite, o emitido con su fecha de regreso. */
function Reintegro({ reintegro }: { reintegro: ReintegroAusencia | null }) {
  if (!reintegro) return <Text size="sm" c="dimmed">—</Text>

  if (!reintegro.codigo_registro) {
    return (
      <Tooltip label="Está en la bandeja de acciones de personal, por suscribir y registrar" withArrow>
        <StatusBadge tone={TONO_EN_TRAMITE}>En trámite</StatusBadge>
      </Tooltip>
    )
  }

  return (
    <div>
      <Text size="sm">Regresa el {formatFecha(reintegro.fecha_regreso)}</Text>
      <Text size="xs" c="dimmed" ff="monospace">{reintegro.codigo_registro}</Text>
    </div>
  )
}

interface Opciones {
  /** ¿Quien mira puede preparar acciones para ese servidor? */
  puedePreparar: (servidorId: number | null) => boolean
  onReintegrar: (ausencia: AusenciaTemporal) => void
}

export const getAusenciaColumns = ({
  puedePreparar,
  onReintegrar,
}: Opciones): DataTableColumn<AusenciaTemporal>[] => [
  {
    accessor: 'servidor',
    title: 'Servidor ausente',
    render: (a) => (
      <div>
        <Text size="sm" fw={500}>{a.servidor.nombre || '—'}</Text>
        <Text size="xs" c="dimmed">{a.servidor.cedula ?? '—'}</Text>
      </div>
    ),
  },
  {
    accessor: 'puesto',
    title: 'Puesto y unidad',
    render: (a) => (
      <div>
        <Text size="sm">{a.puesto ?? '—'}</Text>
        <Text size="xs" c="dimmed">{a.unidad ?? '—'}</Text>
      </div>
    ),
  },
  {
    accessor: 'etiqueta',
    title: 'Motivo',
    render: (a) => (
      <div>
        <Text size="sm">{a.etiqueta ?? '—'}</Text>
        {a.codigo_registro && (
          <Text size="xs" c="dimmed" ff="monospace">{a.codigo_registro}</Text>
        )}
      </div>
    ),
  },
  {
    accessor: 'periodo',
    title: 'Período',
    width: 190,
    render: (a) => (
      <div>
        <Text size="sm">{formatFecha(a.desde)} – {a.hasta ? formatFecha(a.hasta) : 'sin fin'}</Text>
        <Restante dias={a.dias_restantes} porVenir={a.por_venir} desde={a.desde} />
      </div>
    ),
  },
  {
    accessor: 'reemplazo',
    title: 'Cobertura',
    render: (a) => {
      // La subrogación también cubre: la jefatura se cubre así (hallazgo T14).
      if (!a.reemplazo && a.subrogacion) {
        return (
          <div>
            <Text size="sm" fw={500}>{a.subrogacion.servidor.nombre || '—'}</Text>
            <Text size="xs" c="dimmed">
              {a.subrogacion.estado === 'activa' ? 'Subroga' : 'Subrogará'}
              {a.subrogacion.desde ? ` desde el ${formatFecha(a.subrogacion.desde)}` : ''}
            </Text>
          </div>
        )
      }

      if (!a.reemplazo) {
        return (
          <Tooltip
            label={a.es_jefatura
              ? 'Es una jefatura: se cubre con subrogación o encargo, no con un reemplazo contratado'
              : 'Registre un Ingreso y Vinculación enlazado a esta ausencia'}
            withArrow
          >
            <StatusBadge tone="warning">Sin cubrir</StatusBadge>
          </Tooltip>
        )
      }

      return (
        <div>
          <Text size="sm" fw={500}>{a.reemplazo.servidor.nombre || '—'}</Text>
          <Text size="xs" c="dimmed" ff="monospace">
            {a.reemplazo.numero_contrato ?? 'sin número'}
          </Text>
        </div>
      )
    },
  },
  {
    accessor: 'reintegro',
    title: 'Reintegro',
    render: (a) => <Reintegro reintegro={a.reintegro} />,
  },
  {
    accessor: 'acciones',
    title: '',
    width: 50,
    render: (a) => (
      <TableActions
        actions={[
          {
            label: 'Reintegrar',
            icon: <IconArrowBackUp size={14} />,
            onClick: () => onReintegrar(a),
            // Uno por ausencia: si ya hay, se sigue en la bandeja. Por el
            // estado se deshabilita; se esconde solo por permiso (regla 06):
            // escondido, el menú desaparecía entero sin decir por qué.
            disabled: !!a.reintegro,
            hidden: !puedePreparar(a.servidor.id),
          },
        ]}
      />
    ),
  },
]
