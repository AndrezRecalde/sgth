'use client'

import { Alert, Stack, Text } from '@mantine/core'
import { IconCalendarOff } from '@tabler/icons-react'
import { DataState, DetailList, PageHeader, PageShell, SectionCard, StatusBadge } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { ROUTES } from '@/config/routes'
import { AsistenciaMensual } from '@/features/pasantias/components/AsistenciaMensual'
import { EvaluacionFinal } from '@/features/pasantias/components/EvaluacionFinal'
import { DIAS_SEMANA, TONO_SITUACION_PASANTIA } from '@/features/pasantias/constants/pasantias'
import { useMiPasante } from '@/features/pasantias/hooks/useSeguimiento'
import type { SituacionPasantia } from '@/features/pasantias/services/tiposPasantia'
import { formatFecha } from '@/lib/fecha'

/** Las situaciones de una pasantía todavía registrada: salen de sus fechas. */
const SITUACIONES_DE_REGISTRADA: SituacionPasantia[] = ['por_iniciar', 'en_curso', 'por_cerrar']

/**
 * Un estudiante en «Mis pasantes» (docs/diseno-pasantias.md, 6.5): su
 * práctica y su asistencia, que el tutor confirma mes por mes con la hoja de firmas.
 */
export function MiPasanteView({ id }: { id: number }) {
  const { data: p, isLoading, error, refetch } = useMiPasante(id)
  const dias = p ? DIAS_SEMANA.filter((d) => p.dias_jornada.includes(d.value)).map((d) => d.corto).join(', ') : ''
  const tutorAcademico = p ? [p.tutor_academico_nombre, p.tutor_academico_correo, p.tutor_academico_telefono].filter(Boolean).join(' · ') : ''
  // Una terminada sigue aquí mientras le falte confirmar algún mes (revisión del #768).
  const registrada = !!p && SITUACIONES_DE_REGISTRADA.includes(p.situacion)
  const terminada = p?.situacion === 'terminada' && !!p.fecha_fin_real

  return (
    <PageShell>
      <PageHeader
        title={p?.estudiante ?? 'Estudiante'}
        description={p ? `${p.modalidad_etiqueta} · ${p.institucion} · ${p.carrera}` : undefined}
        estado={p && <StatusBadge tone={TONO_SITUACION_PASANTIA[p.situacion]}>{p.situacion_etiqueta}</StatusBadge>}
        backHref={ROUTES.PORTAL.MIS_PASANTES}
        backLabel="Mis pasantes"
      />

      <DataState loading={isLoading} error={error} onRetry={refetch} empty={!p}>
        {p && (
          <Stack gap="md">
            {terminada && (
              <Alert color={SEMANTIC_COLOR.warning} icon={<IconCalendarOff size={18} />} title={`Terminó antes de tiempo el ${formatFecha(p.fecha_fin_real)}`}>
                <Text size="sm">Confirme su asistencia hasta ese día: de ella sale la constancia de las horas que cumplió.</Text>
              </Alert>
            )}

            <SectionCard title="Práctica">
              <DetailList
                items={[
                  { label: 'Unidad', value: p.unidad },
                  { label: 'Período', value: `${formatFecha(p.fecha_inicio)} – ${formatFecha(p.fecha_fin_real ?? p.fecha_fin_prevista)}` },
                  { label: 'Horario', value: `${dias}, de ${p.hora_entrada} a ${p.hora_salida}` },
                  { label: 'Nivel o semestre', value: p.nivel },
                  { label: 'Tutor académico', value: tutorAcademico, ancho: true },
                  {
                    label: 'Actividades planificadas',
                    value: <Text size="sm" style={{ whiteSpace: 'pre-line' }}>{p.actividades_planificadas}</Text>,
                    ancho: true,
                  },
                ]}
              />
            </SectionCard>

            <SectionCard title="Asistencia" description="Cuando termine cada mes, confírmelo con la hoja de firmas del estudiante: anote solo las faltas u otras horas.">
              <AsistenciaMensual pasantiaId={p.id} />
            </SectionCard>

            <SectionCard title="Evaluación final" description="Desde diez días antes del fin. El formato de la institución educativa, si lo pide, se llena aparte.">
              <EvaluacionFinal pasantiaId={p.id} registrada={registrada} />
            </SectionCard>
          </Stack>
        )}
      </DataState>
    </PageShell>
  )
}
