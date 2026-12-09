import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { abrirOGuardarArchivo } from '@/lib/archivo'
import {
  misDocumentosIdentidadService,
  type EnvioDocumentoIdentidad,
} from '../services/misDocumentosIdentidadService'

const CLAVE = ['mis-documentos-identidad']

/**
 * Lo que Talento Humano le pide, lo que entregó y lo que ya está en su
 * expediente. Sin ficha no hay nada que pedir: el aviso de la portada lo
 * apaga con `habilitado`.
 */
export function useMisDocumentosIdentidad(habilitado = true) {
  return useQuery({
    queryKey: CLAVE,
    queryFn:  misDocumentosIdentidadService.listar,
    enabled:  habilitado,
  })
}

/** Entregar y retirar, y ver lo entregado o lo del expediente. */
export function useMisDocumentosIdentidadMutations() {
  const qc = useQueryClient()
  const invalidar = () => void qc.invalidateQueries({ queryKey: CLAVE })

  const entregar = useMutation({
    mutationFn: (envio: EnvioDocumentoIdentidad) => misDocumentosIdentidadService.entregar(envio),
    onSuccess: (respuesta) => {
      notificar.exito('Documento enviado a Talento Humano', respuesta.mensaje)
      invalidar()
    },
    onError: notificar.alFallarSalvoCampos('No se pudo enviar el documento a Talento Humano'),
  })

  const retirar = useMutation({
    mutationFn: (id: number) => misDocumentosIdentidadService.retirar(id),
    onSuccess: () => {
      notificar.exito('Entrega retirada', 'Talento Humano ya no la revisará. Puede volver a subir el documento.')
      invalidar()
    },
    onError: notificar.alFallar('No se pudo retirar la entrega'),
  })

  const verArchivo = useMutation({
    mutationFn: async ({ id, cara, nombre }: { id: number; cara: 'archivo' | 'reverso'; nombre: string }) => {
      if (!abrirOGuardarArchivo(await misDocumentosIdentidadService.archivo(id, cara), nombre)) {
        notificar.aviso('El navegador bloqueó la pestaña', 'El archivo se descargó.')
      }
    },
    onError: notificar.alFallar('No se pudo abrir lo que entregó'),
  })

  const descargar = useMutation({
    mutationFn: async ({ id, nombre }: { id: number; nombre: string }) => {
      if (!abrirOGuardarArchivo(await misDocumentosIdentidadService.descargar(id), nombre)) {
        notificar.aviso('El navegador bloqueó la pestaña', 'El documento se descargó.')
      }
    },
    onError: notificar.alFallar('No se pudo descargar el documento de su expediente'),
  })

  return { entregar, retirar, verArchivo, descargar }
}
