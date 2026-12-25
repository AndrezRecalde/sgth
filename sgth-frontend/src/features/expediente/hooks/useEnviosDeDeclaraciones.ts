import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import type { EnvioSubidoFormData } from '../schemas/envioSubido.schema'
import { envioDeclaracionesService } from '../services/envioDeclaracionesService'
import { CLAVE_DECLARACIONES } from './useDeclaraciones'

/** Los archivos generados para la Contraloría, del más nuevo al más viejo. */
export function useEnviosDeDeclaraciones(page: number) {
  return useQuery({
    // Cuelga de `declaraciones`: marcar un envío cambia también el estado de las suyas.
    queryKey: [CLAVE_DECLARACIONES, 'envios', page],
    queryFn:  () => envioDeclaracionesService.listar(page),
    placeholderData: keepPreviousData,
  })
}

export function useEnvioMutations() {
  const qc = useQueryClient()
  const invalidar = () => qc.invalidateQueries({ queryKey: [CLAVE_DECLARACIONES] })

  const descargar = useMutation({
    mutationFn: async (id: number) => {
      const { blob, nombre } = await envioDeclaracionesService.archivo(id)
      guardarArchivo(blob, nombre ?? `declaraciones-${id}.txt`)
    },
    onError: notificar.alFallar('No se pudo descargar el archivo para la Contraloría'),
  })

  const marcarSubido = useMutation({
    mutationFn: ({ id, data }: { id: number; data: EnvioSubidoFormData }) =>
      envioDeclaracionesService.marcarSubido(id, data),
    onSuccess: () => {
      notificar.exito('Archivo marcado como subido', 'Sus declaraciones quedaron informadas.')
      void invalidar()
    },
    onError: notificar.alFallarSalvoCampos('No se pudo marcar el archivo como subido'),
  })

  const quitarSubido = useMutation({
    mutationFn: envioDeclaracionesService.quitarSubido,
    onSuccess: () => {
      notificar.exito('Marca retirada', 'El archivo vuelve a estar por subir.')
      void invalidar()
    },
    onError: notificar.alFallar('No se pudo quitar la marca de subido'),
  })

  const descartar = useMutation({
    mutationFn: envioDeclaracionesService.descartar,
    onSuccess: () => {
      notificar.exito('Archivo descartado', 'Sus declaraciones vuelven a estar por informar.')
      void invalidar()
    },
    onError: notificar.alFallar('No se pudo descartar el archivo'),
  })

  return { descargar, marcarSubido, quitarSubido, descartar }
}
