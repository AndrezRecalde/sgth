/** Las cifras de un grupo de requerimientos (`ReporteContratosService::cifras`). */
export type CifrasContrato = {
  requerimientos: number
  /** Atendidos más reemplazados: los que el proveedor resolvió. */
  resueltos: number
  atendidos: number
  reemplazados: number
  no_cubiertos: number
  sin_arreglo: number
  devueltos: number
  anulados: number
  en_curso: number
  /** De los que el proveedor ya respondió; los en curso no entran. */
  dias_promedio: number | null
  dias_maximo: number | null
  dias_habiles_promedio: number | null
  dias_habiles_maximo: number | null
}

export type ContratoDelReporte = CifrasContrato & {
  id: number
  proceso: string
  tipo: string | null
  proveedor: string | null
  administrador: string | null
  fecha_inicio: string | null
  fecha_fin: string | null
}

export type SituacionRequerimiento =
  | 'por_recibir' | 'con_proveedor' | 'devuelto' | 'anulado'
  | 'atendido' | 'reemplazado' | 'no_cubierto' | 'sin_arreglo'

export type RequerimientoDelReporte = {
  id: number
  numero: string
  contrato_id: number
  contrato: string | null
  ticket_id: number
  folio: string | null
  asunto: string | null
  equipo: string | null
  escalado_en: string
  recibido_en: string | null
  requerimiento_en: string | null
  atendido_en: string | null
  situacion: SituacionRequerimiento
  situacion_etiqueta: string
  veredicto: string | null
  tecnico_proveedor: string | null
  /** Desde dónde corren los días (D16): el requerimiento impreso o la recepción. */
  dias_desde: 'requerimiento' | 'recepcion' | null
  dias: number | null
  dias_habiles: number | null
  /** Sigue con el proveedor: los días van hasta hoy. */
  en_curso: boolean
}

/** `ReporteContratosService::generar` (PR E): los requerimientos al proveedor por contrato. */
export type ReporteContratos = {
  desde: string
  hasta: string
  contrato_id: number | null
  totales: CifrasContrato
  contratos: ContratoDelReporte[]
  requerimientos: RequerimientoDelReporte[]
}

/** Un contrato que el usuario puede elegir (D18): todos con la mesa entera, los suyos si los administra. */
export type ContratoDisponible = { id: number; proceso: string; proveedor: string | null; vigente: boolean }
