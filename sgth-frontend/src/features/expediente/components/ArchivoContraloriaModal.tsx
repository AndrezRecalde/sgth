'use client'

import { useState } from 'react'
import { Alert, SegmentedControl, Stack, Text } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { IconAlertTriangle, IconCircleCheck, IconFileCertificate } from '@tabler/icons-react'
import { DataState, ModalFooter, SgthModal, SgthTable } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useContainedInput } from '@/hooks/useContainedInput'
import { formatFecha, fromDateValueOrNull, hoyIso } from '@/lib/fecha'
import { plural } from '@/lib/plural'
import type { DeclaracionInformada } from '@/types/api'
import { useArchivoContraloria } from '../hooks/useArchivoContraloria'
import { getRevisionDelArchivoColumns } from './declaracionesInformadas.columns'

type Vista = 'avisos' | 'anteriores' | 'todas'

interface Props {
  opened: boolean
  onClose: () => void
  /** El archivo ya quedó en «Envíos». */
  onGenerado: () => void
  onEditar: (d: DeclaracionInformada) => void
}

/**
 * «Generar archivo» (docs/diseno-declaraciones-juramentadas.md, 4.3): el rango,
 * lo que conviene revisar antes y el .txt, que queda en «Envíos». Lleva también
 * las anteriores que nadie informó. Ningún aviso bloquea.
 * Quien lo abre lo monta de nuevo cada vez, así que empieza en el mes anterior.
 */
export function ArchivoContraloriaModal({ opened, onClose, onGenerado, onEditar }: Props) {
  const contained = useContainedInput()
  const { fechas, cambiarFechas, revision, filas, anteriores, incluidas, marcar, generar, generando, rango } =
    useArchivoContraloria(opened, onGenerado)
  const [elegida, setElegida] = useState<Vista>('avisos')

  const conAvisos = filas.filter((f) => f.avisos?.length)
  const vistas: { value: Vista; label: string; filas: DeclaracionInformada[] }[] = [
    { value: 'avisos', label: 'Por revisar', filas: conAvisos },
    { value: 'anteriores', label: 'De antes', filas: anteriores },
    { value: 'todas', label: 'Todas', filas },
  ]
  // Una vista sin filas no se ofrece; sin avisos, se ven todas.
  const ofrecidas = vistas.filter((v) => v.value === 'todas' || v.filas.length > 0)
  const { value: vista, filas: visibles } = ofrecidas.find((v) => v.value === elegida) ?? vistas[2]

  const columnas = getRevisionDelArchivoColumns({
    onEditar,
    // En otra pestaña: la revisión se queda como estaba.
    onExpediente: (d) => window.open(ROUTES.SGTH.EXPEDIENTE_SERVIDOR(d.servidor.id), '_blank', 'noopener'),
  })

  return (
    <SgthModal opened={opened} onClose={onClose} title="Archivo para la Contraloría" size="80rem" closeOnClickOutside={false} closeOnEscape={!generando}>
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

        {rango ? (
          <DataState
            loading={revision.isLoading}
            error={revision.error}
            empty={filas.length === 0}
            onRetry={() => void revision.refetch()}
            errorTitle="No se pudo revisar el archivo"
            emptyProps={{
              icon: IconFileCertificate,
              title: 'No queda ninguna por informar hasta esa fecha',
              description: 'Las que ya van en un archivo están en «Envíos». Si falta alguna, regístrela primero.',
            }}
          >
            <Stack gap="sm">
              {conAvisos.length > 0 ? (
                <Alert color="amber" variant="light" icon={<IconAlertTriangle size={16} />}>
                  {plural(filas.length, 'declaración', 'declaraciones')} por informar, y{' '}
                  {conAvisos.length === 1 ? 'conviene revisar una' : `conviene revisar ${conAvisos.length}`} antes de subir
                  el archivo. Desmarque la que no deba ir.
                </Alert>
              ) : (
                <Alert color="emerald" variant="light" icon={<IconCircleCheck size={16} />}>
                  {plural(filas.length, 'declaración', 'declaraciones')} por informar, sin observaciones.
                </Alert>
              )}

              {anteriores.length > 0 && (
                <Text size="sm">
                  {anteriores.length === 1
                    ? `Una tiene fecha anterior al ${formatFecha(rango.desde)} y no se había informado: también va.`
                    : `${anteriores.length} tienen fecha anterior al ${formatFecha(rango.desde)} y no se habían informado: también van.`}
                </Text>
              )}

              {ofrecidas.length > 1 && (
                <SegmentedControl
                  aria-label="Qué filas se muestran"
                  w="fit-content"
                  value={vista}
                  onChange={setElegida}
                  data={ofrecidas.map((v) => ({ value: v.value, label: `${v.label} (${v.filas.length})` }))}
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
                Las que queden desmarcadas siguen por informar. Al subir el archivo a la Contraloría, elija el
                separador «Pipe (|)».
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
        submitLabel={incluidas.length ? `Generar archivo (${incluidas.length})` : 'Generar archivo'}
        onSubmit={() => void generar()}
        submitting={generando}
        submitDisabled={!incluidas.length}
      />
    </SgthModal>
  )
}
