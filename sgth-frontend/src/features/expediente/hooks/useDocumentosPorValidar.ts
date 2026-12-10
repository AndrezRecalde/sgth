import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import type { EntregaDocumento } from '@/types/api'
import {
  documentosPorValidarService,
  type FiltrosDocumentosPorValidar,
} from '../services/documentosPorValidarService'

const CLAVE = 'documentos-por-validar'

/**
 * Lo que espera a Talento Humano, con los filtros de la bandeja. El aviso del
 * expediente lo apaga con `habilitado` para quien no valida.
 */
export function useDocumentosPorValidar(filtros: FiltrosDocumentosPorValidar, habilitado = true) {
  return useQuery({
    queryKey: [CLAVE, filtros],
    queryFn:  () => documentosPorValidarService.listar(filtros),
    enabled:  habilitado,
  })
}

/**
 * Una cara de la entrega, para el visor. No se vuelve a pedir mientras la
 * ventana esté abierta: cada apertura queda en la bitácora (T5).
 */
export function useArchivoEntrega(entrega: EntregaDocumento | null, cara: 'archivo' | 'reverso') {
  return useQuery({
    queryKey: [CLAVE, entrega?.id, cara, 'archivo'],
    queryFn:  () => documentosPorValidarService.archivo(entrega?.id ?? 0, cara),
    enabled:  Boolean(entrega) && (cara === 'archivo' || Boolean(entrega?.tiene_reverso)),
    staleTime: Infinity,
    gcTime:    60_000,
  })
}

/**
 * Validar o rechazar. Refresca la bandeja, el avance de las campañas y el
 * expediente del servidor, que gana un documento al validar.
 */
export function useResolverEntrega() {
  const qc = useQueryClient()
  const refrescar = (e: EntregaDocumento) => {
    void qc.invalidateQueries({ queryKey: [CLAVE] })
    void qc.invalidateQueries({ queryKey: ['campanas-documentos'] })
    if (e.servidor) void qc.invalidateQueries({ queryKey: ['documentos-servidor', e.servidor.id] })
  }

  const validar = useMutation({
    mutationFn: (e: EntregaDocumento) => documentosPorValidarService.validar(e.id),
    onSuccess: (respuesta, e) => {
      notificar.exito(`${e.tipo_documento_etiqueta} validada`, respuesta.mensaje)
      refrescar(e)
    },
    onError: notificar.alFallar('No se pudo validar el documento'),
  })

  const rechazar = useMutation({
    mutationFn: ({ entrega, motivo }: { entrega: EntregaDocumento; motivo: string }) =>
      documentosPorValidarService.rechazar(entrega.id, motivo),
    onSuccess: (respuesta, { entrega }) => {
      notificar.exito(`${entrega.tipo_documento_etiqueta} rechazada`, respuesta.mensaje)
      refrescar(entrega)
    },
    onError: notificar.alFallarSalvoCampos('No se pudo rechazar el documento'),
  })

  return { validar, rechazar }
}
