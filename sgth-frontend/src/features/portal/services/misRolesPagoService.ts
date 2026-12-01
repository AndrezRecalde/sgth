import api from '@/lib/axios'
import { nombreDelArchivo } from '@/lib/archivo'
import type { ApiResponse, MiRolDePago, MisRolesDePago } from '@/types/api'

const URL = '/autoservicio/mis-roles-pago'

/**
 * «Mis roles de pago»: lo que Financiero cerró en Olympo, leído por la cédula
 * del expediente de la sesión. El SGTH no los calcula.
 */
export const misRolesPagoService = {
  /**
   * Los roles de un mes («AAAA-MM») y los meses que tienen roles. Sin mes, el
   * más reciente. Cuando no hay nada que mostrar, `mensaje` dice por qué.
   */
  listar: (mes?: string) => api
    .get<ApiResponse<MisRolesDePago>>(URL, { params: mes ? { mes } : undefined })
    .then((r) => ({ ...r.data.datos, mensaje: r.data.mensaje })),

  ver: (id: number) => api.get<ApiResponse<MiRolDePago>>(`${URL}/${id}`).then((r) => r.data.datos),

  /** El rol en PDF, con el nombre que le pone el backend («rol-de-pago_2026-10_mensual.pdf»). */
  pdf: (id: number) => api
    .get<Blob>(`${URL}/${id}/pdf`, { responseType: 'blob' })
    .then((r) => ({ blob: r.data, nombre: nombreDelArchivo(r.headers?.['content-disposition']) })),
}
