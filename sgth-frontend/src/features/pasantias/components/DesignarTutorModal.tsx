'use client'

import { useDesignarTutor, useTutoresPosibles } from '../hooks/useAccionesPasantia'
import type { Pasantia } from '../services/tiposPasantia'
import { ElegirTutorModal } from './ElegirTutorModal'

/**
 * Talento Humano designa al tutor desde la ficha. Lo normal es que lo haga el
 * jefe desde «Mi equipo» (D13); esto cubre la unidad sin jefe.
 */
export function DesignarTutorModal({ pasantia, onClose }: { pasantia: Pasantia; onClose: () => void }) {
  const { data: tutores = [], isLoading } = useTutoresPosibles(pasantia.id, pasantia.unidad_administrativa_id, true)
  const designar = useDesignarTutor(pasantia.id)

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
