import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { feriadoService, type DiaNoLaborable, type RegistrarDiaData } from '../services/feriadoService'

/*
| El calendario de feriados (docs/diseno-feriados.md). Un cambio en un año
| puede mover otro —el feriado que se repite, el Año Nuevo que se adelanta—,
| así que se vuelven a pedir todos.
*/

/** El calendario de un año; sin año, el que elige el sistema al abrir. */
export function useCalendarioDeFeriados(anio: number | null) {
  return useQuery({
    queryKey: ['feriados', anio],
    queryFn: () => feriadoService.ver(anio),
    // El selector de año sigue puesto mientras llega el otro.
    placeholderData: keepPreviousData,
  })
}

/** Pide el descanso que propone la ley para esa fecha; `null` si no se pudo. */
export function useProponerDescanso() {
  const qc = useQueryClient()

  return (fecha: string): Promise<string | null> =>
    qc
      .fetchQuery({ queryKey: ['feriados', 'descanso', fecha], queryFn: () => feriadoService.descansoPropuesto(fecha) })
      .catch(() => null)
}

/** Los trámites en curso con ese día en su plazo. Sin caché: cambian mientras se atiende. */
export function useTramitesEnCurso(fecha: string, anterior?: string) {
  return useQuery({
    queryKey: ['feriados', 'impacto', fecha, anterior ?? null],
    queryFn: () => feriadoService.tramitesEnCurso(fecha, anterior),
    enabled: fecha !== '',
    staleTime: 0,
  })
}

function useAlCambiar() {
  const qc = useQueryClient()

  return () => {
    qc.invalidateQueries({ queryKey: ['feriados'] })
    // Los días que descontarían unas vacaciones dependen de los feriados.
    qc.invalidateQueries({ queryKey: ['vacaciones', 'conteo'] })
  }
}

export function useRegistrarDia(anio: number) {
  const alCambiar = useAlCambiar()

  return useMutation({
    mutationFn: (datos: RegistrarDiaData) => feriadoService.registrar(anio, datos),
    onSuccess: (_, datos) => {
      notificar.exito('Día no laborable registrado', `${datos.nombre}: se descansa el ${formatFecha(datos.descanso ?? datos.fecha)}.`)
      alCambiar()
    },
    onError: notificar.alFallarSalvoCampos('No se pudo registrar el día no laborable'),
  })
}

export function useCambiarDescanso(dia: DiaNoLaborable) {
  const alCambiar = useAlCambiar()

  return useMutation({
    mutationFn: (datos: { descanso: string; norma: string }) => feriadoService.cambiarDescanso(dia, datos),
    onSuccess: (_, datos) => {
      notificar.exito('Descanso cambiado', `${dia.nombre}: se descansa el ${formatFecha(datos.descanso)}.`)
      alCambiar()
    },
    onError: notificar.alFallarSalvoCampos('No se pudo cambiar el descanso'),
  })
}

export function useQuitarDia() {
  const alCambiar = useAlCambiar()

  return useMutation({
    mutationFn: ({ dia, tambienLosSiguientes }: { dia: DiaNoLaborable; tambienLosSiguientes: boolean }) =>
      feriadoService.quitar(dia, tambienLosSiguientes),
    onSuccess: (_, { dia, tambienLosSiguientes }) => {
      notificar.exito(
        'Día no laborable quitado',
        `${dia.nombre} ya no está en ${dia.anio}${tambienLosSiguientes ? ' ni en los años siguientes' : ''}.`,
      )
      alCambiar()
    },
    onError: notificar.alFallar('No se pudo quitar el día no laborable'),
  })
}

export function useConfirmarCalendario(anio: number) {
  const alCambiar = useAlCambiar()

  return useMutation({
    mutationFn: (norma: string | null) => feriadoService.confirmar(anio, norma),
    onSuccess: () => {
      notificar.exito('Calendario confirmado', `El de ${anio}. Si algo cambia después, puede corregirlo.`)
      alCambiar()
    },
    onError: notificar.alFallarSalvoCampos('No se pudo confirmar el calendario'),
  })
}
