'use client'

import { useState } from 'react'
import { Button, Select, TextInput } from '@mantine/core'
import { useDebouncedValue, useDisclosure } from '@mantine/hooks'
import { IconBuildingBank, IconPlus } from '@tabler/icons-react'
import { DataState, PageHeader, PageShell, SgthTable, Toolbar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { InstitucionModal } from '@/features/pasantias/components/InstitucionModal'
import { getColumnasInstituciones } from '@/features/pasantias/components/instituciones.columns'
import { OPCIONES_TIPO_INSTITUCION } from '@/features/pasantias/constants/pasantias'
import { useInstituciones } from '@/features/pasantias/hooks/useInstituciones'
import { usePuedeGestionarPasantias } from '@/features/pasantias/hooks/usePuedeGestionarPasantias'
import type { InstitucionEducativa, TipoInstitucionEducativa } from '@/features/pasantias/services/institucionesService'

const RETARDO_BUSQUEDA_MS = 300

const OPCIONES_ESTADO = [
  { value: '1', label: 'Activas' },
  { value: '0', label: 'Desactivadas' },
]

/**
 * El catálogo de instituciones educativas (docs/diseno-pasantias.md, 6.8). Se
 * arma a medida que llegan estudiantes; no se importa el listado nacional.
 */
export function InstitucionesView() {
  const compacto = useContainedInput('sm')
  const puedeGestionar = usePuedeGestionarPasantias()

  const [buscar, setBuscar] = useState('')
  const [tipo, setTipo] = useState<TipoInstitucionEducativa | null>(null)
  const [estado, setEstado] = useState<string | null>(null)
  const [buscarConRetardo] = useDebouncedValue(buscar.trim(), RETARDO_BUSQUEDA_MS)

  const { data: instituciones = [], isLoading, error, refetch } = useInstituciones({
    buscar: buscarConRetardo || undefined,
    tipo: tipo ?? undefined,
    activa: estado === null ? undefined : estado === '1',
  })

  const [modalAbierto, modal] = useDisclosure(false)
  const [editando, setEditando] = useState<InstitucionEducativa | null>(null)

  const nueva = () => {
    setEditando(null)
    modal.open()
  }
  const columnas = getColumnasInstituciones({
    onEditar: puedeGestionar
      ? (i) => {
          setEditando(i)
          modal.open()
        }
      : undefined,
  })
  const hayFiltros = Boolean(buscarConRetardo || tipo || estado)

  return (
    <PageShell>
      <PageHeader
        title="Instituciones educativas"
        description="Universidades, escuelas politécnicas, institutos y colegios de los que vienen los estudiantes."
        actions={
          puedeGestionar && (
            <Button variant="light" leftSection={<IconPlus size={16} />} onClick={nueva}>
              Registrar institución
            </Button>
          )
        }
      />

      <Toolbar>
        <TextInput label="Buscar" placeholder="Nombre o siglas" {...compacto} value={buscar} onChange={(e) => setBuscar(e.currentTarget.value)} />
        <Select
          label="Tipo"
          clearable
          data={OPCIONES_TIPO_INSTITUCION}
          {...compacto}
          value={tipo}
          onChange={(v) => setTipo(OPCIONES_TIPO_INSTITUCION.find((o) => o.value === v)?.value ?? null)}
        />
        <Select label="Estado" clearable data={OPCIONES_ESTADO} {...compacto} value={estado} onChange={setEstado} />
      </Toolbar>

      <DataState
        loading={isLoading}
        error={error}
        onRetry={refetch}
        empty={!instituciones.length}
        emptyProps={{
          icon: IconBuildingBank,
          title: hayFiltros ? 'Ninguna institución con esos filtros' : 'Todavía no hay instituciones registradas',
          description: hayFiltros
            ? 'Cambie o quite los filtros.'
            : 'Registre la universidad, instituto o colegio antes de su convenio.',
          action: !hayFiltros && puedeGestionar ? <Button variant="light" onClick={nueva}>Registrar institución</Button> : undefined,
        }}
      >
        <SgthTable records={instituciones} columns={columnas} idAccessor="id" />
      </DataState>

      <InstitucionModal opened={modalAbierto} institucion={editando} onClose={modal.close} />
    </PageShell>
  )
}
