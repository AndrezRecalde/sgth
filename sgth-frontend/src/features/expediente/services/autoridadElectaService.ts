import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'

/** Un acto del período de una autoridad, en trámite o emitido. */
type ActoDelPeriodo = { id: number; estado: string; codigo_registro: string | null; fecha_efectiva: string | null }

/** Una autoridad electa en funciones y su período (diseño, 9.14; fase 4.1). */
export type AutoridadElecta = {
  contrato_id: number
  servidor: { id: number | null; nombre: string; cedula: string | null }
  /** El puesto: Prefecto/a o Viceprefecto/a. */
  puesto_id: number
  dignidad: string | null
  unidad: string | null
  desde: string | null
  /**
   * El último día del período; ese día el vínculo se cierra solo. Siempre lo
   * hay: lo exige la base desde el 2026-10-21.
   */
  hasta: string
  dias_restantes: number
  credencial: string | null
  /** Si el Consejo lo designó (COOTAD Art. 47 n), el número de la resolución. */
  designacion: string | null
  inicio: ActoDelPeriodo | null
  /** Sin acto que lo diga, Talento Humano corrige el fin que fijó el sistema. */
  puede_fijar_fin: boolean
  cese: (ActoDelPeriodo & { causal: string | null }) | null
  /** El período siguiente de la autoridad reelegida. */
  siguiente: ActoDelPeriodo | null
  /** Quien entra a su puesto cuando termina (2026-10-21). */
  sucesor: (ActoDelPeriodo & { nombre: string }) | null
  /** La licencia del Consejo en curso o por venir (fase 4.1b). */
  ausencia: (ActoDelPeriodo & { desde: string | null; hasta: string | null }) | null
  /** Quién la subroga, o a quién subroga (fase 4.1b). */
  subrogacion: { rol: 'subrogado' | 'subrogante'; con: string; desde: string | null; hasta: string | null; estado: string } | null
  /**
   * La dignidad que va a asumir, cuando el Prefecto se fue para siempre y la
   * asunción todavía no rige (COOTAD Art. 52 núm. 1; fase 4.1b).
   */
  asuncion: (ActoDelPeriodo & { dignidad: string | null }) | null
  es_prefecto: boolean
}

/**
 * Una autoridad que entra: su período todavía no rige, así que no tiene
 * vínculo ni sale entre las autoridades en funciones (2026-10-21).
 */
export type AutoridadEntrante = {
  movimiento_id: number
  servidor: { id: number | null; nombre: string; cedula: string | null }
  dignidad: string | null
  unidad: string | null
  /** El día de la posesión: ese día empieza el período. */
  desde: string | null
  hasta: string | null
  credencial: string | null
  /** Si el Consejo lo designó (COOTAD Art. 47 n), el número de la resolución. */
  designacion: string | null
  inicio: ActoDelPeriodo
  /** La autoridad en funciones en ese puesto, y su último día. */
  sucede_a: { contrato_id: number; nombre: string; hasta: string } | null
  /** Por qué el relevo no cuadra: la saliente termina después de que entra. */
  aviso: string | null
}

/**
 * Una dignidad de elección popular y quién la ocupa: lo único que puede
 * elegir el formulario del inicio del período (fase 4.1).
 */
export type Dignidad = {
  puesto_id: number
  unidad_administrativa_id: number
  dignidad: string | null
  unidad: string | null
  rmu: string | null
  /** Quién la ocupa hoy, si alguien la ocupa. */
  ocupada_por: string | null
  /** Y hasta cuándo: el período que entra no empieza antes. */
  ocupada_hasta: string | null
  /**
   * Si es la Prefectura. A ella no se llega por designación del Consejo
   * (COOTAD Art. 47 n), así que el selector no la ofrece en ese caso.
   */
  es_prefectura: boolean
}

export type SubrogacionPorLeyData = {
  fecha_inicio: string
  fecha_fin: string
  motivo: string
  resolucion_numero: string
  observacion?: string | null
}

/** Lo que devuelve registrar las vacaciones de una autoridad. */
export type VacacionesRegistradas = {
  vacacion_id: number
  folio: string | null
  dias: number
  /** Las del Prefecto de más de tres días preparan la subrogación por ley del Viceprefecto. */
  subrogacion_preparada: boolean
}

export type VacacionesDeAutoridadData = {
  fecha_inicio: string
  fecha_fin: string
  resolucion_numero: string
  observacion?: string | null
}

export const autoridadElectaService = {
  listar: () =>
    api.get<ApiResponse<AutoridadElecta[]>>('/expediente/autoridades-electas').then((r) => r.data.datos),

  dignidades: () =>
    api
      .get<ApiResponse<Dignidad[]>>('/expediente/autoridades-electas/dignidades')
      .then((r) => r.data.datos),

  entrantes: () =>
    api
      .get<ApiResponse<AutoridadEntrante[]>>('/expediente/autoridades-electas/entrantes')
      .then((r) => r.data.datos),

  /** La subrogación por ley del Viceprefecto, en borrador (COOTAD Art. 52 núm. 1; fase 4.1b). */
  registrarSubrogacionPorLey: (data: SubrogacionPorLeyData) =>
    api
      .post<ApiResponse<{ subrogacion_id: number; movimiento_id: number | null }>>(
        '/expediente/autoridades-electas/subrogacion-por-ley',
        data,
      )
      .then((r) => r.data.datos),

  /**
   * Las vacaciones que le concede el Consejo (COOTAD Art. 47 s; fase 4.1d).
   *
   * No quedan en borrador como los actos de autoridad: la resolución es la
   * autorización y el papel firmado a la vez, así que los días salen del saldo
   * en el momento.
   */
  registrarVacaciones: (servidorId: number, data: VacacionesDeAutoridadData) =>
    api
      .post<ApiResponse<VacacionesRegistradas>>(
        '/expediente/autoridades-electas/vacaciones',
        { servidor_id: servidorId, ...data },
      )
      .then((r) => r.data.datos),

  fijarFinDelPeriodo: (contratoId: number, fechaFin: string) =>
    api
      .post<ApiResponse<{ contrato_id: number; fecha_fin: string | null }>>(
        `/expediente/contratos/${contratoId}/fin-del-periodo`,
        { fecha_fin: fechaFin },
      )
      .then((r) => r.data.datos),
}
