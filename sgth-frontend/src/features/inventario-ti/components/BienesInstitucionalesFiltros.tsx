'use client'

import { Button, Select, TextInput } from '@mantine/core'
import { Toolbar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useOpcionesBienesInstitucionales } from '../hooks/useBienesInstitucionales'
import type { FiltrosBienesInstitucionales } from '../services/bienesInstitucionalesService'

/** Lo que se escribe; se aplica con un pequeño retardo, desde la vista. */
export interface TextosBienesInstitucionales {
  codigo: string
  servidor: string
}

interface Props {
  filtros: FiltrosBienesInstitucionales
  textos: TextosBienesInstitucionales
  onTextos: (cambio: Partial<TextosBienesInstitucionales>) => void
  onCambiar: (cambio: Partial<FiltrosBienesInstitucionales>) => void
  onLimpiar: () => void
  hayFiltros: boolean
}

const aNumero = (v: string | null) => (v ? Number(v) : undefined)

/**
 * Los filtros de «Bienes institucionales» (diseño, 5.2). La unidad es la del
 * custodio en Olympo y la ubicación es la del bien: son preguntas distintas
 * (D5), porque un bien puede estar en otra oficina que la de quien lo tiene.
 */
export function BienesInstitucionalesFiltros({ filtros, textos, onTextos, onCambiar, onLimpiar, hayFiltros }: Props) {
  const compacto = useContainedInput('sm')
  const { data: opciones } = useOpcionesBienesInstitucionales()

  return (
    <Toolbar actions={hayFiltros ? <Button variant="subtle" onClick={onLimpiar}>Quitar los filtros</Button> : undefined}>
      <TextInput
        label="Código"
        placeholder="Actual o anterior"
        {...compacto}
        value={textos.codigo}
        onChange={(e) => onTextos({ codigo: e.currentTarget.value })}
      />
      <TextInput
        label="Custodio"
        placeholder="Nombre o cédula"
        {...compacto}
        value={textos.servidor}
        onChange={(e) => onTextos({ servidor: e.currentTarget.value })}
      />
      <Select
        label="Unidad del custodio"
        placeholder="Todas"
        data={opciones?.unidades ?? []}
        searchable
        clearable
        {...compacto}
        value={filtros.unidad ?? null}
        onChange={(v) => onCambiar({ unidad: v ?? undefined })}
      />
      <Select
        label="Ubicación del bien"
        placeholder="Todas"
        data={(opciones?.ubicaciones ?? []).map((u) => ({ value: String(u.id), label: u.nombre }))}
        searchable
        clearable
        {...compacto}
        value={filtros.ubicacion_id ? String(filtros.ubicacion_id) : null}
        onChange={(v) => onCambiar({ ubicacion_id: aNumero(v) })}
      />
      <Select
        label="Categoría"
        placeholder="Todas"
        data={(opciones?.categorias ?? []).map((c) => ({ value: String(c.id), label: c.nombre }))}
        searchable
        clearable
        {...compacto}
        value={filtros.categoria_id ? String(filtros.categoria_id) : null}
        onChange={(v) => onCambiar({ categoria_id: aNumero(v) })}
      />
      <Select
        label="Custodia"
        placeholder="Con o sin custodio"
        data={[{ value: 'sin_custodio', label: 'Sin custodio' }]}
        clearable
        {...compacto}
        value={filtros.sin_custodio ? 'sin_custodio' : null}
        onChange={(v) => onCambiar({ sin_custodio: v ? 1 : undefined })}
      />
    </Toolbar>
  )
}
