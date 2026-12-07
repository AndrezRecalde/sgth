'use client'

import { useState } from 'react'
import { IconSchool } from '@tabler/icons-react'
import { DataState, SgthDrawer, SgthTable } from '@/components/ui'
import { useDesignarTutorDelEquipo, useEstudiantesDelEquipo, useTutoresDelEquipo } from '../hooks/useSeguimiento'
import type { PasantiaPortal } from '../services/tiposPasantia'
import { AsistenciaMensual } from './AsistenciaMensual'
import { ElegirTutorModal } from './ElegirTutorModal'
import { getColumnasPasantiasPortal } from './portal.columns'

/**
 * «Mi equipo» › Estudiantes (docs/diseno-pasantias.md, 6.4 y 6.12): los
 * estudiantes de pasantía de la unidad que dirige. Por omisión el tutor es el
 * jefe; aquí designa a otro servidor de la unidad. Lo demás es de consulta:
 * cada fila abre la asistencia del estudiante, mes por mes (revisión del #764).
 */
export function EquipoEstudiantesTab() {
  const { data = [], isLoading, error, refetch } = useEstudiantesDelEquipo()
  const [designando, setDesignando] = useState<PasantiaPortal | null>(null)
  const [viendo, setViendo] = useState<PasantiaPortal | null>(null)

  return (
    <>
      <DataState
        loading={isLoading}
        error={error}
        onRetry={refetch}
        empty={!data.length}
        emptyProps={{
          icon: IconSchool,
          title: 'Su unidad no tiene estudiantes de pasantía',
          description: 'Talento Humano los registra cuando llega el oficio de la institución educativa.',
        }}
      >
        <SgthTable
          records={data}
          columns={getColumnasPasantiasPortal({ onDesignar: setDesignando })}
          idAccessor="id"
          onRowClick={({ record }) => setViendo(record)}
        />
      </DataState>

      {designando && <DesignarEnEquipo pasantia={designando} onClose={() => setDesignando(null)} />}

      {/* El backend no le deja confirmar ni bajar las hojas: es de consulta. */}
      <SgthDrawer
        opened={!!viendo}
        onClose={() => setViendo(null)}
        title="Asistencia"
        description={viendo ? `${viendo.estudiante} · ${viendo.carrera}` : undefined}
        ancho="lg"
      >
        {viendo && <AsistenciaMensual pasantiaId={viendo.id} />}
      </SgthDrawer>
    </>
  )
}

function DesignarEnEquipo({ pasantia, onClose }: { pasantia: PasantiaPortal; onClose: () => void }) {
  const { data: tutores = [], isLoading } = useTutoresDelEquipo(pasantia.id)
  const designar = useDesignarTutorDelEquipo(pasantia.id)

  return (
    <ElegirTutorModal
      unidad={pasantia.unidad}
      actual={pasantia.tutor_servidor_id}
      tutores={tutores}
      cargando={isLoading}
      guardando={designar.isPending}
      onDesignar={designar.mutateAsync}
      onClose={onClose}
    />
  )
}
