import { ROUTES } from '@/config/routes'
import { formatFechaMes } from '@/lib/fecha'
import type { ClaveBandeja, FilaBandeja, GrupoBandeja, Plazo, TipoPlazo, TipoSeguimiento } from '../services/inicioThService'

/** El nombre del mes de un período `AAAA-MM`: «noviembre de 2026». */
export function nombreDelPeriodo(periodo: string): string {
  return new Date(`${periodo}-01T00:00:00Z`).toLocaleDateString('es-EC', { timeZone: 'UTC', month: 'long', year: 'numeric' })
}

const plural = (n: number, uno: string, varios: string) => `${n} ${n === 1 ? uno : varios}`

export const GRUPOS: Record<GrupoBandeja, string> = {
  asistencia: 'Asistencia',
  expediente: 'Expediente',
  acciones:   'Acciones de personal',
  novedades:  'Novedades del mes',
}

/**
 * Cada fila de «Por atender»: su nombre, el listado al que lleva y la pista
 * que la acompaña (docs/diseno-inicio-talento-humano.md, 4.3).
 */
export const BANDEJAS: Record<ClaveBandeja, {
  etiqueta: (f: FilaBandeja) => string
  href: string
  pista?: (f: FilaBandeja) => string | null
}> = {
  permisos_por_confirmar: {
    etiqueta: () => 'Permisos por confirmar',
    href: ROUTES.SGTH.ASISTENCIA_PERMISOS,
    pista: (f) => {
      if (!f.vencen_hoy) return null
      return f.vencen_hoy === 1
        ? '1 llega hoy a las 72 horas y pasará a falta'
        : `${f.vencen_hoy} llegan hoy a las 72 horas y pasarán a falta`
    },
  },
  certificados_por_aprobar: {
    etiqueta: () => 'Certificados médicos por aprobar',
    href: ROUTES.SGTH.ASISTENCIA_PERMISOS,
    pista: (f) => (f.mas_antiguo ? `El más antiguo, del ${formatFechaMes(f.mas_antiguo)}` : null),
  },
  vacaciones_por_registrar: {
    etiqueta: () => 'Vacaciones por registrar',
    href: ROUTES.SGTH.ASISTENCIA_VACACIONES,
    pista: () => 'Autorizadas por el jefe',
  },
  licencias_por_aprobar: {
    etiqueta: () => 'Licencias por aprobar',
    href: ROUTES.SGTH.ASISTENCIA_LICENCIAS,
  },
  titulos_por_validar: {
    etiqueta: () => 'Títulos por validar',
    href: ROUTES.SGTH.FORMACION_POR_VALIDAR,
  },
  cargas_por_validar: {
    etiqueta: () => 'Cargas familiares por validar',
    href: ROUTES.SGTH.CARGAS_POR_VALIDAR,
  },
  documentos_por_validar: {
    etiqueta: () => 'Documentos por validar',
    href: ROUTES.SGTH.DOCUMENTOS_POR_VALIDAR,
    pista: (f) => (f.campana ? `Campaña abierta: ${f.campana}` : null),
  },
  solicitudes_de_accion: {
    etiqueta: () => 'Solicitudes de acción de personal',
    href: ROUTES.SGTH.ACCIONES_PERSONAL,
    pista: () => 'Por preparar',
  },
  acciones_por_suscribir: {
    etiqueta: () => 'Acciones por suscribir',
    href: ROUTES.SGTH.ACCIONES_PERSONAL,
    pista: (f) => (f.cesaciones_automaticas
      ? `${plural(f.cesaciones_automaticas, 'cesación', 'cesaciones')} por contrato vencido`
      : null),
  },
  acciones_por_registrar: {
    etiqueta: () => 'Acciones por registrar',
    href: ROUTES.SGTH.ACCIONES_PERSONAL,
  },
  acciones_por_notificar: {
    etiqueta: () => 'Acciones por notificar',
    href: ROUTES.SGTH.ACCIONES_PERSONAL,
  },
  novedades_por_entregar: {
    etiqueta: (f) => (f.periodo ? `Novedades de ${nombreDelPeriodo(f.periodo)} por entregar` : 'Novedades por entregar'),
    href: ROUTES.SGTH.NOMINA,
    pista: (f) => (f.total ? 'Financiero las espera' : null),
  },
}

/** Qué vence en cada plazo, en singular y en plural (para «9 contratos»). */
export const PLAZOS: Record<TipoPlazo, { uno: string; varios: string }> = {
  contrato:             { uno: 'Fin de contrato', varios: 'contratos terminan' },
  periodo_de_prueba:    { uno: 'Fin del período de prueba', varios: 'períodos de prueba terminan' },
  reintegro:            { uno: 'Reintegro tras una ausencia', varios: 'reintegros' },
  subrogacion:          { uno: 'Fin de la subrogación o el encargo', varios: 'subrogaciones o encargos terminan' },
  convenio_de_pasantia: { uno: 'Convenio de pasantía por vencer', varios: 'convenios de pasantía vencen' },
  sumario:              { uno: 'Plazo de un sumario', varios: 'plazos de sumarios' },
}

/** El listado al que lleva un plazo. */
export function hrefDelPlazo(plazo: Plazo): string {
  switch (plazo.tipo) {
    case 'subrogacion':          return ROUTES.SGTH.SUBROGACIONES
    case 'convenio_de_pasantia': return ROUTES.SGTH.PASANTIAS_CONVENIOS
    case 'sumario':              return ROUTES.SGTH.DISCIPLINARIO
    default:                     return plazo.servidor ? ROUTES.SGTH.EXPEDIENTE_SERVIDOR(plazo.servidor.id) : ROUTES.SGTH.EXPEDIENTE
  }
}

/** Lo que se sigue sin fecha propia, al final de los plazos. */
export const SEGUIMIENTO: Record<TipoSeguimiento, { etiqueta: (n: number) => string; href: string }> = {
  cedulas_por_caducar: {
    etiqueta: (n) => `${plural(n, 'cédula caduca', 'cédulas caducan')} en 60 días`,
    href: ROUTES.SGTH.CAMPANAS_DOCUMENTOS,
  },
  vacaciones_cerca_del_tope: {
    etiqueta: (n) => `${plural(n, 'servidor', 'servidores')} al 75 % del tope de vacaciones`,
    href: ROUTES.SGTH.ASISTENCIA_PERIODOS,
  },
  pasantias_por_cerrar: {
    etiqueta: (n) => `${plural(n, 'pasantía', 'pasantías')} por cerrar`,
    href: ROUTES.SGTH.PASANTIAS,
  },
}
