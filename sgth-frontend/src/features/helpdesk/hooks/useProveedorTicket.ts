import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { abrirOGuardarArchivo } from '@/lib/archivo'
import { clavesHelpdesk } from '../constants/claves'
import { proveedorService } from '../services/proveedorService'
import type { Ticket } from '../services/tipos'
import type { EscalarAlProveedorData, VeredictoProveedorData } from '../services/tiposProveedor'

/**
 * Los contratos para escalar este ticket, con el equipo elegido si no tenía.
 * Sin `keepPreviousData`: con la lista del equipo anterior a la vista, el
 * formulario volvía a proponer su contrato. Mientras carga, el campo lo dice.
 */
export function useContratosParaEscalar(ticketId: number, bienId: number | null, enabled: boolean) {
  return useQuery({
    queryKey: clavesHelpdesk.contratosProveedor(ticketId, bienId),
    queryFn: () => proveedorService.contratos(ticketId, bienId),
    enabled,
  })
}

/** A quién se avisó, para decirlo al escalar. */
const administrador = (t: Ticket) => t.proveedor?.escalamientos[0]?.contrato?.administrador ?? 'el administrador del contrato'

/**
 * El trámite con el proveedor (§4): escalar lo hace quien atiende; recibir,
 * devolver y el veredicto, el administrador del contrato o el jefe de TIC.
 * Cada paso cambia el ticket, los listados y los contadores; el veredicto que
 * lo resuelve deja además el mantenimiento en la ficha del equipo.
 */
export function useProveedorMutations() {
  const qc = useQueryClient()
  const hecho = (titulo: string, detalle: string) => {
    notificar.exito(titulo, detalle)
    qc.invalidateQueries({ queryKey: clavesHelpdesk.raiz })
    qc.invalidateQueries({ queryKey: ['inventario-ti'] })
  }

  const escalar = useMutation({
    mutationFn: ({ id, data }: { id: number; data: EscalarAlProveedorData }) => proveedorService.escalar(id, data),
    onSuccess: (t) => hecho('Ticket escalado al proveedor', `${t.folio}: se avisó a ${administrador(t)}, que debe recibirlo.`),
    onError: notificar.alFallarSalvoCampos('No se pudo escalar el ticket al proveedor'),
  })
  const recibir = useMutation({
    mutationFn: (id: number) => proveedorService.recibir(id),
    onSuccess: (t) => hecho('Ticket recibido', `${t.folio} queda con el proveedor. Imprima el requerimiento y envíelo por el canal oficial.`),
    onError: notificar.alFallar('No se pudo recibir el ticket'),
  })
  const devolver = useMutation({
    mutationFn: ({ id, motivo }: { id: number; motivo: string }) => proveedorService.devolver(id, motivo),
    onSuccess: (t) => hecho('Ticket devuelto a TIC', `${t.folio} vuelve a ${t.tecnico?.nombre ?? 'su técnico'}, con el motivo.`),
    onError: notificar.alFallarSalvoCampos('No se pudo devolver el ticket a TIC'),
  })
  const veredicto = useMutation({
    mutationFn: ({ id, data }: { id: number; data: VeredictoProveedorData }) => proveedorService.veredicto(id, data),
    onSuccess: (t) => (t.estado === 'resuelto'
      ? hecho('Veredicto registrado', `${t.folio} queda resuelto; el usuario confirmará la solución.`)
      : hecho('Veredicto registrado', `${t.folio} vuelve a ${t.tecnico?.nombre ?? 'su técnico'}.`)),
    onError: notificar.alFallarSalvoCampos('No se pudo registrar el veredicto del proveedor'),
  })

  return { escalar, recibir, devolver, veredicto }
}

/**
 * El requerimiento para el proveedor y el informe que él entregó. Ninguno
 * cambia el trámite, pero la primera impresión del requerimiento fija su
 * fecha, y la ficha la muestra: se vuelve a leer.
 */
export function useDocumentosProveedor() {
  const qc = useQueryClient()
  const requerimiento = useMutation({
    mutationFn: async ({ id, escalamientoId, numero }: { id: number; escalamientoId: number; numero: string }) =>
      abrirOGuardarArchivo(await proveedorService.requerimiento(id, escalamientoId), `requerimiento-${numero}.pdf`),
    onSuccess: (_, { id }) => qc.invalidateQueries({ queryKey: clavesHelpdesk.uno(id) }),
    onError: notificar.alFallar('No se pudo abrir el requerimiento'),
  })
  const informe = useMutation({
    mutationFn: async ({ id, escalamientoId, nombre }: { id: number; escalamientoId: number; nombre: string }) =>
      abrirOGuardarArchivo(await proveedorService.informe(id, escalamientoId), nombre),
    onError: notificar.alFallar('No se pudo abrir el informe del proveedor'),
  })

  return { requerimiento, informe }
}
