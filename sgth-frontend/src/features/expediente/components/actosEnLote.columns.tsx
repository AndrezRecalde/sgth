import { Group, Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions, type TableAction } from '@/components/ui'
import { dinero } from '@/lib/dinero'
import { formatFecha } from '@/lib/fecha'
import { plural } from '@/lib/plural'
import type { LoteAccion } from '../services/contratoColectivoService'
import { ESTADO_LABELS, TONO_ACCION, cuentaPorEstado } from '../utils/estadoAccionPersonal'

export const esTraspaso = (l: LoteAccion) => l.tipo === 'traspaso_puesto'
export const esRevision = (l: LoteAccion) => l.tipo === 'revision_clasificacion'

const calculo = (l: LoteAccion) => (l.parametros.modo === 'porcentaje'
  ? `${l.parametros.valor} %`
  : `${dinero(l.parametros.valor)} adicionales`)

/** Las columnas de «Actos en lote»: qué lote, su respaldo y sus actos por estado. */
export function getActosEnLoteColumns(
  { accionesDe }: { accionesDe: (l: LoteAccion) => TableAction[] },
): DataTableColumn<LoteAccion>[] {
  return [
    {
      accessor: 'descripcion',
      title: 'Lote',
      render: (l) => (
        <div>
          <Text size="sm" fw={500}>
            {esTraspaso(l)
              ? `Traspaso de ${l.traspaso?.puesto ?? 'puesto'}: ${l.traspaso?.unidad_origen ?? '—'} → ${l.traspaso?.unidad_destino ?? '—'}`
              : esRevision(l)
                ? `${l.revision?.causal ?? 'Revisión'} de ${plural(l.revision?.puestos.length ?? 0, 'puesto', 'puestos')}`
                : `Incremento de ${calculo(l)}`} · desde el {formatFecha(l.fecha_efectiva)}
          </Text>
          {esRevision(l)
            ? (l.revision?.puestos ?? []).map((p) => (
              <Text key={p.puesto_id} size="xs" c="dimmed" lineClamp={1}>{p.antes} → {p.despues}</Text>
            ))
            : <Text size="xs" c="dimmed" lineClamp={1}>{l.descripcion}</Text>}
        </div>
      ),
    },
    {
      accessor: 'documento_origen',
      title: 'Respaldo',
      width: 220,
      render: (l) => (
        <div>
          <Text size="sm">{esTraspaso(l) ? `Informe UATH ${l.documento_origen}` : l.documento_origen}</Text>
          <Text size="xs" c="dimmed" lineClamp={1}>
            {esTraspaso(l)
              ? l.traspaso?.criterio
              : l.dictamen_presupuestario_ref ? `Dictamen ${l.dictamen_presupuestario_ref}` : 'Sin dictamen: no sube la remuneración'}
          </Text>
        </div>
      ),
    },
    {
      accessor: 'por_estado',
      title: 'Actos',
      width: 230,
      render: (l) => (
        <Group gap={4}>
          {(Object.entries(l.por_estado) as [keyof typeof ESTADO_LABELS, number][]).map(([estado, n]) => (
            // El tono del mapa de la bandeja: «Anulada» salía gris aquí y roja
            // allá, y «Borrador» ámbar aquí y gris allá (regla 06).
            <StatusBadge key={estado} tone={TONO_ACCION[estado]}>
              {cuentaPorEstado(estado, n)}
            </StatusBadge>
          ))}
        </Group>
      ),
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (l) => <TableActions actions={accionesDe(l)} />,
    },
  ]
}
