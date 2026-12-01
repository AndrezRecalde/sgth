import { Text, type MantineTheme } from '@mantine/core'
import { IconEye } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { TableActions } from '@/components/ui'
import { dineroConMiles } from '@/lib/dinero'
import { formatFecha } from '@/lib/fecha'
import type { MiRolDePago, MiRolDePagoLinea, MiRolDePagoResumen } from '@/types/api'

/**
 * En un teléfono no caben las cinco cifras: se queda lo que se paga, y los
 * ingresos y descuentos están en el rol abierto.
 */
const DESDE_SM = (theme: MantineTheme) => `(min-width: ${theme.breakpoints.sm})`

/**
 * Los roles de un mes: uno por fila, con sus totales. El mes ya lo dice el
 * selector, así que cada fila dice qué nómina es y su período.
 */
export function columnasMisRolesPago(abrir: (rol: MiRolDePagoResumen) => void): DataTableColumn<MiRolDePagoResumen>[] {
  return [
    {
      accessor: 'tipo',
      title: 'Nómina',
      render: (r) => (
        <div>
          <Text size="sm" fw={500}>{r.tipo}</Text>
          <Text size="xs" c="dimmed">Del {formatFecha(r.periodo_desde)} al {formatFecha(r.periodo_hasta)}</Text>
        </div>
      ),
    },
    {
      accessor: 'total_ingresos',
      title: 'Ingresos',
      width: 130,
      textAlign: 'right',
      visibleMediaQuery: DESDE_SM,
      render: (r) => dineroConMiles(r.total_ingresos),
    },
    {
      accessor: 'total_descuentos',
      title: 'Descuentos',
      width: 130,
      textAlign: 'right',
      visibleMediaQuery: DESDE_SM,
      render: (r) => dineroConMiles(r.total_descuentos),
    },
    {
      accessor: 'a_pagar',
      title: 'A pagar',
      width: 130,
      textAlign: 'right',
      render: (r) => <Text size="sm" fw={600}>{dineroConMiles(r.a_pagar)}</Text>,
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (r) => <TableActions actions={[{ label: 'Ver rol', icon: <IconEye size={14} />, onClick: () => abrir(r) }]} />,
    },
  ]
}

/** El valor de una columna del rol: vacío en la columna que no le toca. */
const monto = (v: string | null) => (v === null ? '' : dineroConMiles(v))

/** Las líneas del rol, como las imprime Olympo, con los totales al pie. */
export function columnasLineasRolPago(rol: MiRolDePago): DataTableColumn<MiRolDePagoLinea>[] {
  return [
    {
      accessor: 'concepto',
      title: 'Concepto',
      footer: <Text size="sm" fw={700}>Totales</Text>,
    },
    // Sin ancho fijo: en un teléfono el concepto se parte en líneas y las
    // dos cifras caben enteras.
    {
      accessor: 'ingreso',
      title: 'Ingresos',
      noWrap: true,
      textAlign: 'right',
      render: (l) => monto(l.ingreso),
      footer: <Text size="sm" fw={700} ta="right">{dineroConMiles(rol.total_ingresos)}</Text>,
    },
    {
      accessor: 'descuento',
      title: 'Descuentos',
      noWrap: true,
      textAlign: 'right',
      render: (l) => monto(l.descuento),
      footer: <Text size="sm" fw={700} ta="right">{dineroConMiles(rol.total_descuentos)}</Text>,
    },
  ]
}
