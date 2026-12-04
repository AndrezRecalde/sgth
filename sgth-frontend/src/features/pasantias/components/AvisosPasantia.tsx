import { Alert, List, Text } from '@mantine/core'
import { IconAlertTriangle, IconBan, IconCalendarOff, IconLock } from '@tabler/icons-react'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import type { Pasantia } from '../services/tiposPasantia'

/** Cómo terminó la pasantía, si ya terminó, y lo que conviene revisar. */
export function AvisosPasantia({ pasantia: p }: { pasantia: Pasantia }) {
  return (
    <>
      {p.estado === 'anulada' && (
        <Alert color={SEMANTIC_COLOR.danger} icon={<IconBan size={18} />} title={`Anulada el ${formatFecha(p.anulada_en?.slice(0, 10))}`}>
          {p.motivo_anulacion}
        </Alert>
      )}
      {p.estado === 'finalizada' && (
        <Alert color={SEMANTIC_COLOR.success} icon={<IconLock size={18} />} title={`Cerrada el ${formatFecha(p.cerrada_en?.slice(0, 10))}`}>
          <Text size="sm">Llegó a su fin el {formatFecha(p.fecha_fin_real)}{p.cerrada_por ? `. La cerró ${p.cerrada_por}` : ''}.</Text>
        </Alert>
      )}
      {p.estado === 'terminada' && (
        <Alert color={SEMANTIC_COLOR.warning} icon={<IconCalendarOff size={18} />} title={`Terminó antes de tiempo el ${formatFecha(p.fecha_fin_real)}`}>
          <Text size="sm">{p.motivo_terminacion_etiqueta}: {p.detalle_terminacion}</Text>
        </Alert>
      )}
      {p.advertencias.length > 0 && (
        <Alert color={SEMANTIC_COLOR.warning} icon={<IconAlertTriangle size={18} />} title="Conviene revisar">
          <List size="sm">{p.advertencias.map((a) => <List.Item key={a}>{a}</List.Item>)}</List>
        </Alert>
      )}
    </>
  )
}
