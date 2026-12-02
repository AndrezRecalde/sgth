import api from '@/lib/axios'
import type { ApiResponse, MisBienes } from '@/types/api'

/**
 * «Mis bienes»: lo que Olympo tiene a nombre del servidor, leído por la cédula
 * del expediente de la sesión y cruzado con el inventario TIC. El SGTH no
 * administra esos bienes: los registra Activos Fijos y Bodega en Olympo.
 */
export const misBienesService = {
  /** Cuando no hay nada que mostrar, o Olympo no respondió, `mensaje` dice por qué. */
  listar: () => api
    .get<ApiResponse<MisBienes>>('/autoservicio/mis-bienes')
    .then((r) => ({ ...r.data.datos, mensaje: r.data.mensaje })),
}
