'use client'

import { useState } from 'react'
import { Stack } from '@mantine/core'
import { IconBan, IconFileDownload, IconFileText } from '@tabler/icons-react'
import { DataState, MotivoModal, SectionCard, SgthTable, type TableAction } from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { useHistorialBien } from '../hooks/useBienes'
import { useDocumentoCustodia } from '../hooks/useCustodia'
import { useMantenimientoMutations } from '../hooks/useMantenimientos'
import type { Asignacion, BienInformatico, Mantenimiento } from '../services/tipos'
import { columnasPrestamosDelEquipo, columnasTicketsDelEquipo } from './actividadDelEquipo.columns'
import { BienBajas } from './BienBajas'
import { CustodiaVigente } from './CustodiaVigente'
import { DevolucionModal } from './DevolucionModal'
import { EntregaModal } from './EntregaModal'
import { MemorandoModal } from './MemorandoModal'
import { ResumenDelEquipo } from './ResumenDelEquipo'
import { columnasCustodia, columnasMantenimiento, columnasUbicaciones } from './historial.columns'

/**
 * El resumen del último año y la última constatación; la custodia del equipo
 * —la vigente, con sus acciones, y las anteriores—; sus tickets y sus
 * mantenimientos, del más reciente al más antiguo; sus préstamos, si se
 * presta; sus bajas y sus cambios de ubicación.
 */
export function BienHistorial({ bien }: { bien: BienInformatico }) {
  const { hasPermiso } = useAuth()
  // Desde el 2026-12-12: entregar, traspasar y devolver, también el técnico.
  // El mantenimiento sale del ticket al resolverlo (2026-12-18) o de la
  // campaña; aquí se consulta. Anular, lo que dice cada fila.
  const controla = hasPermiso('gestionar-inventario-ti')
  const puedeGestionar = controla || hasPermiso('operar-inventario-ti')
  const { anular } = useMantenimientoMutations()
  const [anularMant, setAnularMant] = useState<Mantenimiento | null>(null)
  const { data, isLoading, error } = useHistorialBien(bien.id)
  const documento = useDocumentoCustodia()

  const [entrega, setEntrega] = useState<{ abierto: boolean; traspasarDe: Asignacion | null }>({ abierto: false, traspasarDe: null })
  const [devolver, setDevolver] = useState<Asignacion | null>(null)
  const [memorando, setMemorando] = useState<Asignacion | null>(null)

  const vigente = data?.asignaciones.find((a) => a.vigente) ?? null
  const abrir = (a: Asignacion, que: 'acta' | 'memorando') => documento.mutate({ id: a.id, que })

  const accionesDe = (a: Asignacion): TableAction[] => [
    { label: 'Ver acta', icon: <IconFileText size={14} />, onClick: () => abrir(a, 'acta') },
    { label: 'Ver memorando', icon: <IconFileDownload size={14} />, hidden: !a.tiene_memorando_pdf, onClick: () => abrir(a, 'memorando') },
  ]

  return (
    <DataState loading={isLoading} error={error}>
      <Stack gap="lg">
        {data && <ResumenDelEquipo resumen={data.resumen} constatacion={data.constatacion} />}
        <CustodiaVigente
          bien={bien}
          vigente={vigente}
          puedeGestionar={puedeGestionar}
          onEntregar={() => setEntrega({ abierto: true, traspasarDe: null })}
          onTraspasar={(a) => setEntrega({ abierto: true, traspasarDe: a })}
          onDevolver={setDevolver}
          onMemorando={setMemorando}
          onActa={(a) => abrir(a, 'acta')}
        />
        <SectionCard title="Historial de custodia">
          <SgthTable
            records={data?.asignaciones ?? []}
            columns={columnasCustodia(accionesDe)}
            minHeight={120}
            noRecordsText="Nadie ha tenido este equipo en custodia."
          />
        </SectionCard>
        <SectionCard title="Tickets del equipo" description="Los de atención y las actividades relevantes, también los anulados.">
          <SgthTable
            records={data?.tickets ?? []}
            columns={columnasTicketsDelEquipo}
            minHeight={120}
            noRecordsText="El equipo no tiene tickets."
          />
        </SectionCard>
        <SectionCard title="Mantenimientos" description="Los que dejaron los tickets al resolverse y las campañas de preventivo.">
          <SgthTable
            records={data?.mantenimientos ?? []}
            columns={columnasMantenimiento((m) => [
              {
                label: 'Anular', icon: <IconBan size={14} />, color: 'red',
                hidden: !m.puede_anular, onClick: () => setAnularMant(m),
              },
            ])}
            minHeight={120}
            noRecordsText="El equipo no tiene mantenimientos registrados."
          />
        </SectionCard>
        {data?.prestamos && (
          <SectionCard title="Préstamos" description="Los que salieron o tienen fecha para salir.">
            <SgthTable
              records={data.prestamos}
              columns={columnasPrestamosDelEquipo}
              minHeight={100}
              noRecordsText="El equipo todavía no se ha prestado."
            />
          </SectionCard>
        )}
        <BienBajas bajas={data?.bajas ?? []} />
        <SectionCard title="Cambios de ubicación" description="Al editar la ficha, al entregar o traspasar la custodia y en las mudanzas.">
          <SgthTable
            records={data?.ubicaciones ?? []}
            columns={columnasUbicaciones}
            minHeight={100}
            noRecordsText="El equipo sigue donde se registró."
          />
        </SectionCard>
      </Stack>

      <EntregaModal
        opened={entrega.abierto}
        onClose={() => setEntrega({ abierto: false, traspasarDe: null })}
        bien={bien}
        traspasarDe={entrega.traspasarDe}
      />
      <DevolucionModal asignacion={devolver} onClose={() => setDevolver(null)} />
      <MemorandoModal asignacion={memorando} onClose={() => setMemorando(null)} />
      <MotivoModal
        opened={anularMant !== null}
        onClose={() => setAnularMant(null)}
        title="Anular mantenimiento"
        descripcion={<>Se anulará el mantenimiento «{anularMant?.descripcion}». Queda en el historial con su motivo.</>}
        confirmLabel="Anular"
        destructiva
        cargando={anular.isPending}
        onConfirm={(motivo) => anularMant && anular.mutate({ id: anularMant.id, motivo }, { onSuccess: () => setAnularMant(null) })}
      />
    </DataState>
  )
}
