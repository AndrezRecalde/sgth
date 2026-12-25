import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'

/*
| `GET sgth/inicio` (docs/diseno-inicio-talento-humano.md, 4.4): el Inicio de
| Talento Humano por bloques. Un bloque para el que el usuario no tiene permiso
| llega en null; dentro de «Por atender», «Próximos plazos» y «Procesos en
| curso», cada fila llega solo con su permiso. Los tipos se escriben aquí, como
| los del tablero de Tecnologías: el servicio del backend arma arrays, y
| Scramble no los describe con detalle.
*/

/** Las cuatro tarjetas de arriba. */
export type HoyTh = {
  servidores_activos: { total: number; sin_vinculo: number } | null
  ausentes_hoy: { total: number; vacaciones: number; licencias: number; permisos: number; actos: number } | null
  ocupacion: { porcentaje: number; vacantes: number } | null
  vencen_en_30_dias: { total: number; vencidos: number; proximos_7_dias: number } | null
}

export type GrupoBandeja = 'asistencia' | 'expediente' | 'acciones' | 'novedades'

export type ClaveBandeja =
  | 'permisos_por_confirmar'
  | 'certificados_por_aprobar'
  | 'vacaciones_por_registrar'
  | 'licencias_por_aprobar'
  | 'calendario_por_confirmar'
  | 'titulos_por_validar'
  | 'cargas_por_validar'
  | 'documentos_por_validar'
  | 'declaraciones_por_informar'
  | 'solicitudes_de_accion'
  | 'acciones_por_suscribir'
  | 'acciones_por_registrar'
  | 'acciones_por_notificar'
  | 'novedades_por_entregar'

/** Una fila de «Por atender». Los datos extra solo llegan en la fila que los usa. */
export type FilaBandeja = {
  grupo: GrupoBandeja
  clave: ClaveBandeja
  total: number
  /** Permisos que pasan a falta en la próxima revisión. */
  vencen_hoy?: number
  /** El certificado más antiguo sin aprobar (Y-m-d). */
  mas_antiguo?: string | null
  /** La campaña de documentos abierta, si la hay. */
  campana?: string | null
  /** Borradores que son cesaciones por contrato vencido. */
  cesaciones_automaticas?: number
  /** El mes de las novedades o de las declaraciones (Y-m). */
  periodo?: string
  /** La declaración por informar más antigua; vacío si todas van ya en un archivo. */
  desde?: string | null
  /** Las que van en un archivo sin marcar como subido. */
  en_archivo?: number
  /** A quiénes les tocaba declarar ese mes y no la tienen registrada. */
  sin_presentar?: number
  /** Hasta cuándo se informa a la Contraloría (Y-m-d). */
  limite?: string
  /** El año del calendario de feriados. */
  anio?: number
}

export type TipoPlazo = 'contrato' | 'periodo_de_prueba' | 'reintegro' | 'subrogacion' | 'convenio_de_pasantia' | 'sumario'

export type Plazo = {
  tipo: TipoPlazo
  fecha: string
  /** Negativo si ya venció. */
  dias_restantes: number
  /** Sin el nombre en los sumarios (D11) y en los convenios. */
  servidor: { id: number; nombre: string } | null
  unidad: string | null
  detalle: string | null
  referencia_id: number
}

export type TipoSeguimiento = 'cedulas_por_caducar' | 'vacaciones_cerca_del_tope' | 'pasantias_por_cerrar'

export type PlazosTh = {
  proximos: Plazo[]
  en_seguimiento: { tipo: TipoSeguimiento; total: number }[]
}

export type PlantillaTh = {
  plazas: { total: number; ocupadas: number; vacantes: number; ocupacion: number }
  por_regimen: { regimen: string; plazas: number; ocupadas: number; vacantes: number }[]
  por_modalidad: { tipo_nombramiento: string; etiqueta: string; total: number; ocupa_plaza: boolean }[]
  /** Solo para quien ve el expediente. */
  movimientos: { ingresos: number; salidas: number; traslados: number } | null
}

export type AsistenciaMesTh = {
  desde: string
  hasta: string
  por_tipo: { tipo: string; etiqueta: string; mes: number; mes_anterior: number }[]
  faltas_injustificadas: number
}

export type ProcesosTh = {
  reclutamiento: { publicadas: number; en_evaluacion: number; en_evaluacion_medica: number } | null
  pasantias: { en_curso: number; por_iniciar: number; por_cerrar: number; sin_tutor: number } | null
  disciplinario: { sumarios_en_tramite: number; con_plazo_vencido: number; vistos_buenos_en_tramite: number } | null
  certificaciones: { total: number; al_dia: number; por_vencer: number; vencida: number; sin_evaluacion: number } | null
}

export type InicioTh = {
  hoy: HoyTh | null
  por_atender: FilaBandeja[] | null
  plazos: PlazosTh | null
  plantilla: PlantillaTh | null
  asistencia_mes: AsistenciaMesTh | null
  procesos: ProcesosTh | null
}

export const inicioThService = {
  obtener: () => api.get<ApiResponse<InicioTh>>('/sgth/inicio').then((r) => r.data.datos),
}
