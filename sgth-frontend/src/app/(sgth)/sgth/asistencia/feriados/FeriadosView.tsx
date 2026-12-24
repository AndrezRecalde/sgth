'use client'

import { useState } from 'react'
import { Button, Select } from '@mantine/core'
import { IconCalendarOff, IconPlus } from '@tabler/icons-react'
import { DataState, PageHeader, PageShell, SgthTable, Toolbar } from '@/components/ui'
import { CambiarDescansoModal } from '@/features/asistencia/components/CambiarDescansoModal'
import { ConfirmarCalendarioModal } from '@/features/asistencia/components/ConfirmarCalendarioModal'
import { EstadoDelCalendario } from '@/features/asistencia/components/EstadoDelCalendario'
import { columnasFeriados } from '@/features/asistencia/components/feriados.columns'
import { QuitarDiaModal } from '@/features/asistencia/components/QuitarDiaModal'
import { RegistrarDiaModal } from '@/features/asistencia/components/RegistrarDiaModal'
import { useCalendarioDeFeriados } from '@/features/asistencia/hooks/useFeriados'
import type { DiaNoLaborable } from '@/features/asistencia/services/feriadoService'
import { useContainedInput } from '@/hooks/useContainedInput'

/**
 * El calendario de feriados de un año (docs/diseno-feriados.md, sección 4).
 * Qué se puede hacer lo dice el backend con el permiso y el año: aquí no se
 * pregunta por el rol.
 */
export function FeriadosView() {
  const contained = useContainedInput('sm')
  // Sin elegir, el año lo decide el backend: en diciembre, el siguiente.
  const [anio, setAnio] = useState<number | null>(null)
  const [registrando, setRegistrando] = useState(false)
  const [confirmando, setConfirmando] = useState(false)
  const [cambiando, setCambiando] = useState<DiaNoLaborable | null>(null)
  const [quitando, setQuitando] = useState<DiaNoLaborable | null>(null)

  const { data: calendario, isLoading, isPlaceholderData, error, refetch } = useCalendarioDeFeriados(anio)
  // Mientras llega otro año sigue el anterior: que no se actúe sobre él.
  const listo = !!calendario && !isPlaceholderData

  return (
    <PageShell>
      <PageHeader
        title="Feriados"
        description="Los días no laborables con los que el sistema cuenta los plazos"
        actions={listo && calendario.puede_gestionar && (
          <Button variant="light" leftSection={<IconPlus size={16} />} onClick={() => setRegistrando(true)}>
            Registrar día no laborable
          </Button>
        )}
      />

      <Toolbar>
        <Select
          label="Año"
          data={(calendario?.anios ?? []).map(String)}
          value={anio || calendario ? String(anio ?? calendario?.anio) : null}
          onChange={(v) => { if (v) setAnio(Number(v)) }}
          allowDeselect={false}
          {...contained}
          style={{ minWidth: 140 }}
        />
      </Toolbar>

      {listo && <EstadoDelCalendario calendario={calendario} onConfirmar={() => setConfirmando(true)} />}

      <DataState
        loading={isLoading || isPlaceholderData}
        error={error}
        errorTitle="No se pudo cargar el calendario de feriados"
        onRetry={refetch}
        empty={!calendario?.dias.length}
        emptyProps={{
          icon: IconCalendarOff,
          title: 'Sin feriados',
          description: 'El catálogo de feriados está vacío. Pida a Tecnologías que lo cargue.',
        }}
      >
        {calendario && (
          <SgthTable
            // El Año Nuevo sale dos veces cuando el siguiente se adelanta.
            idAccessor={(d) => `${d.anio}-${d.clave}`}
            records={calendario.dias}
            columns={columnasFeriados({ calendario, onCambiar: setCambiando, onQuitar: setQuitando })}
          />
        )}
      </DataState>

      {listo && (
        <>
          <RegistrarDiaModal opened={registrando} onClose={() => setRegistrando(false)} calendario={calendario} />
          <ConfirmarCalendarioModal opened={confirmando} onClose={() => setConfirmando(false)} calendario={calendario} />
          <CambiarDescansoModal dia={cambiando} dias={calendario.dias} onClose={() => setCambiando(null)} />
          <QuitarDiaModal dia={quitando} onClose={() => setQuitando(null)} />
        </>
      )}
    </PageShell>
  )
}
