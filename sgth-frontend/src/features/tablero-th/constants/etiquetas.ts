import { ROUTES } from '@/config/routes'
import { formatFechaMes, hoyIso, sumarDias, sumarMeses } from '@/lib/fecha'
import type { ClaveBandeja, FilaBandeja, GrupoBandeja, Plazo, TipoPlazo, TipoSeguimiento } from '../services/inicioThService'

/** El nombre del mes de un período `AAAA-MM`: «noviembre de 2026». */
export function nombreDelPeriodo(periodo: string): string {
  return new Date(`${periodo}-01T00:00:00Z`).toLocaleDateString('es-EC', { timeZone: 'UTC', month: 'long', year: 'numeric' })
}

/** «10 de enero». */
function diaYMes(fecha: string): string {
  return new Date(`${fecha}T00:00:00Z`).toLocaleDateString('es-EC', { timeZone: 'UTC', day: 'numeric', month: 'long' })
}

/** Las filas que son un solo trámite: «Pendiente» dice más que un 1. */
export const BANDEJAS_DE_UNO: ClaveBandeja[] = ['calendario_por_confirmar', 'novedades_por_entregar']

const plural = (n: number, uno: string, varios: string) => `${n} ${n === 1 ? uno : varios}`

/** La ventana de «Próximos plazos» (`PlazosTh::DIAS`): los listados filtran con ella. */
const DIAS_DE_LOS_PLAZOS = 30

export const GRUPOS: Record<GrupoBandeja, string> = {
  asistencia: 'Asistencia',
  expediente: 'Expediente',
  acciones:   'Acciones de personal',
  novedades:  'Novedades del mes',
}

/**
 * A lo que falta hacer con las declaraciones del mes: las que no van en ningún
 * archivo, el archivo por subir o quién no la ha presentado.
 */
function hrefDeLasDeclaraciones({ periodo = '', desde, total, sin_presentar }: FilaBandeja): string {
  if (desde) {
    const hasta = sumarDias(sumarMeses(`${periodo}-01`, 1), -1)
    return ROUTES.SGTH.DECLARACIONES_JURAMENTADAS_EN({ estado: 'por_informar', desde, hasta })
  }
  if (total) return ROUTES.SGTH.DECLARACIONES_JURAMENTADAS_EN({ pestana: 'envios' })
  if (sin_presentar) return ROUTES.SGTH.DECLARACIONES_JURAMENTADAS_EN({ pestana: 'por-presentar', mes: periodo })
  return ROUTES.SGTH.DECLARACIONES_JURAMENTADAS
}

function pistaDeLasDeclaraciones({ limite = '', desde, total, sin_presentar }: FilaBandeja): string {
  return [
    `${hoyIso() > limite ? 'El plazo terminó el' : 'Hasta el'} ${diaYMes(limite)}`,
    total > 0 && !desde && 'falta subir el archivo o marcarlo como subido',
    sin_presentar && `${sin_presentar === 1 ? 'falta' : 'faltan'} ${sin_presentar} por presentar`,
  ].filter(Boolean).join(' · ')
}

/**
 * Cada fila de «Por atender»: su nombre, el listado al que lleva y la pista
 * que la acompaña (docs/diseno-inicio-talento-humano.md, 4.3).
 *
 * El listado abre con el filtro que enseña lo que la fila cuenta. Donde no
 * lleva filtro es porque ese ya es el estado con que abre: Permisos en
 * pendientes, Vacaciones en autorizadas, Licencias en pendientes, la bandeja
 * de acciones en borrador y las solicitudes del portal en pendientes.
 */
export const BANDEJAS: Record<ClaveBandeja, {
  etiqueta: (f: FilaBandeja) => string
  href: string | ((f: FilaBandeja) => string)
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
    href: ROUTES.SGTH.ASISTENCIA_CERTIFICADOS,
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
  calendario_por_confirmar: {
    etiqueta: (f) => `Calendario de feriados de ${f.anio} por confirmar`,
    // Abre en ese año: en diciembre, el siguiente.
    href: ROUTES.SGTH.ASISTENCIA_FERIADOS,
    pista: (f) => (f.total ? 'Compárelo con el cronograma oficial' : null),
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
  declaraciones_por_informar: {
    etiqueta: (f) => `Declaraciones${f.periodo ? ` de ${nombreDelPeriodo(f.periodo)}` : ''} por informar`,
    href: hrefDeLasDeclaraciones,
    pista: pistaDeLasDeclaraciones,
  },
  solicitudes_de_accion: {
    etiqueta: () => 'Solicitudes de acción de personal',
    href: ROUTES.SGTH.ACCIONES_PERSONAL_EN({ seccion: 'solicitudes' }),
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
    href: ROUTES.SGTH.ACCIONES_PERSONAL_EN({ estado: 'suscrita' }),
  },
  acciones_por_notificar: {
    etiqueta: () => 'Acciones por notificar',
    href: ROUTES.SGTH.ACCIONES_PERSONAL_EN({ estado: 'registrada' }),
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

/**
 * El listado de un tipo de plazo, filtrado para que enseñe lo que la fila
 * cuenta. Es a donde lleva la fila que junta varios del mismo día («3
 * contratos terminan»).
 */
export function hrefDelTipoDePlazo(tipo: TipoPlazo): string {
  switch (tipo) {
    case 'contrato':             return ROUTES.SGTH.EXPEDIENTE_EN_SITUACION('contrato_por_terminar')
    case 'periodo_de_prueba':    return ROUTES.SGTH.ACCIONES_PERSONAL_EN({ seccion: 'prueba' })
    case 'reintegro':            return ROUTES.SGTH.ACCIONES_PERSONAL_EN({ seccion: 'ausencias' })
    case 'subrogacion':          return ROUTES.SGTH.SUBROGACIONES_POR_TERMINAR(DIAS_DE_LOS_PLAZOS)
    case 'convenio_de_pasantia': return ROUTES.SGTH.PASANTIAS_CONVENIOS
    case 'sumario':              return ROUTES.SGTH.DISCIPLINARIO
  }
}

/**
 * A donde lleva un plazo solo: al expediente de la persona cuando la fila
 * la nombra y el plazo es de su vínculo; si no, al listado de su tipo.
 */
export function hrefDelPlazo(plazo: Plazo): string {
  const delVinculo = plazo.tipo === 'contrato' || plazo.tipo === 'periodo_de_prueba' || plazo.tipo === 'reintegro'

  return delVinculo && plazo.servidor
    ? ROUTES.SGTH.EXPEDIENTE_SERVIDOR(plazo.servidor.id)
    : hrefDelTipoDePlazo(plazo.tipo)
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
