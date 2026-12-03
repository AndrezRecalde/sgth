import { Stack, Text, TextInput } from '@mantine/core'
import { IconCalendarCheck } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { DIAS_SEMANA } from '../constants/pasantias'
import type { EdicionAsistencia } from '../hooks/useEdicionAsistencia'
import type { SemanaAsistencia } from '../services/tiposPasantia'
import { CeldaDia } from './CeldaDia'

/** `2026-12-07` → `07/12`. */
const diaMes = (fecha: string) => `${fecha.slice(8, 10)}/${fecha.slice(5, 7)}`

/** Se edita una semana con algún día de la pasantía que ya llegó. */
export const semanaEditable = (s: SemanaAsistencia) => s.dias.some((d) => d.en_periodo && !d.futuro)

/** La tabla de asistencia: una fila por semana y una columna por día (docs/diseno-pasantias.md, 6.5). */
export function getColumnasAsistencia(edicion: EdicionAsistencia, editable: boolean): DataTableColumn<SemanaAsistencia>[] {
  const tocada = (s: SemanaAsistencia) => edicion.tocadas.includes(s.semana)

  return [
    {
      accessor: 'semana',
      title: 'Semana',
      width: 120,
      render: (s) => (
        <Stack gap={2}>
          <Text size="sm" fw={500}>{diaMes(s.dias[0].fecha)} – {diaMes(s.dias[6].fecha)}</Text>
          {edicion.conError(s.semana) ? <StatusBadge tone="danger">Revisar</StatusBadge>
            : tocada(s) ? <StatusBadge tone="warning">Sin guardar</StatusBadge>
            : s.pendiente ? <StatusBadge tone="danger">Pendiente</StatusBadge>
            : s.registrada ? <StatusBadge tone="success">Registrada</StatusBadge>
            : null}
        </Stack>
      ),
    },
    ...DIAS_SEMANA.map((d): DataTableColumn<SemanaAsistencia> => ({
      accessor: `dia${d.value}`,
      title: d.corto,
      width: 92,
      textAlign: 'center',
      render: (s) => (
        <CeldaDia
          dia={s.dias[d.value - 1]}
          valor={edicion.valorDe(s.semana, d.value)}
          editable={editable && semanaEditable(s)}
          error={edicion.errorDe(`${s.semana}.dias.${d.value}`)}
          onChange={(valor) => edicion.cambiarDia(s.semana, d.value, valor)}
        />
      ),
    })),
    {
      accessor: 'horas_total',
      title: 'Horas',
      width: 70,
      textAlign: 'right',
      render: (s) => <Text size="sm">{edicion.horasDe(s.semana)}</Text>,
    },
    {
      accessor: 'actividades',
      title: 'Actividades de la semana',
      width: 260,
      render: (s) => (
        <TextInput
          size="xs"
          aria-label={`Actividades de la semana del ${s.semana}`}
          placeholder={semanaEditable(s) ? 'Lo que hizo' : ''}
          disabled={!editable || !semanaEditable(s)}
          error={edicion.errorDe(`${s.semana}.actividades`)}
          value={edicion.actividadesDe(s.semana) ?? ''}
          onChange={(e) => edicion.cambiarActividades(s.semana, e.currentTarget.value)}
        />
      ),
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (s) => (
        <TableActions
          actions={[
            {
              label: 'Llenar con el horario',
              icon: <IconCalendarCheck size={14} />,
              onClick: () => edicion.llenarConHorario(s),
              hidden: !editable,
              disabled: !semanaEditable(s),
            },
          ]}
        />
      ),
    },
  ]
}
