import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { conveniosService, type Convenio, type ConvenioData, type FiltrosConvenios } from '../services/conveniosService'

const CLAVE = ['pasantias', 'convenios'] as const

/** Los convenios con las instituciones educativas, con filtros. */
export function useConvenios(filtros: FiltrosConvenios = {}) {
  return useQuery({
    queryKey: [...CLAVE, filtros],
    queryFn: () => conveniosService.listar(filtros),
    staleTime: 1000 * 60,
    placeholderData: keepPreviousData,
  })
}

function useInvalidar() {
  const qc = useQueryClient()

  return () => {
    qc.invalidateQueries({ queryKey: CLAVE })
    // Cuántos convenios tiene cada institución.
    qc.invalidateQueries({ queryKey: ['pasantias', 'instituciones'] })
  }
}

export function useGuardarConvenio() {
  const invalidar = useInvalidar()

  return useMutation({
    mutationFn: ({ data, id }: { data: ConvenioData; id?: number }) => conveniosService.guardar(data, id),
    onSuccess: (convenio, { id }) => {
      notificar.exito(id ? 'Convenio actualizado' : 'Convenio registrado', `${convenio.numero} · ${convenio.situacion_etiqueta}`)
      invalidar()
    },
    // Los errores de campo los pinta el formulario; lo demás —una institución
    // desactivada, un convenio terminado— llega como mensaje.
    onError: notificar.alFallarSalvoCampos('No se pudo guardar el convenio'),
  })
}

export function useTerminarConvenio() {
  const invalidar = useInvalidar()

  return useMutation({
    mutationFn: ({ id, terminado_en, motivo }: { id: number; terminado_en: string; motivo: string }) =>
      conveniosService.terminar(id, { terminado_en, motivo }),
    onSuccess: (convenio) => {
      notificar.exito('Convenio terminado', `${convenio.numero} · ${convenio.situacion_etiqueta}`)
      invalidar()
    },
    onError: notificar.alFallarSalvoCampos('No se pudo terminar el convenio'),
  })
}

/** Baja el PDF firmado con su nombre original. */
export function useDescargarConvenio() {
  return useMutation({
    mutationFn: (convenio: Convenio) => conveniosService.descargar(convenio.id),
    onSuccess: (blob, convenio) => guardarArchivo(blob, convenio.documento_nombre ?? `convenio-${convenio.numero}.pdf`),
    onError: notificar.alFallar('No se pudo descargar el PDF del convenio'),
  })
}
