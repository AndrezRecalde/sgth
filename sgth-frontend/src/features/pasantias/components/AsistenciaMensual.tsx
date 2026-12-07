'use client'

import { useState } from 'react'
import { Stack } from '@mantine/core'
import { DataState, SgthTable } from '@/components/ui'
import { useDescargarDocumento } from '../hooks/useDocumentosPasantia'
import { usePuedeVerPasantias } from '../hooks/usePuedeGestionarPasantias'
import { useAsistencia } from '../hooks/useSeguimiento'
import type { MesAsistencia } from '../services/tiposPasantia'
import { AvanceAsistencia } from './AvanceAsistencia'
import { ConfirmarMesModal } from './ConfirmarMesModal'
import { getColumnasMeses } from './meses.columns'

/**
 * La asistencia de una pasantía (docs/diseno-pasantias.md, 6.5; decisión del
 * 2026-12-04): el avance y los meses. Cuando termina un mes, el tutor o
 * Talento Humano lo confirma con la hoja de firmas: los días del horario
 * cuentan como asistidos y se anota solo lo distinto. La usan la ficha de
 * Talento Humano, «Mis pasantes» y «Mi equipo».
 */
export function AsistenciaMensual({ pasantiaId }: { pasantiaId: number }) {
  const { data: asistencia, isLoading, error, refetch } = useAsistencia(pasantiaId)
  const descargar = useDescargarDocumento(pasantiaId)
  const puedeVerHojas = usePuedeVerPasantias()
  const [abierto, setAbierto] = useState<MesAsistencia | null>(null)

  const columnas = getColumnasMeses({
    editable: Boolean(asistencia?.editable),
    puedeVerHojas,
    onConfirmar: setAbierto,
    onDescargarHoja: (m) => m.hoja && descargar.mutate({
      ...m.hoja, tipo: 'hoja_asistencia', tipo_etiqueta: 'Hoja de control de asistencia', observacion: null, subido_en: null,
    }),
  })

  return (
    <DataState loading={isLoading} error={error} onRetry={refetch} empty={!asistencia}>
      {asistencia && (
        <Stack gap="md">
          <AvanceAsistencia resumen={asistencia.resumen} />
          <SgthTable records={asistencia.meses} columns={columnas} idAccessor="mes" minHeight={120} noRecordsText="Sin meses" />
          {abierto && (
            <ConfirmarMesModal
              pasantiaId={pasantiaId}
              mes={abierto}
              horasDiarias={asistencia.horas_diarias}
              minimo={asistencia.resumen.minimo}
              onClose={() => setAbierto(null)}
            />
          )}
        </Stack>
      )}
    </DataState>
  )
}
