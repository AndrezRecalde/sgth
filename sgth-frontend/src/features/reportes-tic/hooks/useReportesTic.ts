import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { hoyIso } from '@/lib/fecha'
import { clavesReportesTic } from '../constants/claves'
import { reportesTicService, type FormatoArchivo, type NombreReporteTic, type ParametrosReporte } from '../services/reportesTicService'

/** Un reporte en pantalla. Al cambiar un filtro se queda el anterior hasta que llega el nuevo. */
export function useReporteTic<R extends NombreReporteTic>(reporte: R, parametros: ParametrosReporte) {
  return useQuery({
    queryKey: clavesReportesTic.reporte(reporte, parametros),
    queryFn: () => reportesTicService.obtener(reporte, parametros),
    placeholderData: keepPreviousData,
  })
}

const NOMBRE_ARCHIVO: Record<NombreReporteTic, string> = {
  inventario: 'inventario-de-equipos',
  obsolescencia: 'obsolescencia',
  tickets: 'mesa-de-ayuda',
  satisfaccion: 'satisfaccion',
  consumos: 'consumo-de-consumibles',
  'saldo-consumibles': 'saldo-de-consumibles',
  contratos: 'requerimientos-al-proveedor',
}

/** Descarga un reporte en Excel o en PDF, con los mismos filtros que en pantalla. */
export function useDescargaReporteTic() {
  return useMutation({
    mutationFn: async ({ reporte, parametros, formato }: { reporte: NombreReporteTic; parametros: ParametrosReporte; formato: FormatoArchivo }) =>
      guardarArchivo(
        await reportesTicService.archivo(reporte, parametros, formato),
        `${NOMBRE_ARCHIVO[reporte]}-${hoyIso()}.${formato === 'excel' ? 'xlsx' : 'pdf'}`,
      ),
    onError: notificar.alFallar('No se pudo descargar el reporte'),
  })
}

/**
 * Los contratos del reporte por contrato (D18). Con la lista vacía, quien no
 * ve toda la mesa no tiene la pestaña.
 */
export function useContratosDelReporte(habilitado = true) {
  return useQuery({
    queryKey: clavesReportesTic.contratosDisponibles,
    queryFn: reportesTicService.contratosDisponibles,
    staleTime: 5 * 60_000,
    enabled: habilitado,
  })
}
