'use client'

import { useState } from 'react'
import { Alert, Stack, Button } from '@mantine/core'
import { useDisclosure } from '@mantine/hooks'
import { IconAlertTriangle, IconPlus, IconHistory } from '@tabler/icons-react'
import { DataState, SectionCard, SgthTable, notificar } from '@/components/ui'
import { useMovimientos } from '../../hooks/useMovimientos'
import { MovimientoModal } from '../MovimientoModal'
import { AccionPersonalDetalleDrawer } from '../AccionPersonalDetalleDrawer'
import { getMovimientoColumns } from '../movimientos.columns'
import { movimientoService } from '../../services/movimientoService'
import { getApiErrorMessage } from '@/types/api'
import type { MovimientoPersonal } from '@/types/api'
import { guardarArchivo } from '@/lib/archivo'
import { usePuedePrepararAccion } from '../../hooks/usePuedePrepararAccion'

interface Props {
  servidorId: number
  tipoNombramiento?: string | null
}

export function MovimientosTab({ servidorId, tipoNombramiento }: Props) {
  const [opened, { open, close }] = useDisclosure(false)
  const [detalleOpened, { open: abrirDetalle, close: cerrarDetalle }] = useDisclosure(false)
  const [detalleId, setDetalleId] = useState<number | null>(null)
  const { data: lista = [], isLoading, error } = useMovimientos(servidorId)
  const [descargandoId, setDescargandoId] = useState<number | null>(null)
  // Sin el permiso de preparar, o en el expediente propio, no hay acción que
  // registrar: nadie tramita sus propios actos.
  const puedePreparar = usePuedePrepararAccion(servidorId)

  const handleDescargarPdf = async (movimiento: MovimientoPersonal) => {
    setDescargandoId(Number(movimiento.id))
    try {
      const { blob, nombre } = await movimientoService.descargarPdf(Number(movimiento.id))
      /*
      | El nombre lo pone el backend (hallazgo N1), que distingue los tres
      | instrumentos y marca lo anulado.
      |
      | El de respaldo es el de antes, por si la cabecera no viaja:
      | `codigo_registro` es el correlativo AP-AAAA-NNNN que el sistema asigna
      | al registrar, y `codigo` el campo libre que casi nunca se llena, así
      | que el archivo bajaba como «accion_personal_312.pdf» —el id de la
      | fila— mientras el mismo documento, pedido desde la bandeja, bajaba con
      | su correlativo.
      */
      guardarArchivo(blob, nombre ?? `accion_personal_${movimiento.codigo_registro ?? movimiento.id}.pdf`)
    } catch (error) {
      notificar.error(
        'No se pudo generar el PDF de la acción de personal',
        getApiErrorMessage(error, 'Inténtelo de nuevo en unos segundos.'),
      )
    } finally {
      setDescargandoId(null)
    }
  }

  const columns = getMovimientoColumns({
    onVerDetalle: (m) => { setDetalleId(Number(m.id)); abrirDetalle() },
    onDescargarPdf: handleDescargarPdf,
    descargandoId,
  })

  return (
    <Stack gap="md">
      <SectionCard
        title="Historial de acciones"
        description="Registro inmutable de los movimientos y acciones de personal del servidor."
        actions={puedePreparar && (
          <Button
            size="xs" variant="light"
            leftSection={<IconPlus size={14} />}
            onClick={open}
          >
            Nueva acción de personal
          </Button>
        )}
      >
        {/* Un aviso, no una etiqueta: `StatusBadge` es para el estado de un
            registro o para una categoría, y esto es una frase que explica por
            qué el botón de arriba no va a llevar a ninguna parte. */}
        {puedePreparar && !tipoNombramiento && (
          <Alert
            variant="light"
            color="amber"
            icon={<IconAlertTriangle size={16} />}
            mb="sm"
          >
            Este servidor no tiene contrato vigente, así que aquí no se le pueden
            registrar acciones de personal. Su Ingreso y Vinculación o, si vuelve
            por sentencia, su Restitución se registran en Acciones de Personal,
            desde «Nueva acción de personal».
          </Alert>
        )}

        <DataState
          loading={isLoading}
          error={error}
          empty={lista.length === 0}
          skeletonRows={3}
          emptyProps={{
            icon: IconHistory,
            title: 'Sin movimientos registrados',
            description: 'El historial de movimientos y acciones de personal aparecerá aquí.',
          }}
        >
          <SgthTable records={lista} columns={columns} minHeight={120} />
        </DataState>
      </SectionCard>

      <MovimientoModal
        opened={opened}
        onClose={close}
        servidorId={servidorId}
        tipoNombramiento={tipoNombramiento}
      />

      <AccionPersonalDetalleDrawer
        opened={detalleOpened}
        onClose={cerrarDetalle}
        movimientoId={detalleId}
      />
    </Stack>
  )
}
