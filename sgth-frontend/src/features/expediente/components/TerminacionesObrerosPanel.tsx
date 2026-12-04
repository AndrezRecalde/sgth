'use client'

import { useState } from 'react'
import { Alert, Stack, Switch } from '@mantine/core'
import { IconDownload, IconFileCheck, IconInfoCircle, IconUserMinus } from '@tabler/icons-react'
import { DataState, PAGINACION_ES, SgthTable, Toolbar, notificar, type TableAction } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { getApiErrorMessage } from '@/types/api'
import { useTerminacionesObreros } from '../hooks/useTerminacionesObreros'
import { usePuedePrepararAcciones } from '../hooks/usePuedePrepararAccion'
import { terminacionObreroService, type TerminacionObrero } from '../services/terminacionObreroService'
import { getTerminacionesObrerosColumns } from './terminacionesObreros.columns'
import { ActaFiniquitoModal } from './ActaFiniquitoModal'

const POR_PAGINA = 15

/**
 * Las terminaciones de obreros ya registradas y su acta de finiquito (diseño,
 * 9.15; fase 4.5). El acta se genera y se legaliza en el sistema del
 * Ministerio del Trabajo; aquí se registra y se ve cuáles faltan.
 *
 * La que el juez dejó sin efecto con un reintegro ya registrado no espera su
 * acta (fase 4.5b).
 */

export function TerminacionesObrerosPanel() {
  const [soloSinActa, setSoloSinActa] = useState(true)
  // Por páginas: con el interruptor apagado traía todas desde el principio.
  const [pagina, setPagina] = useState(1)
  const { data, isLoading, error, refetch } = useTerminacionesObreros({
    sinActa: soloSinActa, page: pagina, per_page: POR_PAGINA,
  })
  const terminaciones = data?.data ?? []
  const puedePreparar = usePuedePrepararAcciones()
  const [aRegistrar, setARegistrar] = useState<TerminacionObrero | null>(null)

  const descargar = async (t: TerminacionObrero) => {
    try {
      guardarArchivo(
        await terminacionObreroService.descargarActa(t.movimiento_id),
        t.acta?.documento_nombre || `acta-finiquito-${t.codigo_registro}.pdf`,
      )
    } catch (e) {
      notificar.error('No se pudo descargar el acta', getApiErrorMessage(e))
    }
  }

  const accionesDe = (t: TerminacionObrero): TableAction[] => [
    ...(puedePreparar(null)
      ? [{
          label: t.acta ? 'Corregir acta' : 'Registrar acta',
          icon: <IconFileCheck size={14} />,
          onClick: () => setARegistrar(t),
        }]
      : []),
    ...(t.acta?.tiene_documento
      ? [{ label: 'Descargar el PDF del acta', icon: <IconDownload size={14} />, onClick: () => descargar(t) }]
      : []),
  ]

  const columnas = getTerminacionesObrerosColumns({ accionesDe })

  return (
    <Stack gap="md">
      <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />}>
        La terminación del contrato de un obrero se registra desde «Nueva acción de
        personal», con su causal del Código del Trabajo; su hoja de registro
        interno trae la liquidación referencial, que va a Financiero. El acta de
        finiquito se genera y se legaliza en el sistema del Ministerio del Trabajo:
        regístrela aquí cuando se firme.
      </Alert>

      {/* El filtro, en `Toolbar` como en la bandeja y en Ausencias: era un
          `Group` suelto a la derecha (regla 06). */}
      <Toolbar>
        <Switch
          label="Solo las que no tienen acta"
          checked={soloSinActa}
          onChange={(e) => { setSoloSinActa(e.currentTarget.checked); setPagina(1) }}
        />
      </Toolbar>

      <DataState
        loading={isLoading}
        error={error}
        errorTitle="No se pudieron cargar las terminaciones"
        onRetry={refetch}
        empty={!terminaciones.length}
        page={pagina}
        emptyProps={{
          icon: IconUserMinus,
          title: soloSinActa ? 'No hay actas de finiquito pendientes' : 'Sin terminaciones de obreros',
          // Qué falta y qué hacer (regla 05): con el interruptor, cómo ver todas.
          description: soloSinActa
            ? 'Todas las terminaciones registradas tienen su acta. Apague «Solo las que no tienen acta» para verlas.'
            : 'Aquí aparecen las terminaciones de obreros ya registradas, con su acta de finiquito. Se registran '
              + 'desde «Nueva acción de personal», con su causal del Código del Trabajo.',
        }}
      >
        <SgthTable
          {...PAGINACION_ES}
          records={terminaciones}
          columns={columnas}
          idAccessor="movimiento_id"
          totalRecords={data?.total ?? 0}
          recordsPerPage={POR_PAGINA}
          page={pagina}
          onPageChange={setPagina}
          minHeight={200}
        />
      </DataState>

      <ActaFiniquitoModal terminacion={aRegistrar} onClose={() => setARegistrar(null)} />
    </Stack>
  )
}
