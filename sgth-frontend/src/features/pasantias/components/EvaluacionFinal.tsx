'use client'

import { useState } from 'react'
import { Button, Group, Stack, Text } from '@mantine/core'
import { IconClipboardCheck, IconDownload } from '@tabler/icons-react'
import { DataState, DetailList, StatusBadge } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { useDescargarInforme, useEvaluacion } from '../hooks/useCierre'
import { EvaluacionModal } from './EvaluacionModal'

/**
 * La evaluación final del tutor y su informe impreso (docs/diseno-pasantias.md,
 * 6.6). La registra el tutor —o Talento Humano, si la pasa del papel— desde
 * diez días antes del fin; sin ella no se cierra la pasantía.
 */
export function EvaluacionFinal({ pasantiaId, registrada = true }: { pasantiaId: number; registrada?: boolean }) {
  const { data, isLoading, error, refetch } = useEvaluacion(pasantiaId)
  const informe = useDescargarInforme(pasantiaId)
  const [abierta, setAbierta] = useState(false)
  const evaluacion = data?.evaluacion

  return (
    <DataState loading={isLoading} error={error} onRetry={refetch} empty={!data}>
      {data && (
        <Stack gap="sm">
          {evaluacion ? (
            <>
              <Group gap="xs">
                <Text size="sm" fw={600}>{evaluacion.puntaje} sobre 100</Text>
                <StatusBadge tone={evaluacion.resultado === 'favorable' ? 'success' : 'danger'}>{evaluacion.resultado_etiqueta}</StatusBadge>
              </Group>
              <DetailList
                columnas={2}
                items={[
                  ...evaluacion.criterios.map((c) => ({ label: c.etiqueta, value: `${c.valor} de 5` })),
                  { label: 'Fortalezas', value: evaluacion.fortalezas, ancho: true },
                  { label: 'Aspectos por mejorar', value: evaluacion.por_mejorar, ancho: true },
                  { label: 'Evaluó', value: `${evaluacion.evaluador ?? '—'} · ${formatFecha(evaluacion.evaluado_en?.slice(0, 10))}`, ancho: true },
                ]}
              />
            </>
          ) : (
            <Text size="sm" c="dimmed">
              {!registrada ? 'No se registró.'
                : data.habilitada ? 'Todavía no se registra.'
                : `Se registra desde el ${formatFecha(data.abre_el)}, diez días antes del fin.`}
            </Text>
          )}

          <Group gap="xs">
            {data.editable && (
              <Button size="xs" variant="light" leftSection={<IconClipboardCheck size={14} />} onClick={() => setAbierta(true)}>
                {evaluacion ? 'Corregir la evaluación' : 'Registrar la evaluación'}
              </Button>
            )}
            {evaluacion && (
              <Button size="xs" variant="default" leftSection={<IconDownload size={14} />} loading={informe.isPending} onClick={() => informe.mutate()}>
                Informe final
              </Button>
            )}
          </Group>

          {abierta && <EvaluacionModal pasantiaId={pasantiaId} datos={data} onClose={() => setAbierta(false)} />}
        </Stack>
      )}
    </DataState>
  )
}
