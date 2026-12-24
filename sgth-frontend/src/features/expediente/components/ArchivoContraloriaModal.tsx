'use client'

import { useState } from 'react'
import { Alert, SegmentedControl, Stack, Text } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { IconAlertTriangle, IconCircleCheck, IconFileCertificate } from '@tabler/icons-react'
import { DataState, ModalFooter, SgthModal, SgthTable } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useContainedInput } from '@/hooks/useContainedInput'
import { fromDateValueOrNull, hoyIso } from '@/lib/fecha'
import { plural } from '@/lib/plural'
import type { DeclaracionInformada } from '@/types/api'
import { useArchivoContraloria } from '../hooks/useArchivoContraloria'
import { getRevisionDelArchivoColumns } from './declaracionesInformadas.columns'

interface Props {
  opened: boolean
  onClose: () => void
  onEditar: (d: DeclaracionInformada) => void
}

/**
 * «Generar archivo» (docs/diseno-declaraciones-juramentadas.md, 4.3): el rango,
 * lo que conviene revisar antes y la descarga del .txt. Ningún aviso bloquea.
 * Quien lo abre lo monta de nuevo cada vez, así que empieza en el mes anterior.
 */
export function ArchivoContraloriaModal({ opened, onClose, onEditar }: Props) {
  const contained = useContainedInput()
  const { fechas, cambiarFechas, revision, filas, incluidas, marcar, descargar, descargando, hayRango } =
    useArchivoContraloria(opened, onClose)
  const [soloAvisos, setSoloAvisos] = useState(true)

  const conAvisos = filas.filter((f) => f.avisos?.length)
  // Sin avisos no hay nada que filtrar: se ven todas.
  const visibles = soloAvisos && conAvisos.length > 0 ? conAvisos : filas

  const columnas = getRevisionDelArchivoColumns({
    onEditar,
    // En otra pestaña: la revisión se queda como estaba.
    onExpediente: (d) => window.open(ROUTES.SGTH.EXPEDIENTE_SERVIDOR(d.servidor.id), '_blank', 'noopener'),
  })

  return (
    <SgthModal opened={opened} onClose={onClose} title="Archivo para la Contraloría" size="80rem" closeOnClickOutside={false}>
      <Stack gap="md">
        <DatePickerInput
          type="range"
          label="Declaraciones presentadas entre"
          placeholder="Elija las fechas"
          valueFormat="DD/MM/YYYY"
          allowSingleDateInRange
          maxDate={hoyIso()}
          maw={420}
          {...contained}
          value={fechas}
          onChange={(v) => cambiarFechas([fromDateValueOrNull(v[0]), fromDateValueOrNull(v[1])])}
        />

        {hayRango ? (
          <DataState
            loading={revision.isLoading}
            error={revision.error}
            empty={filas.length === 0}
            onRetry={() => void revision.refetch()}
            errorTitle="No se pudo revisar el archivo"
            emptyProps={{
              icon: IconFileCertificate,
              title: 'No hay declaraciones en esas fechas',
              description: 'Elija otras fechas, o registre primero las declaraciones de ese período.',
            }}
          >
            <Stack gap="sm">
              {conAvisos.length > 0 ? (
                <Alert color="amber" variant="light" icon={<IconAlertTriangle size={16} />}>
                  {plural(filas.length, 'declaración', 'declaraciones')} en esas fechas, y{' '}
                  {conAvisos.length === 1 ? 'conviene revisar una' : `conviene revisar ${conAvisos.length}`} antes de subir
                  el archivo. Desmarque la que no deba ir.
                </Alert>
              ) : (
                <Alert color="emerald" variant="light" icon={<IconCircleCheck size={16} />}>
                  {plural(filas.length, 'declaración', 'declaraciones')} en esas fechas, sin observaciones.
                </Alert>
              )}

              {conAvisos.length > 0 && (
                <SegmentedControl
                  aria-label="Qué filas se muestran"
                  w="fit-content"
                  value={soloAvisos ? 'avisos' : 'todas'}
                  onChange={(v) => setSoloAvisos(v === 'avisos')}
                  data={[
                    { value: 'avisos', label: `Por revisar (${conAvisos.length})` },
                    { value: 'todas',  label: `Todas (${filas.length})` },
                  ]}
                />
              )}

              <SgthTable
                records={visibles}
                columns={columnas}
                height={visibles.length > 6 ? 380 : undefined}
                selectedRecords={visibles.filter((f) => incluidas.includes(f))}
                onSelectedRecordsChange={(marcadas) => marcar(visibles, marcadas)}
              />

              <Text size="sm" c="dimmed">
                Al subirlo a la Contraloría, elija el separador «Pipe (|)».
              </Text>
            </Stack>
          </DataState>
        ) : (
          <Text size="sm" c="dimmed">Elija la fecha de inicio y la de fin.</Text>
        )}
      </Stack>

      <ModalFooter
        onCancel={onClose}
        cancelLabel="Cerrar"
        submitLabel={incluidas.length ? `Descargar .txt (${incluidas.length})` : 'Descargar .txt'}
        onSubmit={() => void descargar()}
        submitting={descargando}
        submitDisabled={!incluidas.length}
      />
    </SgthModal>
  )
}
