import api from '@/lib/axios'
import type { ApiResponse, MiRolDePago, MisRolesDePago } from '@/types/api'

const URL = '/autoservicio/mis-roles-pago'

/**
 * «Mis roles de pago»: lo que Financiero cerró en Olympo, leído por la cédula
 * del expediente de la sesión. El SGTH no los calcula.
 */
export const misRolesPagoService = {
  /**
   * Los roles de un año y los años que tienen roles. Sin año, el más reciente.
   * Cuando no hay nada que mostrar, `mensaje` dice por qué.
   */
  listar: (anio?: number) => api
    .get<ApiResponse<MisRolesDePago>>(URL, { params: anio ? { anio } : undefined })
    .then((r) => ({ ...r.data.datos, mensaje: r.data.mensaje })),

  ver: (id: number) => api.get<ApiResponse<MiRolDePago>>(`${URL}/${id}`).then((r) => r.data.datos),
}
