import api from '@/lib/axios'
import type {
  ApiResponse,
  DatosPersonalesConEncabezado,
  Servidor,
  ServidorBusqueda,
  ServidorConRelaciones,
  ServidorParams,
} from '@/types/api'
import type { ServidorBasicoFormData } from '../schemas/servidorBasico.schema'
import type { ServidorLaboralFormData } from '../schemas/servidorLaboral.schema'

export const servidorService = {
  /** El buscador por nombre o cédula de `BuscarServidorSelect`: lo justo para elegir. */
  buscar: (termino: string) =>
    api
      .get<ApiResponse<ServidorBusqueda[]>>('/expediente/servidores/buscar', { params: { search: termino, per_page: 10 } })
      .then((r) => r.data.datos),

  /** El que ya está elegido, por su id, con lo mismo que trae el buscador. */
  buscarPorId: (id: number) =>
    api
      .get<ApiResponse<ServidorBusqueda>>(`/expediente/servidores/buscar/${id}`)
      .then((r) => r.data.datos),

  /**
   * La identificación, el contacto y lo de la cabecera, sin la remuneración
   * ni el resto de la ficha: lo de Trabajo Social en «Familia y condición»
   * (`ver-datos-personales-servidor`).
   */
  datosPersonales: (id: number) =>
    api
      .get<ApiResponse<DatosPersonalesConEncabezado>>(`/expediente/servidores/${id}/datos-personales`)
      .then((r) => r.data.datos),

  // Lista lo justo para elegir a una persona, sin abrir su expediente: quien
  // registra permisos o vacaciones a nombre de otro no tiene por qué verlo.
  listarParaElegir: (params: {
    unidad_administrativa_id?: number
    es_jefe?: 1
    en_funciones?: 1
    per_page: number
  }) =>
    api
      .get<ApiResponse<ServidorBusqueda[]>>('/expediente/servidores/buscar', { params })
      .then((r) => r.data.datos),

  listar: (params?: ServidorParams) =>
    api
      .get<{
        exito: boolean
        datos: ServidorConRelaciones[]
        meta: {
          pagina_actual: number
          por_pagina: number
          total: number
          ultima_pagina: number
        }
      }>('/expediente/servidores', { params })
      .then((r) => ({
        data: r.data.datos ?? [],
        total: r.data.meta?.total ?? 0,
        current_page: r.data.meta?.pagina_actual ?? 1,
      })),

  // `ServidorController` responde con `obtenerExpedienteCompleto`:
  // trae unidad, puesto con cargo y partida, y contrato vigente.
  obtener: (id: number) =>
    api
      .get<ApiResponse<ServidorConRelaciones>>(`/expediente/servidores/${id}`)
      .then((r) => r.data.datos),

  // `storeBasico` responde con un `ServidorResource` recién creado: sin
  // relaciones cargadas, pero con la ficha completa que el llamador necesita
  // para encadenar la vinculación.
  crear: (data: ServidorBasicoFormData) =>
    api
      .post<ApiResponse<ServidorConRelaciones>>('/expediente/servidores/basico', data)
      .then((r) => r.data.datos),

  editar: (
    id: number,
    data: Partial<ServidorBasicoFormData & ServidorLaboralFormData>,
  ) =>
    api
      .put<ApiResponse<Servidor>>(`/expediente/servidores/${id}`, data)
      .then((r) => r.data.datos),

  exportarExcel: (params?: ServidorParams) =>
    api
      .get('/expediente/servidores-export/excel', { params, responseType: 'blob' })
      .then((r) => r.data),

  exportarPdf: (params?: ServidorParams) =>
    api
      .get('/expediente/servidores-export/pdf', { params, responseType: 'blob' })
      .then((r) => r.data),
}
