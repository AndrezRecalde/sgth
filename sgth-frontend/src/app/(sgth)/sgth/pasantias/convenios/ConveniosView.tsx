'use client'

import { useState } from 'react'
import { Button, Select, TextInput } from '@mantine/core'
import { useDebouncedValue, useDisclosure } from '@mantine/hooks'
import { IconFileCertificate, IconPlus } from '@tabler/icons-react'
import { DataState, PageHeader, PageShell, SgthTable, Toolbar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { ConvenioModal } from '@/features/pasantias/components/ConvenioModal'
import { getColumnasConvenios } from '@/features/pasantias/components/convenios.columns'
import { ModalidadesCard } from '@/features/pasantias/components/ModalidadesCard'
import { TerminarConvenioModal } from '@/features/pasantias/components/TerminarConvenioModal'
import { OPCIONES_SITUACION_CONVENIO } from '@/features/pasantias/constants/pasantias'
import { useConvenios, useDescargarConvenio } from '@/features/pasantias/hooks/useConvenios'
import { useInstituciones } from '@/features/pasantias/hooks/useInstituciones'
import { usePuedeGestionarPasantias } from '@/features/pasantias/hooks/usePuedeGestionarPasantias'
import type { Convenio, SituacionConvenio } from '@/features/pasantias/services/conveniosService'

const RETARDO_BUSQUEDA_MS = 300

/**
 * Los convenios del GADPE con las instituciones educativas y las modalidades
 * que recibe la institución (docs/diseno-pasantias.md, 6.2 y 6.8). Talento
 * Humano los registra; el auditor los consulta.
 */
export function ConveniosView() {
  const compacto = useContainedInput('sm')
  const puedeGestionar = usePuedeGestionarPasantias()

  const [buscar, setBuscar] = useState('')
  const [situacion, setSituacion] = useState<SituacionConvenio | null>(null)
  const [institucionId, setInstitucionId] = useState<string | null>(null)
  const [buscarConRetardo] = useDebouncedValue(buscar.trim(), RETARDO_BUSQUEDA_MS)

  const { data: convenios = [], isLoading, error, refetch } = useConvenios({
    buscar: buscarConRetardo || undefined,
    situacion: situacion ?? undefined,
    institucion_educativa_id: institucionId ? Number(institucionId) : undefined,
  })
  const { data: instituciones = [] } = useInstituciones()
  const descargar = useDescargarConvenio()

  const [modalAbierto, modal] = useDisclosure(false)
  const [editando, setEditando] = useState<Convenio | null>(null)
  const [terminando, setTerminando] = useState<Convenio | null>(null)

  const nuevo = () => {
    setEditando(null)
    modal.open()
  }
  const editar = (c: Convenio) => {
    setEditando(c)
    modal.open()
  }

  const columnas = getColumnasConvenios({
    onDescargar: (c) => descargar.mutate(c),
    onEditar: puedeGestionar ? editar : undefined,
    onTerminar: puedeGestionar ? setTerminando : undefined,
  })
  const hayFiltros = Boolean(buscarConRetardo || situacion || institucionId)

  return (
    <PageShell>
      <PageHeader
        title="Convenios"
        description="Los convenios con universidades, institutos y colegios de los que vienen los estudiantes."
        actions={
          puedeGestionar && (
            <Button variant="light" leftSection={<IconPlus size={16} />} onClick={nuevo}>
              Registrar convenio
            </Button>
          )
        }
      />

      <ModalidadesCard puedeCambiar={puedeGestionar} />

      <Toolbar>
        <TextInput label="Buscar" placeholder="Número, institución o siglas" {...compacto} value={buscar} onChange={(e) => setBuscar(e.currentTarget.value)} />
        <Select
          label="Institución"
          searchable
          clearable
          data={instituciones.map((i) => ({ value: String(i.id), label: i.siglas ?? i.nombre }))}
          {...compacto}
          value={institucionId}
          onChange={setInstitucionId}
        />
        <Select
          label="Situación"
          clearable
          data={OPCIONES_SITUACION_CONVENIO}
          {...compacto}
          value={situacion}
          onChange={(v) => setSituacion(OPCIONES_SITUACION_CONVENIO.find((o) => o.value === v)?.value ?? null)}
        />
      </Toolbar>

      <DataState
        loading={isLoading}
        error={error}
        onRetry={refetch}
        empty={!convenios.length}
        emptyProps={{
          icon: IconFileCertificate,
          title: hayFiltros ? 'Ningún convenio con esos filtros' : 'Todavía no hay convenios registrados',
          description: hayFiltros
            ? 'Cambie o quite los filtros.'
            : 'Registre el convenio firmado con cada universidad, instituto o colegio.',
          action: !hayFiltros && puedeGestionar ? <Button variant="light" onClick={nuevo}>Registrar convenio</Button> : undefined,
        }}
      >
        <SgthTable records={convenios} columns={columnas} idAccessor="id" />
      </DataState>

      <ConvenioModal opened={modalAbierto} convenio={editando} onClose={modal.close} />
      <TerminarConvenioModal convenio={terminando} onClose={() => setTerminando(null)} />
    </PageShell>
  )
}
