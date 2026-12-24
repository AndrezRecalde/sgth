import { Group, Text } from '@mantine/core'
import { IconCalendarEvent, IconTrash } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import type { CalendarioDeFeriados, DiaNoLaborable } from '../services/feriadoService'
import { diaDeLaSemana } from '../utils/feriados'

function Fecha({ fecha }: { fecha: string }) {
  return (
    <div>
      <Text size="sm">{formatFecha(fecha)}</Text>
      <Text size="xs" c="dimmed">{diaDeLaSemana(fecha)}</Text>
    </div>
  )
}

interface Opciones {
  calendario: CalendarioDeFeriados
  onCambiar: (dia: DiaNoLaborable) => void
  onQuitar: (dia: DiaNoLaborable) => void
}

/**
 * El calendario de un año. «Se descansa» va junto al nombre: es la fecha que
 * cuenta en los plazos, la que ordena la tabla y la que queda a la vista en un
 * teléfono.
 */
export function columnasFeriados({ calendario, onCambiar, onQuitar }: Opciones): DataTableColumn<DiaNoLaborable>[] {
  return [
    {
      accessor: 'nombre',
      title: 'Feriado',
      render: (d) => (
        <div>
          <Text size="sm" fw={500}>{d.nombre}</Text>
          {d.anio !== calendario.anio && <Text size="xs" c="dimmed">Del calendario de {d.anio}</Text>}
          {d.norma && <Text size="xs" c="dimmed">{d.norma}</Text>}
        </div>
      ),
    },
    {
      accessor: 'descanso',
      title: 'Se descansa',
      // Angosta para que la etiqueta baje y no la corte la columna fija de
      // acciones en un teléfono.
      width: 160,
      render: (d) => (
        <Group gap={4}>
          <Fecha fecha={d.descanso} />
          {d.trasladado && <StatusBadge>Trasladado</StatusBadge>}
        </Group>
      ),
    },
    { accessor: 'fecha', title: 'Fecha', width: 150, render: (d) => <Fecha fecha={d.fecha} /> },
    { accessor: 'tipo', title: 'Tipo', width: 200, render: (d) => <StatusBadge>{d.tipo_etiqueta}</StatusBadge> },
    ...(calendario.puede_gestionar
      ? [{
          accessor: 'acciones',
          title: '',
          width: 50,
          render: (d: DiaNoLaborable) => (d.puede_cambiar || d.puede_quitar) && (
            <TableActions
              actions={[
                {
                  label: 'Cambiar el descanso',
                  icon: <IconCalendarEvent size={14} />,
                  hidden: !d.puede_cambiar,
                  onClick: () => onCambiar(d),
                },
                {
                  label: 'Quitar',
                  icon: <IconTrash size={14} />,
                  color: 'red',
                  hidden: !d.puede_quitar,
                  onClick: () => onQuitar(d),
                },
              ]}
            />
          ),
        }]
      : []),
  ]
}
