'use client'

import { Button, Group, Stack, Text } from '@mantine/core'
import { IconDeviceFloppy } from '@tabler/icons-react'
import { DataState, SgthTable, confirmar, notificar } from '@/components/ui'
import { useEdicionAsistencia } from '../hooks/useEdicionAsistencia'
import { useAsistencia, useGuardarAsistencia } from '../hooks/useSeguimiento'
import { getColumnasAsistencia } from './asistencia.columns'
import { AvanceAsistencia } from './AvanceAsistencia'

interface Props {
  pasantiaId: number
  /** Las horas de un día de la jornada: con ellas se llena una semana. */
  horasDiarias: number
}

/**
 * La asistencia de una pasantía (docs/diseno-pasantias.md, 6.5): el avance y
 * la hoja de firmas por semanas. El tutor —o Talento Humano— la pasa al
 * sistema; se pueden llenar varias semanas y guardarlas de una vez. La usan la
 * ficha de Talento Humano, «Mis pasantes» y «Mi equipo».
 */
export function TablaAsistencia({ pasantiaId, horasDiarias }: Props) {
  const { data: asistencia, isLoading, error, refetch } = useAsistencia(pasantiaId)
  const guardar = useGuardarAsistencia(pasantiaId)
  const edicion = useEdicionAsistencia(asistencia, horasDiarias)
  const editable = Boolean(asistencia?.editable)
  const cuantas = edicion.tocadas.length

  const enviar = () => {
    const semanas = edicion.aGuardar()
    const hacer = () =>
      guardar.mutateAsync(semanas).then(edicion.descartar).catch((e) => {
        const { enSemanas, sueltos } = edicion.recibirErrores(e, semanas)
        // Un error puede caer en una columna que no se ve, como las actividades.
        const enTabla = enSemanas === 1 ? 'Hay 1 dato por corregir' : `Hay ${enSemanas} datos por corregir`
        const mensajes = [...(enSemanas ? [`${enTabla} en las semanas marcadas con «Revisar».`] : []), ...sueltos]
        if (mensajes.length) notificar.error('No se guardó ninguna semana', mensajes.join(' '))
      })

    if (!edicion.conJornadaDiferenciada) return void hacer()
    confirmar({
      title: 'Horas fuera del horario',
      message: 'Hay horas en un fin de semana o un feriado. Cuentan como jornada diferenciada: suman horas, no días de asistencia.',
      confirmLabel: 'Guardar así',
      onConfirm: () => void hacer(),
    })
  }

  return (
    <DataState loading={isLoading} error={error} onRetry={refetch} empty={!asistencia}>
      {asistencia && (
        <Stack gap="md">
          <AvanceAsistencia resumen={asistencia.resumen} />

          {editable && (
            <Group justify="space-between" wrap="wrap" gap="sm">
              <Text size="xs" c="dimmed">
                Pase la hoja de firmas: las horas de cada día o, con el menú del día, la falta. Los días en gris no están en el horario.
              </Text>
              <Group gap="xs">
                <Button variant="default" size="xs" disabled={!cuantas} onClick={edicion.descartar}>Descartar</Button>
                <Button size="xs" leftSection={<IconDeviceFloppy size={14} />} disabled={!cuantas} loading={guardar.isPending} onClick={enviar}>
                  {cuantas > 1 ? `Guardar ${cuantas} semanas` : 'Guardar'}
                </Button>
              </Group>
            </Group>
          )}

          <SgthTable
            records={asistencia.semanas}
            columns={getColumnasAsistencia(edicion, editable)}
            idAccessor="semana"
            minHeight={120}
            noRecordsText="Sin semanas"
          />
        </Stack>
      )}
    </DataState>
  )
}
