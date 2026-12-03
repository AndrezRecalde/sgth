'use client'

import { Stack, Text } from '@mantine/core'
import { DataState, DetailList, PageHeader, PageShell, SectionCard, StatusBadge } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { TablaAsistencia } from '@/features/pasantias/components/TablaAsistencia'
import { DIAS_SEMANA, TONO_SITUACION_PASANTIA } from '@/features/pasantias/constants/pasantias'
import { useMiPasante } from '@/features/pasantias/hooks/useSeguimiento'
import { horasEntre } from '@/features/pasantias/utils/horario'
import { formatFecha } from '@/lib/fecha'

/**
 * Un estudiante en «Mis pasantes» (docs/diseno-pasantias.md, 6.5): su
 * práctica y la hoja de firmas por semanas, que el tutor pasa al sistema.
 */
export function MiPasanteView({ id }: { id: number }) {
  const { data: p, isLoading, error, refetch } = useMiPasante(id)
  const dias = p ? DIAS_SEMANA.filter((d) => p.dias_jornada.includes(d.value)).map((d) => d.corto).join(', ') : ''
  const tutorAcademico = p ? [p.tutor_academico_nombre, p.tutor_academico_correo, p.tutor_academico_telefono].filter(Boolean).join(' · ') : ''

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
            <SectionCard title="Práctica">
              <DetailList
                items={[
                  { label: 'Unidad', value: p.unidad },
                  { label: 'Período', value: `${formatFecha(p.fecha_inicio)} – ${formatFecha(p.fecha_fin_prevista)}` },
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

            <SectionCard title="Asistencia" description="Lo que dice la hoja de firmas de su institución, semana por semana. Puede pasar varias de una vez.">
              <TablaAsistencia pasantiaId={p.id} horasDiarias={horasEntre(p.hora_entrada, p.hora_salida)} />
            </SectionCard>
          </Stack>
        )}
      </DataState>
    </PageShell>
  )
}
