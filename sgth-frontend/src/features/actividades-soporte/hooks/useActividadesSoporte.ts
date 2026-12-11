import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { clavesActividadesSoporte } from '../constants/actividades'
import { actividadesSoporteService, type FiltrosActividadesSoporte, type FormatoInforme } from '../services/actividadesSoporteService'

/** El informe en pantalla. Al cambiar el rango o el técnico se queda el anterior hasta que llega el nuevo. */
export function useActividadesSoporte(filtros: FiltrosActividadesSoporte) {
  return useQuery({
    queryKey: clavesActividadesSoporte.informe(filtros),
    queryFn: () => actividadesSoporteService.obtener(filtros),
    placeholderData: keepPreviousData,
  })
}

/** Los técnicos que se pueden elegir; solo se pide con `ver-actividades-soporte-todos`. */
export function useTecnicosActividades(habilitado: boolean) {
  return useQuery({
    queryKey: clavesActividadesSoporte.tecnicos,
    queryFn: actividadesSoporteService.tecnicos,
    enabled: habilitado,
  })
}

/** Descarga el informe en Excel o en PDF firmado, con el mismo rango y técnico que en pantalla. */
export function useDescargaActividades() {
  return useMutation({
    mutationFn: async ({ filtros, formato }: { filtros: FiltrosActividadesSoporte; formato: FormatoInforme }) =>
      guardarArchivo(
        await actividadesSoporteService.archivo(filtros, formato),
        `actividades-de-soporte-${filtros.desde}-a-${filtros.hasta}.${formato === 'excel' ? 'xlsx' : 'pdf'}`,
      ),
    onError: notificar.alFallar('No se pudo descargar el informe'),
  })
}
