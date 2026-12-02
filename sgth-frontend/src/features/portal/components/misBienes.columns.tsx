import { Box, Text, type MantineTheme } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions, type TableAction } from '@/components/ui'
import { dineroConMiles } from '@/lib/dinero'
import { formatFecha } from '@/lib/fecha'
import type { MiBien, MiEquipoTic } from '@/types/api'

/**
 * En un teléfono quedan el bien, la compra y las acciones: el código no cabe
 * en su columna y pasa arriba del nombre.
 */
const DESDE_SM = (theme: MantineTheme) => `(min-width: ${theme.breakpoints.sm})`
const DESDE_MD = (theme: MantineTheme) => `(min-width: ${theme.breakpoints.md})`

/**
 * El código y, debajo, el anterior: el de la etiqueta vieja que muchos bienes
 * todavía llevan pegada. Si no cabe en una línea, el anterior baja entero,
 * porque cortado en los guiones se lee mal; en un teléfono se deja cortar
 * (`partible`), porque entero no le deja sitio a la compra.
 */
function CodigoDelBien({ bien, partible = false }: { bien: MiBien; partible?: boolean }) {
  return (
    <div>
      <Text size="sm" fw={600}>{bien.codigo}</Text>
      {bien.codigo_anterior && (
        <Text size="xs" c="dimmed">
          Anterior: <span style={partible ? undefined : { whiteSpace: 'nowrap' }}>{bien.codigo_anterior}</span>
        </Text>
      )}
    </div>
  )
}

/**
 * Los bienes que Olympo tiene a su nombre (diseño, 5.1). Cada dato de abajo
 * va debajo del principal, y no en su columna, para que el bien y la
 * categoría tengan espacio: con siete columnas el nombre quedaba en dos
 * palabras por línea a ancho de escritorio.
 */
export function columnasMisBienes(accionesDe: (b: MiBien) => TableAction[]): DataTableColumn<MiBien>[] {
  return [
    {
      accessor: 'codigo',
      title: 'Código',
      visibleMediaQuery: DESDE_SM,
      render: (b) => <CodigoDelBien bien={b} />,
    },
    {
      accessor: 'nombre',
      title: 'Bien',
      render: (b) => (
        <div>
          <Box hiddenFrom="sm" mb={4}><CodigoDelBien bien={b} partible /></Box>
          <Text size="sm" fw={500}>{b.nombre}</Text>
          {b.descripcion && <Text size="xs" c="dimmed" lineClamp={2}>{b.descripcion}</Text>}
        </div>
      ),
    },
    { accessor: 'categoria', title: 'Categoría', visibleMediaQuery: DESDE_SM },
    {
      // El valor es el de compra, no el actual, y no se suma al pie (D3):
      // sumado se leería como una deuda.
      accessor: 'valor_compra',
      title: 'Compra',
      width: 110,
      textAlign: 'right',
      render: (b) => (
        <div>
          <Text size="sm">{dineroConMiles(b.valor_compra)}</Text>
          <Text size="xs" c="dimmed">{formatFecha(b.fecha_compra)}</Text>
        </div>
      ),
    },
    {
      // Desde cuándo lo tiene, por el último traspaso aprobado, y con qué
      // documento (D2). Sin traspaso, le llegó con el ingreso del bien.
      accessor: 'desde',
      title: 'Desde',
      width: 160,
      visibleMediaQuery: DESDE_MD,
      render: (b) => (
        <div>
          <Text size="sm">{formatFecha(b.desde)}</Text>
          {b.documento_desde && <Text size="xs" c="dimmed">{b.documento_desde}</Text>}
        </div>
      ),
    },
    { accessor: 'acciones', title: '', width: 50, render: (b) => <TableActions actions={accionesDe(b)} /> },
  ]
}

/**
 * Los equipos de TIC que no están entre sus bienes de Olympo: los que usa sin
 * ser su custodio y los que TIC le asignó sin respaldo en Olympo (D11).
 */
export function columnasMisEquiposTic(accionesDe: (e: MiEquipoTic) => TableAction[]): DataTableColumn<MiEquipoTic>[] {
  return [
    {
      accessor: 'codigo',
      title: 'Equipo',
      render: (e) => (
        <div>
          <Text size="sm" fw={600}>{e.codigo ?? '—'}</Text>
          <Text size="xs" c="dimmed">{[e.tipo, e.marca, e.modelo].filter(Boolean).join(' · ')}</Text>
        </div>
      ),
    },
    {
      accessor: 'serie',
      title: 'Serie',
      width: 160,
      visibleMediaQuery: DESDE_SM,
      render: (e) => e.serie ?? '—',
    },
    {
      accessor: 'es_custodio',
      title: 'Su relación',
      render: (e) => (
        <div>
          <StatusBadge>{e.es_custodio ? 'Custodio en TIC' : 'Lo usa'}</StatusBadge>
          {e.sin_respaldo_en_olympo && (
            <Text size="xs" c="dimmed" mt={4}>
              Si este equipo está a su cargo, pida a Activos Fijos y Bodega que lo registre a su nombre.
            </Text>
          )}
        </div>
      ),
    },
    { accessor: 'acciones', title: '', width: 50, render: (e) => <TableActions actions={accionesDe(e)} /> },
  ]
}
