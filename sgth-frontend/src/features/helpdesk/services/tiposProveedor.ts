/**
 * Escalar un ticket al proveedor de un contrato (docs/diseno-mantenimientos-y-
 * proveedor-tic.md, §4), a partir de `EscalamientoProveedorResource` y de los
 * contratos de `GET helpdesk/tickets/{ticket}/proveedor/contratos`.
 */

export type VeredictoProveedor = 'atendido' | 'reemplazado' | 'no_cubierto' | 'sin_arreglo'

/** Una vez que el ticket fue al proveedor: el requerimiento RP-AAAA-NNNN y lo que pasó con él. */
export type EscalamientoProveedor = {
  id: number
  numero: string
  /** Sin veredicto ni devuelto: el que está con el proveedor ahora. */
  abierto: boolean
  contrato: {
    id: number
    proceso: string
    tipo_contrato: string | null
    tipo_contrato_etiqueta: string | null
    proveedor: string | null
    fecha_fin: string | null
    /** El de hoy: si el contrato cambia de administrador, el ticket pasa al nuevo. */
    administrador: string | null
  } | null
  diagnostico: string
  escalado_por: string | null
  escalado_en: string
  recibido_por: string | null
  recibido_en: string | null
  devuelto_por: string | null
  devuelto_en: string | null
  motivo_devolucion: string | null
  documento_generado_en: string | null
  /** Desde que el administrador lo recibió, para él o el jefe de TIC. */
  puede_imprimir_requerimiento: boolean
  veredicto: VeredictoProveedor | null
  veredicto_etiqueta: string | null
  resolucion_proveedor: string | null
  /** `YYYY-MM-DD`. */
  atendido_en: string | null
  tecnico_proveedor: string | null
  informe: { nombre: string | null } | null
  veredicto_por: string | null
  veredicto_en: string | null
  mantenimiento_id: number | null
}

/**
 * `TicketResource.proveedor`: solo llega en la ficha y a quien lee las notas
 * internas; el solicitante ve la etapa, sin nombres.
 */
export type ProveedorDelTicket = {
  /** Recibir, devolver y registrar el veredicto: el administrador del contrato o el jefe de TIC. */
  puede_gestionar: boolean
  /** La constancia también la imprime el administrador, que la pantalla no distingue por sus permisos. */
  puede_imprimir_constancia: boolean
  /** Del último al primero. */
  escalamientos: EscalamientoProveedor[]
}

/**
 * Un contrato para escalar, el del equipo primero. Los vigentes, y el del
 * equipo aunque haya vencido (`vigente` en falso): con ese no se escala, pero
 * dice desde cuándo.
 */
export type ContratoParaEscalar = {
  id: number
  proceso: string
  tipo_contrato: string | null
  tipo_contrato_etiqueta: string | null
  proveedor: string | null
  /** `YYYY-MM-DD`. */
  fecha_inicio: string | null
  /** `YYYY-MM-DD`. */
  fecha_fin: string | null
  vigente: boolean
  administrador: string | null
  cubre_el_equipo: boolean
  /** Por qué no se puede escalar a este contrato: su administrador no recibiría el aviso. */
  aviso_administrador: string | null
}

export type EscalarAlProveedorData = {
  contrato_vigencia_id: number
  diagnostico: string
  /** Solo si el ticket todavía no tiene equipo. */
  bien_informatico_id: number | null
}

export type VeredictoProveedorData = {
  veredicto: VeredictoProveedor
  resolucion_proveedor: string
  /** `YYYY-MM-DD`, en la fecha local. */
  atendido_en: string
  tecnico_proveedor: string | null
  estado_equipo: 'disponible' | 'en_uso' | 'en_mantenimiento' | 'en_garantia' | null
  informe: File | null
}
