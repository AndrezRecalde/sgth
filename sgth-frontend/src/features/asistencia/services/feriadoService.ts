import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'

export type TipoDiaNoLaborable = 'nacional' | 'local' | 'suspension'

/** Un día no laborable del calendario de un año (docs/diseno-feriados.md, 4.1). */
export type DiaNoLaborable = {
  /** Cómo se nombra el día en el API: un año sin guardar todavía no tiene ids. */
  clave: string
  /** El año de su calendario: el Año Nuevo que se adelanta sale en el anterior. */
  anio: number
  nombre: string
  tipo: TipoDiaNoLaborable
  tipo_etiqueta: string
  /** La fecha del feriado y el día en que se descansa, `YYYY-MM-DD`. */
  fecha: string
  descanso: string
  trasladado: boolean
  norma: string | null
  se_repite: boolean
  puede_cambiar: boolean
  puede_quitar: boolean
}

export type CalendarioDeFeriados = {
  anio: number
  /** Los años que se pueden abrir. */
  anios: number[]
  /** Un año anterior: solo de consulta. */
  cerrado: boolean
  por_confirmar: boolean
  /** Tiene el permiso y el año no está cerrado. */
  puede_gestionar: boolean
  confirmado_en: string | null
  confirmado_por: string | null
  norma: string | null
  dias: DiaNoLaborable[]
}

export type RegistrarDiaData = {
  tipo: 'local' | 'suspension'
  nombre: string
  fecha: string
  descanso: string | null
  se_repite: boolean
  norma: string | null
}

/** Cuántos trámites en curso, con su fecha ya guardada, tienen un día en su plazo. */
export type TramitesEnCurso = {
  permisos: number
  vacaciones: number
  ingresos: number
  sumarios: number
  tickets: number
}

const URL = '/asistencia/feriados'

const calendario = (r: { data: ApiResponse<CalendarioDeFeriados> }) => r.data.datos

export const feriadoService = {
  /** Sin año, el que abre la pantalla: el que corre o, en diciembre, el siguiente. */
  ver: (anio: number | null) =>
    api.get<ApiResponse<CalendarioDeFeriados>>(URL, { params: { anio: anio ?? undefined } }).then(calendario),

  /** El día en que la ley haría descansar un feriado local de esa fecha. */
  descansoPropuesto: (fecha: string) =>
    api
      .get<ApiResponse<{ fecha: string; descanso: string }>>(`${URL}/descanso`, { params: { fecha } })
      .then((r) => r.data.datos.descanso),

  /** Con `anterior`, también los del descanso que se mueve, sin repetir. */
  tramitesEnCurso: (fecha: string, anterior?: string) =>
    api.get<ApiResponse<TramitesEnCurso>>(`${URL}/impacto`, { params: { fecha, anterior } }).then((r) => r.data.datos),

  registrar: (anio: number, datos: RegistrarDiaData) =>
    api.post<ApiResponse<CalendarioDeFeriados>>(`${URL}/${anio}/dias`, datos).then(calendario),

  cambiarDescanso: (dia: DiaNoLaborable, datos: { descanso: string; norma: string }) =>
    api.put<ApiResponse<CalendarioDeFeriados>>(`${URL}/${dia.anio}/dias/${dia.clave}`, datos).then(calendario),

  quitar: (dia: DiaNoLaborable, tambienLosSiguientes: boolean) =>
    api
      .delete<ApiResponse<CalendarioDeFeriados>>(`${URL}/${dia.anio}/dias/${dia.clave}`, {
        data: { tambien_los_siguientes: tambienLosSiguientes },
      })
      .then(calendario),

  confirmar: (anio: number, norma: string | null) =>
    api.post<ApiResponse<CalendarioDeFeriados>>(`${URL}/${anio}/confirmar`, { norma }).then(calendario),
}
