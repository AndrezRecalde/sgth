import { Stack, Text } from '@mantine/core'
import { IconCalendarCheck, IconDownload } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import type { MesAsistencia } from '../services/tiposPasantia'
import { diaMes } from '../utils/asistenciaMes'

interface Opciones {
  editable: boolean
  /** Talento Humano y el auditor descargan la hoja; el tutor y el jefe, no. */
  puedeVerHojas: boolean
  onConfirmar: (mes: MesAsistencia) => void
  onDescargarHoja: (mes: MesAsistencia) => void
}

/** «diciembre de 2026» → «Diciembre de 2026»: solo la primera letra. */
const conMayuscula = (texto: string) => texto.charAt(0).toUpperCase() + texto.slice(1)

/** Si tiene una confirmación, aunque una ampliación la haya dejado incompleta: sus cifras se enseñan. */
const tieneConfirmacion = (m: MesAsistencia) => m.confirmado || m.incompleto

const situacion = (m: MesAsistencia) =>
  m.confirmado ? <StatusBadge tone="success">Confirmado</StatusBadge>
    // Una ampliación le agregó días del horario: falta completarlo (revisión del #764).
    : m.incompleto ? <StatusBadge tone="warning">Confirmado hasta el {diaMes(m.confirmado_hasta ?? m.hasta)}</StatusBadge>
    : m.pendiente ? <StatusBadge tone="danger">Por confirmar</StatusBadge>
    // Ningún día del horario: no se pide (segunda revisión del #764).
    : m.sin_jornada ? <StatusBadge tone="neutral">Sin días del horario</StatusBadge>
    : <StatusBadge tone="neutral">{m.dias[0]?.futuro ? 'Por venir' : 'En curso'}</StatusBadge>

const etiquetaDeLaAccion = (m: MesAsistencia) =>
  m.confirmado ? 'Corregir el mes' : m.incompleto ? 'Completar el mes' : 'Confirmar el mes'

/** La asistencia mes por mes (docs/diseno-pasantias.md, 6.5). Lo de un mes sin confirmar no se enseña. */
export function getColumnasMeses({ editable, puedeVerHojas, onConfirmar, onDescargarHoja }: Opciones): DataTableColumn<MesAsistencia>[] {
  return [
    {
      accessor: 'mes',
      title: 'Mes',
      render: (m) => (
        <Stack gap={2}>
          <Text size="sm" fw={500}>{conMayuscula(m.etiqueta)}</Text>
          {situacion(m)}
        </Stack>
      ),
    },
    {
      accessor: 'dias_asistidos',
      title: 'Días',
      width: 110,
      render: (m) => (tieneConfirmacion(m) ? `${m.dias_asistidos} de ${m.dias_programados}` : '—'),
    },
    {
      accessor: 'faltas_injustificadas',
      title: 'Faltas',
      width: 120,
      visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.sm})`,
      render: (m) => {
        if (!tieneConfirmacion(m)) return '—'
        const faltas = m.faltas_justificadas + m.faltas_injustificadas

        return faltas ? `${faltas} (${m.faltas_justificadas} justif.)` : 'Ninguna'
      },
    },
    {
      accessor: 'horas_total',
      title: 'Horas',
      width: 80,
      textAlign: 'right',
      render: (m) => (tieneConfirmacion(m) ? m.horas_total : '—'),
    },
    {
      accessor: 'confirmado_por',
      title: 'Confirmado por',
      visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.md})`,
      render: (m) => (tieneConfirmacion(m)
        ? <Text size="sm">{m.confirmado_por ?? '—'} · {formatFecha(m.confirmado_en?.slice(0, 10))}</Text>
        : '—'),
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (m) => (
        <TableActions
          actions={[
            {
              label: etiquetaDeLaAccion(m),
              icon: <IconCalendarCheck size={14} />,
              onClick: () => onConfirmar(m),
              hidden: !editable,
              disabled: !m.confirmable,
            },
            {
              label: 'Descargar la hoja',
              icon: <IconDownload size={14} />,
              onClick: () => onDescargarHoja(m),
              hidden: !puedeVerHojas,
              disabled: !m.hoja,
            },
          ]}
        />
      ),
    },
  ]
}
