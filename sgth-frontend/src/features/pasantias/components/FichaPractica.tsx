import { Button } from '@mantine/core'
import { IconEdit } from '@tabler/icons-react'
import { DetailList, SectionCard } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import type { Pasantia } from '../services/tiposPasantia'

interface Props {
  pasantia: Pasantia
  onCorregir?: () => void
}

/** De dónde viene: la institución educativa, el convenio y el oficio. */
export function FichaPractica({ pasantia: p, onCorregir }: Props) {
  const tutorAcademico = [p.tutor_academico_nombre, p.tutor_academico_correo, p.tutor_academico_telefono].filter(Boolean).join(' · ')

  return (
    <SectionCard
      title="Práctica"
      description={p.modalidad_etiqueta}
      actions={onCorregir && <Button variant="subtle" size="xs" leftSection={<IconEdit size={14} />} onClick={onCorregir}>Corregir</Button>}
    >
      <DetailList
        items={[
          { label: 'Institución educativa', value: p.institucion_siglas ? `${p.institucion} (${p.institucion_siglas})` : p.institucion },
          { label: 'Convenio', value: p.convenio_numero ? `N.º ${p.convenio_numero}` : 'Sin convenio: basta el oficio' },
          { label: 'Carrera', value: p.carrera },
          { label: 'Nivel o semestre', value: p.nivel },
          {
            label: 'Oficio de la institución',
            value: `N.º ${p.oficio_institucion_numero}, del ${formatFecha(p.oficio_institucion_fecha)}`,
          },
          { label: 'Lo firma', value: `${p.oficio_institucion_firmante}, ${p.oficio_institucion_cargo}` },
          { label: 'Tutor académico', value: tutorAcademico },
          { label: 'Oficio de aceptación (Quipux)', value: p.oficio_aceptacion_quipux ?? 'Todavía no' },
        ]}
      />
    </SectionCard>
  )
}
