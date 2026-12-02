import { Box, Text, type MantineTheme } from '@mantine/core'
import { IconEye } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { TableActions } from '@/components/ui'
import { dineroConMiles } from '@/lib/dinero'
import { formatFecha } from '@/lib/fecha'
import type { BienInstitucional, TraspasoOlympo } from '@/types/api'
import { CodigoBienOlympo } from './CodigoBienOlympo'
import { CustodioBienOlympo } from './CustodioBienOlympo'

const DESDE_SM = (theme: MantineTheme) => `(min-width: ${theme.breakpoints.sm})`
// En una laptop de 1366 px, con el menú lateral, siete columnas dejaban cada
// fila en cuatro o cinco líneas: la categoría y la ubicación esperan a una
// pantalla grande. Están en el detalle y en los filtros.
const DESDE_XL = (theme: MantineTheme) => `(min-width: ${theme.breakpoints.xl})`

/**
 * Los bienes de Olympo (diseño, 5.2). Como en «Mis bienes», el código anterior
 * va debajo del código y la fecha debajo del valor: con todas las columnas
 * sueltas el nombre del bien no cabía. En un teléfono el código pasa arriba
 * del nombre y la categoría y la ubicación se ven en el detalle.
 */
export function columnasBienesInstitucionales(abrir: (b: BienInstitucional) => void): DataTableColumn<BienInstitucional>[] {
  return [
    {
      accessor: 'codigo',
      title: 'Código',
      visibleMediaQuery: DESDE_SM,
      render: (b) => <CodigoBienOlympo codigo={b.codigo} codigoAnterior={b.codigo_anterior} />,
    },
    {
      accessor: 'nombre',
      title: 'Bien',
      render: (b) => (
        <div>
          <Box hiddenFrom="sm" mb={4}><CodigoBienOlympo codigo={b.codigo} codigoAnterior={b.codigo_anterior} partible /></Box>
          <Text size="sm" fw={500}>{b.nombre}</Text>
          {b.descripcion && <Text size="xs" c="dimmed" lineClamp={1}>{b.descripcion}</Text>}
        </div>
      ),
    },
    { accessor: 'categoria', title: 'Categoría', visibleMediaQuery: DESDE_XL },
    {
      accessor: 'custodio',
      title: 'Custodio',
      visibleMediaQuery: DESDE_SM,
      render: (b) => <CustodioBienOlympo custodio={b.custodio} />,
    },
    {
      accessor: 'ubicacion',
      title: 'Ubicación',
      visibleMediaQuery: DESDE_XL,
      render: (b) => b.ubicacion ?? '—',
    },
    {
      // Con ese nombre (D7): es el de compra, no el actual.
      accessor: 'valor_compra',
      title: 'Valor de compra',
      width: 120,
      textAlign: 'right',
      render: (b) => (
        <div>
          <Text size="sm">{dineroConMiles(b.valor_compra)}</Text>
          <Text size="xs" c="dimmed">{formatFecha(b.fecha_compra)}</Text>
        </div>
      ),
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (b) => <TableActions actions={[{ label: 'Ver detalle', icon: <IconEye size={14} />, onClick: () => abrir(b) }]} />,
    },
  ]
}

/**
 * Hacia dónde fue en un traspaso: la persona, un custodio externo o, si no
 * fue a nadie, la ubicación. Sin nada, volvió sin destino anotado.
 */
function destino(t: TraspasoOlympo): string {
  return t.a ?? (t.ubicacion ? `Ubicación: ${t.ubicacion}` : 'Sin destino anotado')
}

/**
 * El historial de traspasos de un bien, del más antiguo al último (diseño,
 * 5.2). Sin origen, salió de bodega o le llegó con el ingreso del bien.
 */
export function columnasTraspasosOlympo(): DataTableColumn<TraspasoOlympo>[] {
  return [
    { accessor: 'fecha', title: 'Fecha', width: 100, render: (t) => formatFecha(t.fecha) },
    {
      accessor: 'a',
      title: 'Movimiento',
      render: (t) => (
        <div>
          <Text size="sm">{destino(t)}</Text>
          <Text size="xs" c="dimmed">De: {t.de ?? 'bodega o ingreso'}</Text>
        </div>
      ),
    },
    { accessor: 'documento', title: 'Documento', render: (t) => t.documento ?? '—' },
  ]
}
