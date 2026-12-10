'use client'

import { Alert, Container, Group, Paper, SimpleGrid, Skeleton, Stack, Text, Title } from '@mantine/core'
import { IconAlertTriangle, IconCalendarStats, IconClock, IconLinkOff, IconPercentage } from '@tabler/icons-react'
import { isAxiosError } from 'axios'
import { DetailList, SectionHeading, StatCard, StatusBadge } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { TONO_SITUACION_PASANTIA } from '../constants/pasantias'
import { useAvanceEstudiante } from '../hooks/useEnlaceEstudiante'
import type { AvanceEstudiante } from '../services/enlaceEstudianteService'
import { DocumentoEstudiante } from './DocumentoEstudiante'
import { MesesEstudiante } from './MesesEstudiante'

const datosDe = (a: AvanceEstudiante) => [
  { label: 'Institución educativa', value: a.institucion, ancho: true },
  { label: 'Carrera', value: [a.carrera, a.nivel].filter(Boolean).join(' · '), ancho: true },
  { label: 'Unidad', value: a.unidad, ancho: true },
  { label: 'Tutor', value: a.tutor },
  { label: 'Período', value: `Del ${formatFecha(a.desde)} al ${formatFecha(a.hasta)}` },
  { label: 'Horario', value: a.horario, ancho: true },
]

/**
 * Lo que abre el enlace personal del estudiante (docs/diseno-pasantias.md,
 * 9.1): su práctica, su asistencia confirmada mes a mes y, al cerrar, su
 * certificado o su constancia. Sin cuenta y de solo lectura.
 */
export function AvanceEstudianteView({ codigo }: { codigo: string }) {
  const { data, isLoading, error } = useAvanceEstudiante(codigo)

  // Solo un 404 dice que el enlace no abre. Un 429 —30 consultas por minuto
  // por IP— o un fallo de red no dicen nada del enlace.
  const estado = isAxiosError(error) ? error.response?.status : undefined

  return (
    <Container size="sm" py="xl">
      <Stack gap="lg">
        <div>
          <Title order={1} size="h2">Avance de su pasantía</Title>
          <Text size="sm" c="dimmed">GAD Provincial de Esmeraldas · Dirección de Talento Humano</Text>
        </div>

        {isLoading && <Skeleton height={320} radius="lg" />}

        {error && estado !== 404 && (
          <Alert variant="light" color="amber" icon={<IconAlertTriangle size={18} />} title="No se pudo cargar ahora">
            {estado === 429
              ? 'Se hicieron demasiadas consultas desde esta red. Espere un minuto y vuelva a cargar la página.'
              : 'El sistema no respondió. Intente de nuevo en unos minutos.'}
          </Alert>
        )}

        {estado === 404 && (
          <Alert variant="light" color="red" icon={<IconLinkOff size={18} />} title="Este enlace no abre">
            Puede que Talento Humano lo haya cambiado por otro o lo haya anulado. Pídale el enlace vigente.
          </Alert>
        )}

        {data && (
          <>
            <Paper withBorder radius="lg" p="lg">
              <Stack gap="md">
                <Group justify="space-between" align="flex-start" gap="sm">
                  <div>
                    <Text fw={600} size="lg">{data.nombre_completo}</Text>
                    <Text size="sm" c="dimmed">{data.modalidad}</Text>
                  </div>
                  <StatusBadge tone={TONO_SITUACION_PASANTIA[data.situacion]}>{data.situacion_etiqueta}</StatusBadge>
                </Group>
                <DetailList items={datosDe(data)} />
              </Stack>
            </Paper>

            <SimpleGrid cols={{ base: 1, sm: 3 }} spacing="md">
              <StatCard
                label="Horas cumplidas"
                value={data.horas_requeridas ? `${data.horas} de ${data.horas_requeridas}` : data.horas}
                icon={IconClock}
                hint={data.horas_requeridas ? 'Las que pide su institución' : undefined}
              />
              <StatCard
                label="Asistencia"
                value={data.porcentaje === null ? '—' : `${data.porcentaje} %`}
                icon={IconPercentage}
                tone={data.porcentaje === null ? 'neutral' : data.porcentaje >= data.minimo ? 'success' : 'warning'}
                hint={`Mínimo ${data.minimo} % para el certificado`}
              />
              <StatCard label="Meses confirmados" value={`${data.meses_confirmados} de ${data.meses_total}`} icon={IconCalendarStats} />
            </SimpleGrid>

            <Paper withBorder radius="lg" p="lg">
              <Stack gap="sm">
                <SectionHeading title="Asistencia por mes" />
                <Text size="xs" c="dimmed">
                  Un mes cuenta cuando su tutor o Talento Humano lo confirma con la hoja de firmas.
                  Si algo no coincide con la hoja, hable con su tutor.
                </Text>
                <MesesEstudiante meses={data.meses} />
              </Stack>
            </Paper>

            <DocumentoEstudiante codigo={codigo} avance={data} />
          </>
        )}
      </Stack>
    </Container>
  )
}
