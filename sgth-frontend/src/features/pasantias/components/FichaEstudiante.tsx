import { Button } from '@mantine/core'
import { IconEdit } from '@tabler/icons-react'
import { DetailList, SectionCard } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { OPCIONES_GENERO } from '../constants/pasantias'
import type { Pasante } from '../services/tiposPasantia'

interface Props {
  pasante: Pasante
  /** Sin ella, la ficha es de consulta. */
  onCorregir?: () => void
}

/** Los datos del estudiante. Sirven para todas sus pasantías. */
export function FichaEstudiante({ pasante: p, onCorregir }: Props) {
  const contacto = [p.contacto_emergencia_nombre, p.contacto_emergencia_parentesco, p.contacto_emergencia_telefono].filter(Boolean).join(' · ')
  const representante = [p.representante_nombre, p.representante_parentesco, p.representante_documento, p.representante_telefono].filter(Boolean).join(' · ')

  return (
    <SectionCard
      title="Estudiante"
      actions={onCorregir && <Button variant="subtle" size="xs" leftSection={<IconEdit size={14} />} onClick={onCorregir}>Corregir</Button>}
    >
      <DetailList
        items={[
          { label: p.tipo_documento === 'cedula' ? 'Cédula' : 'Pasaporte', value: p.numero_documento },
          { label: 'Fecha de nacimiento', value: formatFecha(p.fecha_nacimiento) },
          { label: 'Género', value: OPCIONES_GENERO.find((o) => o.value === p.genero)?.label },
          { label: 'Autoidentificación étnica', value: p.autoidentificacion_etnica_etiqueta },
          { label: 'Correo', value: p.correo },
          { label: 'Teléfono', value: p.telefono },
          { label: 'Contacto de emergencia', value: contacto },
          {
            label: 'Discapacidad',
            value: p.tiene_discapacidad ? `${p.tipo_discapacidad_etiqueta ?? 'Sí'}, ${p.porcentaje_discapacidad ?? '—'} %` : 'No',
          },
          ...(representante ? [{ label: 'Representante', value: representante, ancho: true }] : []),
        ]}
      />
    </SectionCard>
  )
}
