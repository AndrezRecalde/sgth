import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { enlaceEstudianteService, type EnlaceEstudiante } from '../services/enlaceEstudianteService'
import { CLAVE_PASANTIAS } from './usePasantias'

const clave = (pasantiaId: number) => [...CLAVE_PASANTIAS, 'enlace', pasantiaId]

/** Solo para Talento Humano: el backend no se lo da a nadie más. */
export function useEnlaceEstudiante(pasantiaId: number, habilitado: boolean) {
  return useQuery({
    queryKey: clave(pasantiaId),
    queryFn: () => enlaceEstudianteService.ver(pasantiaId),
    enabled: habilitado && pasantiaId > 0,
  })
}

/** Generar uno, cambiarlo por otro o anularlo: el backend devuelve cómo queda. */
export function useCambiarEnlace(pasantiaId: number, accion: 'generar' | 'anular') {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: () => enlaceEstudianteService[accion](pasantiaId),
    onSuccess: (r) => {
      qc.setQueryData<EnlaceEstudiante>(clave(pasantiaId), r.datos)
      // Al anular, el mensaje del backend ya lo dice todo: repetirlo en el título sobraba.
      if (accion === 'generar') notificar.exito('Enlace listo', r.mensaje)
      else notificar.exito(r.mensaje)
    },
    onError: notificar.alFallar(accion === 'generar' ? 'No se pudo generar el enlace' : 'No se pudo anular el enlace'),
  })
}

/** El avance que ve el estudiante. Sin reintentos: un 404 es la respuesta. */
export function useAvanceEstudiante(codigo: string) {
  return useQuery({
    queryKey: ['pasantia-estudiante', codigo],
    queryFn: () => enlaceEstudianteService.avance(codigo),
    retry: false,
  })
}

export function useDescargarDocumentoEstudiante(codigo: string) {
  return useMutation({
    mutationFn: () => enlaceEstudianteService.documento(codigo),
    onSuccess: ({ blob, nombre }) => guardarArchivo(blob, nombre),
    onError: notificar.alFallar('No se pudo descargar el documento'),
  })
}
