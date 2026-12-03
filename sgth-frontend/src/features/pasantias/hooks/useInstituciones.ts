import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import {
  institucionesService,
  type FiltrosInstituciones,
  type InstitucionEducativaData,
} from '../services/institucionesService'

const CLAVE = ['pasantias', 'instituciones'] as const

/** El catálogo de instituciones educativas, con filtros. */
export function useInstituciones(filtros: FiltrosInstituciones = {}) {
  return useQuery({
    queryKey: [...CLAVE, filtros],
    queryFn: () => institucionesService.listar(filtros),
    staleTime: 1000 * 60,
    placeholderData: keepPreviousData,
  })
}

export function useGuardarInstitucion() {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: ({ data, id }: { data: InstitucionEducativaData; id?: number }) =>
      institucionesService.guardar(data, id),
    onSuccess: (institucion, { id }) => {
      notificar.exito(id ? 'Institución educativa actualizada' : 'Institución educativa registrada', institucion.nombre)
      qc.invalidateQueries({ queryKey: CLAVE })
      // El nombre sale también en los convenios.
      qc.invalidateQueries({ queryKey: ['pasantias', 'convenios'] })
    },
    // Los errores de campo los pinta el formulario.
    onError: notificar.alFallarSalvoCampos('No se pudo guardar la institución educativa'),
  })
}
