import api from '@/lib/axios'
import type { ApiResponse, CumpleanosDeHoy } from '@/types/api'

/**
 * Los cumpleaños de hoy, para el inicio del Portal: los servidores activos de
 * la institución que cumplen años y si uno de ellos es quien mira.
 */
export const cumpleanosService = {
  deHoy: () => api
    .get<ApiResponse<CumpleanosDeHoy>>('/autoservicio/cumpleanos-de-hoy')
    .then((r) => r.data.datos),
}
