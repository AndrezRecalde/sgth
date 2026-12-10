import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import type { EstudianteData, PracticaData } from '../schemas/pasantia.schema'
import { pasantiasService } from '../services/pasantiasService'
import type { FiltrosPasantias, Pasantia } from '../services/tiposPasantia'

export const CLAVE_PASANTIAS = ['pasantias', 'registro'] as const

/** El listado, por páginas y con filtros. */
export function usePasantias(filtros: FiltrosPasantias, page: number) {
  return useQuery({
    queryKey: [...CLAVE_PASANTIAS, 'lista', filtros, page],
    queryFn: () => pasantiasService.listar(filtros, page),
    staleTime: 1000 * 30,
    placeholderData: keepPreviousData,
  })
}

export function usePasantia(id: number) {
  return useQuery({
    queryKey: [...CLAVE_PASANTIAS, 'ficha', id],
    queryFn: () => pasantiasService.ver(id),
    enabled: Number.isFinite(id) && id > 0,
  })
}

/**
 * Lo que se sabe de un documento antes de registrar: se pregunta al pulsar
 * «Buscar», y con la respuesta se llenan los datos del que ya vino.
 */
export function useBuscarPasante() {
  return useMutation({
    mutationFn: (numeroDocumento: string) => pasantiasService.buscarPasante(numeroDocumento),
    onError: notificar.alFallar('No se pudo buscar el documento'),
  })
}

/**
 * Deja la ficha nueva en la caché y refresca el listado, y el convenio y el
 * oficio de aceptación, que se arman con los datos de la ficha (la clave es la
 * de `claveConvenioOficio`, escrita aquí para no importar en círculo).
 */
export function useActualizarFicha() {
  const qc = useQueryClient()

  return (pasantia: Pasantia) => {
    qc.setQueryData([...CLAVE_PASANTIAS, 'ficha', pasantia.id], pasantia)
    qc.invalidateQueries({ queryKey: [...CLAVE_PASANTIAS, 'lista'] })
    qc.invalidateQueries({ queryKey: [...CLAVE_PASANTIAS, 'convenio-y-oficio', pasantia.id] })
  }
}

export function useRegistrarPasantia() {
  const actualizar = useActualizarFicha()

  return useMutation({
    mutationFn: ({ pasante, practica }: { pasante: EstudianteData; practica: PracticaData }) =>
      pasantiasService.registrar(pasante, practica),
    onSuccess: (pasantia) => {
      notificar.exito('Pasantía registrada', `${pasantia.pasante.nombre_completo} · ${pasantia.situacion_etiqueta}`)
      actualizar(pasantia)
    },
    onError: notificar.alFallarSalvoCampos('No se pudo registrar la pasantía'),
  })
}

export function useCorregirPasantia(id: number) {
  const actualizar = useActualizarFicha()

  return useMutation({
    mutationFn: (practica: PracticaData) => pasantiasService.corregir(id, practica),
    onSuccess: (pasantia) => {
      notificar.exito('Pasantía corregida')
      actualizar(pasantia)
    },
    onError: notificar.alFallarSalvoCampos('No se pudo corregir la pasantía'),
  })
}

export function useCorregirPasante(pasantiaId: number) {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: ({ id, pasante }: { id: number; pasante: Omit<EstudianteData, 'tipo_documento' | 'numero_documento'> }) =>
      pasantiasService.corregirPasante(id, pasante),
    onSuccess: (pasante) => {
      notificar.exito('Datos del estudiante corregidos', pasante.nombre_completo)
      // Sirven para todas sus pasantías.
      qc.invalidateQueries({ queryKey: CLAVE_PASANTIAS })
      qc.invalidateQueries({ queryKey: [...CLAVE_PASANTIAS, 'ficha', pasantiaId] })
    },
    onError: notificar.alFallarSalvoCampos('No se pudieron corregir los datos'),
  })
}
