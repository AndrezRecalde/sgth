import { Button, Text } from '@mantine/core'
import { IconCalendarCheck, IconUserCheck } from '@tabler/icons-react'
import { DetailList, SectionCard, type DetailItem } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { dinero } from '@/lib/dinero'
import { formatFecha } from '@/lib/fecha'
import { DIAS_SEMANA } from '../constants/pasantias'
import type { Pasantia } from '../services/tiposPasantia'

interface Props {
  pasantia: Pasantia
  /** Designar a otro tutor. Sin ella, de consulta. */
  onCambiarTutor?: () => void
  /**
   * Anotar la salida del IESS de una pasantía ya cerrada o terminada, que no
   * se corrige: ese aviso se da después del último día. Mientras está
   * registrada, la fecha va en «Corregir la práctica».
   */
  onAnotarSalidaIess?: () => void
}

/** Dónde y cuándo hace la práctica, y quién es su tutor (D13). */
export function FichaJornada({ pasantia: p, onCambiarTutor, onAnotarSalidaIess }: Props) {
  const dias = DIAS_SEMANA.filter((d) => p.dias_jornada.includes(d.value)).map((d) => d.corto).join(', ')
  const tutor = p.tutor
    ? `${p.tutor}${p.tutor_designado_en ? ` · designado el ${formatFecha(p.tutor_designado_en.slice(0, 10))}` : ' · jefe de la unidad'}`
    : <Text size="sm" c={SEMANTIC_COLOR.warning}>Sin tutor: la unidad no tiene jefe</Text>

  const ministerio: DetailItem[] = p.es_pagada
    ? [
        { label: 'Reconocimiento mensual', value: dinero(p.reconocimiento_mensual) },
        { label: 'Certificación presupuestaria', value: p.certificacion_presupuestaria },
        { label: 'Aviso de entrada al IESS', value: p.iess_entrada && formatFecha(p.iess_entrada) },
        { label: 'Aviso de salida del IESS', value: p.iess_salida && formatFecha(p.iess_salida) },
      ]
    : [{ label: 'Horas que pide la institución', value: p.horas_requeridas }]

  return (
    <SectionCard
      title="En el GADPE"
      actions={onCambiarTutor ? (
        <Button variant="subtle" size="xs" leftSection={<IconUserCheck size={14} />} onClick={onCambiarTutor}>Designar tutor</Button>
      ) : onAnotarSalidaIess && (
        <Button variant="subtle" size="xs" leftSection={<IconCalendarCheck size={14} />} onClick={onAnotarSalidaIess}>
          {p.iess_salida ? 'Corregir la salida del IESS' : 'Anotar la salida del IESS'}
        </Button>
      )}
    >
      <DetailList
        items={[
          { label: 'Unidad', value: p.unidad },
          { label: 'Tutor', value: tutor },
          {
            label: 'Período',
            value: p.fecha_fin_real && p.fecha_fin_real !== p.fecha_fin_prevista
              ? `${formatFecha(p.fecha_inicio)} – ${formatFecha(p.fecha_fin_real)} (prevista hasta el ${formatFecha(p.fecha_fin_prevista)})`
              : `${formatFecha(p.fecha_inicio)} – ${formatFecha(p.fecha_fin_prevista)}`,
          },
          { label: 'Horario', value: `${dias}, de ${p.hora_entrada} a ${p.hora_salida} (${p.horas_semanales} h a la semana)` },
          ...ministerio,
          { label: 'Actividades planificadas', value: <Text size="sm" style={{ whiteSpace: 'pre-line' }}>{p.actividades_planificadas}</Text>, ancho: true },
        ]}
      />
    </SectionCard>
  )
}
