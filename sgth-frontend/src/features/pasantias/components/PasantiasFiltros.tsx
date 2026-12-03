'use client'

import { Select, TextInput } from '@mantine/core'
import { Toolbar } from '@/components/ui'
import { useTodasUnidades } from '@/features/estructura/hooks/useUnidades'
import { useContainedInput } from '@/hooks/useContainedInput'
import { OPCIONES_SITUACION_PASANTIA } from '../constants/pasantias'
import { useInstituciones } from '../hooks/useInstituciones'
import { useModalidades } from '../hooks/useModalidades'
import type { FiltrosPasantias } from '../services/tiposPasantia'

interface Props {
  buscar: string
  onBuscar: (texto: string) => void
  filtros: FiltrosPasantias
  onCambiar: (cambio: Partial<FiltrosPasantias>) => void
}

/** Los filtros del listado (docs/diseno-pasantias.md, 6.10). La unidad trae también las que dependen de ella. */
export function PasantiasFiltros({ buscar, onBuscar, filtros, onCambiar }: Props) {
  const compacto = useContainedInput('sm')
  const { data: modalidades = [] } = useModalidades()
  const { data: instituciones = [] } = useInstituciones()
  const { data: unidades = [] } = useTodasUnidades()

  return (
    <Toolbar>
      <TextInput label="Buscar" placeholder="Nombre o documento" {...compacto} value={buscar} onChange={(e) => onBuscar(e.currentTarget.value)} />
      <Select
        label="Situación"
        clearable
        data={OPCIONES_SITUACION_PASANTIA}
        {...compacto}
        value={filtros.situacion ?? null}
        onChange={(v) => onCambiar({ situacion: OPCIONES_SITUACION_PASANTIA.find((o) => o.value === v)?.value })}
      />
      <Select
        label="Modalidad"
        clearable
        data={modalidades.map((m) => ({ value: m.modalidad, label: m.etiqueta }))}
        {...compacto}
        value={filtros.modalidad ?? null}
        onChange={(v) => onCambiar({ modalidad: modalidades.find((m) => m.modalidad === v)?.modalidad })}
      />
      <Select
        label="Institución"
        searchable
        clearable
        data={instituciones.map((i) => ({ value: String(i.id), label: i.siglas ?? i.nombre }))}
        {...compacto}
        value={filtros.institucion_educativa_id ? String(filtros.institucion_educativa_id) : null}
        onChange={(v) => onCambiar({ institucion_educativa_id: v ? Number(v) : undefined })}
      />
      <Select
        label="Unidad"
        searchable
        clearable
        data={unidades.map((u) => ({ value: String(u.id), label: u.nombre ?? '' }))}
        {...compacto}
        value={filtros.unidad_administrativa_id ? String(filtros.unidad_administrativa_id) : null}
        onChange={(v) => onCambiar({ unidad_administrativa_id: v ? Number(v) : undefined })}
      />
    </Toolbar>
  )
}
