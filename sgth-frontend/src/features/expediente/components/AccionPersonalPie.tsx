'use client'

import { useState } from 'react'
import { useDisclosure } from '@mantine/hooks'
import { Button } from '@mantine/core'
import { IconBan, IconEye, IconFileDownload } from '@tabler/icons-react'
import { ModalFooter, MotivoModal, notificar } from '@/components/ui'
import { getApiErrorMessage } from '@/types/api'
import { movimientoService } from '../services/movimientoService'
import { useMovimientoMutations } from '../hooks/useMovimientoMutations'
import {
  ESTADO_LABELS, puedeDescargarPdf, requiereCompletarVinculo,
} from '../utils/estadoAccionPersonal'
import type { MovimientoPersonal } from '@/types/api'
import { abrirOGuardarArchivo, guardarArchivo } from '@/lib/archivo'
import { NotificarAccionModal } from './NotificarAccionModal'
import { DocumentoDeOrigenModal } from './DocumentoDeOrigenModal'

interface Props {
  m: MovimientoPersonal
  onClose: () => void
  /** Un ingreso que pasa a registrada necesita los datos del contrato. */
  onCompletarVinculo: () => void
  /** Suscribir algo con efecto económico necesita el dictamen presupuestario. */
  onPedirDictamen: () => void
}

/**
 * Lo que hace avanzar el trámite, y nada más: editar vive junto a los datos que
 * corrige.
 *
 * A la izquierda lo secundario —descargar el documento— y lo destructivo; a la
 * derecha el único paso hacia adelante que el grafo permite desde este estado,
 * porque es uno o ninguno: borrador→suscrita, suscrita→registrada,
 * registrada→notificada.
 *
 * Qué pasos se ofrecen lo responde el backend en `transiciones_permitidas`: el
 * grafo, menos lo que el usuario no tiene permiso de hacer y todo si la acción
 * es suya (fase 1.3). Antes la pantalla leía solo el grafo y al asistente le
 * ofrecía suscribir, registrar y anular.
 */
export function AccionPersonalPie({ m, onClose, onCompletarVinculo, onPedirDictamen }: Props) {
  const { transicionar } = useMovimientoMutations()
  const [descargando, setDescargando] = useState(false)
  const [previsualizando, setPrevisualizando] = useState(false)
  const [anularOpened, { open: abrirAnular, close: cerrarAnular }] = useDisclosure(false)
  const [notificarOpened, { open: abrirNotificar, close: cerrarNotificar }] = useDisclosure(false)
  const [documentoOpened, { open: abrirDocumento, close: cerrarDocumento }] = useDisclosure(false)

  const estado = m.estado
  const posibles = m.transiciones_permitidas ?? []
  const siguiente = posibles.find((e) => e !== 'anulada')
  const puedeAnular = posibles.includes('anulada')

  const descargarPdf = async () => {
    setDescargando(true)
    try {
      const { blob, nombre } = await movimientoService.descargarPdf(Number(m.id))
      // El del backend; el de aquí solo si la cabecera no viaja.
      guardarArchivo(blob, nombre ?? `accion_personal_${m.codigo_registro ?? m.id}.pdf`)
    } catch (error) {
      notificar.error(
        'No se pudo generar el PDF de la acción de personal',
        getApiErrorMessage(error, 'Inténtelo de nuevo en unos segundos.'),
      )
    } finally {
      setDescargando(false)
    }
  }

  /**
   * La vista previa con la marca BORRADOR (fase 6.2; TH 27): para revisar el
   * documento antes de suscribirlo o registrarlo. Se abre en otra pestaña,
   * para leerla, no para guardarla.
   */
  const verVistaPrevia = async () => {
    setPrevisualizando(true)
    try {
      const { blob, nombre } = await movimientoService.vistaPrevia(Number(m.id))
      if (!abrirOGuardarArchivo(blob, nombre ?? `vista_previa_${m.id}.pdf`)) {
        notificar.aviso('El navegador bloqueó la pestaña', 'La vista previa se descargó.')
      }
    } catch (error) {
      notificar.error('No se pudo generar la vista previa', getApiErrorMessage(error, 'Inténtelo de nuevo en unos segundos.'))
    } finally {
      setPrevisualizando(false)
    }
  }

  const avanzar = () => {
    // Un ingreso que pasa a registrada crea el contrato: se completan primero
    // sus datos en vez de fallar después.
    if (siguiente === 'registrada' && requiereCompletarVinculo(estado, m.clase)) {
      onCompletarVinculo()
      return
    }
    // Mismo criterio para el dictamen presupuestario: el backend rechaza
    // suscribir sin él, así que se pide antes en vez de dejar que la transición
    // falle.
    if (siguiente === 'suscrita' && m.tiene_efecto_economico) {
      onPedirDictamen()
      return
    }
    // Y la asunción definitiva, su documento de origen: nace fuera del
    // formulario —la prepara el cese del Prefecto— y su cajón no edita, así
    // que este es el único sitio donde se puede ver y corregir antes de
    // suscribirla (fase 4.1b).
    if (siguiente === 'suscrita' && m.clase === 'asuncion_definitiva') {
      abrirDocumento()
      return
    }
    // Notificar pide cómo: por el portal y el correo, o en persona con el
    // «Recibí» o la negativa con un testigo (fase 6.3a).
    if (siguiente === 'notificada') {
      abrirNotificar()
      return
    }
    if (siguiente) transicionar.mutate({ id: Number(m.id), estado: siguiente })
  }

  const pie = (
    <ModalFooter
      onCancel={onClose}
      cancelLabel="Cerrar"
      sinPrincipal={!siguiente}
      submitLabel={siguiente ? `Pasar a ${ESTADO_LABELS[siguiente]}` : undefined}
      submitting={transicionar.isPending}
      onSubmit={siguiente ? avanzar : undefined}
      leftSection={
        <>
          {m.puede_previsualizar && (
            <Button
              variant="subtle"
              leftSection={<IconEye size={14} />}
              loading={previsualizando}
              onClick={verVistaPrevia}
            >
              Vista previa
            </Button>
          )}

          {puedeDescargarPdf(m) && (
            <Button
              variant="subtle"
              leftSection={<IconFileDownload size={14} />}
              loading={descargando}
              onClick={descargarPdf}
            >
              PDF
            </Button>
          )}

          {puedeAnular && (
            // Una acción que destruye va tenue en rojo, no sutil (regla 06,
            // botones), como «Anular» en la posesión.
            <Button
              variant="light"
              color="red"
              leftSection={<IconBan size={14} />}
              onClick={abrirAnular}
            >
              Anular
            </Button>
          )}
        </>
      }
    />
  )

  /*
  | Anular pide el motivo, como en Permisos, Vacaciones y Viáticos. Antes era un
  | `confirmar()` de sí o no, y anular un acto administrativo no dejaba ni una
  | línea que explicara la decisión: el expediente se quedaba con una acción en
  | 'anulada' y nadie sabía por qué. El backend lo exige con `required_if`.
  |
  | Desde que se puede anular lo ya registrado, el aviso distingue los dos
  | casos: anular un borrador no deshace nada, y anular un acto registrado SÍ
  | revierte lo que hizo sobre el vínculo del servidor. Quien anula tiene que
  | saber cuál de las dos cosas está a punto de pasar.
  */
  const yaSurtioEfecto = Boolean(m.codigo_registro) && m.toca_el_vinculo

  return (
    <>
      {pie}

      <NotificarAccionModal opened={notificarOpened} movimiento={m} onClose={cerrarNotificar} />

      <DocumentoDeOrigenModal opened={documentoOpened} movimiento={m} onClose={cerrarDocumento} />

      <MotivoModal
        opened={anularOpened}
        onClose={cerrarAnular}
        title="Anular acción de personal"
        descripcion={
          <>
            Se anulará {m.codigo_registro ? <b>{m.codigo_registro}</b> : 'esta acción de personal'}
            {' '}y no podrá reactivarse. El motivo queda en el expediente.
            {yaSurtioEfecto && (
              <>
                {' '}Como ya está registrada, <b>se deshará su efecto sobre el vínculo
                del servidor</b> y volverá a la situación anterior. Si lo que
                quiere es rectificar, anule esta y registre una nueva.
              </>
            )}
          </>
        }
        confirmLabel="Anular"
        destructiva
        cargando={transicionar.isPending}
        onConfirm={(motivo) => transicionar.mutate(
          { id: Number(m.id), estado: 'anulada', motivo_anulacion: motivo },
          { onSuccess: () => { cerrarAnular(); onClose() } },
        )}
      />
    </>
  )
}
