import type { ClaseAccionPersonal, EstadoAccionPersonal } from '@/types/api'
import type { SemanticTone } from '@/config/design.tokens'
import { plural } from '@/lib/plural'

export const ESTADO_LABELS: Record<EstadoAccionPersonal, string> = {
  borrador: 'Borrador',
  suscrita: 'Suscrita',
  registrada: 'Registrada',
  notificada: 'Notificada',
  anulada: 'Anulada',
}

const ESTADO_EN_PLURAL: Record<EstadoAccionPersonal, string> = {
  borrador: 'borradores',
  suscrita: 'suscritas',
  registrada: 'registradas',
  notificada: 'notificadas',
  anulada: 'anuladas',
}

/**
 * «1 borrador», «3 borradores». Los actos de un lote decían «3 borrador» y
 * «2 registrada» (revisión de diseño de Acciones de Personal, 2026-12-02).
 */
export function cuentaPorEstado(estado: EstadoAccionPersonal, n: number): string {
  return plural(n, ESTADO_LABELS[estado].toLowerCase(), ESTADO_EN_PLURAL[estado])
}

export const TONO_ACCION: Record<EstadoAccionPersonal, SemanticTone> = {
  borrador: 'neutral',
  suscrita: 'warning',
  registrada: 'success',
  notificada: 'success',
  anulada: 'danger',
}

/**
 * Una acción «en trámite» —el reintegro, el nombramiento definitivo, el inicio
 * del período que todavía no se registra— espera que alguien la suscriba o la
 * registre: `warning`, como la suscrita. Salía `info` en Ausencias y en
 * Períodos de prueba y `warning` en Autoridades, en la misma pantalla
 * (revisión de diseño de Acciones de Personal, 2026-12-02).
 */
export const TONO_EN_TRAMITE: SemanticTone = 'warning'

/**
 * Lo que dice la notificación de un cambio de estado (regla 08: el título dice
 * qué pasó).
 *
 * Decía siempre «Acción actualizada · La acción de personal avanzó de
 * estado», también al anular: quien acababa de anular un acto leía que había
 * avanzado (revisión de diseño de Acciones de Personal, 2026-12-02).
 *
 * El registro del contrato, el acto de autoridad y los documentos del Código
 * del Trabajo no son una «acción de personal» (hallazgo T12): para ellos el
 * título habla del acto.
 */
const PARTICIPIO: Record<EstadoAccionPersonal, { accion: string; acto: string }> = {
  borrador: { accion: 'devuelta a borrador', acto: 'devuelto a borrador' },
  suscrita: { accion: 'suscrita', acto: 'suscrito' },
  registrada: { accion: 'registrada', acto: 'registrado' },
  notificada: { accion: 'notificada', acto: 'notificado' },
  anulada: { accion: 'anulada', acto: 'anulado' },
}

const VERBO: Record<EstadoAccionPersonal, string> = {
  borrador: 'devolver a borrador',
  suscrita: 'suscribir',
  registrada: 'registrar',
  notificada: 'notificar',
  anulada: 'anular',
}

export function avisoDelCambioDeEstado(
  estado: EstadoAccionPersonal,
  m?: { instrumento?: string | null; codigo_registro?: string | null } | null,
): { titulo: string; mensaje: string } {
  const esAccion = !m?.instrumento || m.instrumento === 'accion_personal'
  const titulo = esAccion ? `Acción ${PARTICIPIO[estado].accion}` : `Acto ${PARTICIPIO[estado].acto}`
  const codigo = m?.codigo_registro

  const mensaje: Record<EstadoAccionPersonal, string> = {
    borrador: 'Vuelve a poder corregirse.',
    suscrita: 'Ahora espera su registro.',
    registrada: codigo ? `Lleva el número ${codigo} y ya consta en el expediente.` : 'Ya consta en el expediente.',
    notificada: 'El servidor quedó notificado.',
    anulada: codigo ? `${codigo} deja de surtir efecto.` : 'No llegó a registrarse: no deja documento.',
  }

  return { titulo, mensaje: mensaje[estado] }
}

/** El título del fallo dice qué no se pudo hacer: «No se pudo anular…». */
export function tituloDelFalloDeEstado(estado: EstadoAccionPersonal): string {
  return `No se pudo ${VERBO[estado]} la acción de personal`
}

/** La transición viaja con el estado como texto; esto lo reconoce. */
export function esEstadoAccion(estado: string): estado is EstadoAccionPersonal {
  return Object.hasOwn(ESTADO_LABELS, estado)
}

// `TRANSICIONES` vivía aquí como copia del grafo del backend. Desde la fase
// 1.3 cada acción trae `transiciones_permitidas`, que además descuenta los
// permisos de quien mira y la regla de no tramitar lo propio.

/**
 * ¿Este movimiento tiene documento que descargar?
 *
 * Tres condiciones, y la tercera es la que faltaba: la acción tiene que producir
 * documento —lo responde el backend en `tiene_documento_imprimible`; la bitácora
 * del expediente no lo produce—, el acto tiene que estar registrado o
 * notificado, y tiene que **llevar correlativo**.
 *
 * Sin la tercera, las constancias del expediente ofrecían el botón: nacían
 * directamente en 'registrada' —la finalización anticipada de una subrogación,
 * su cancelación— con el `tipo_movimiento` de la acción de verdad, y el botón
 * emitía un documento oficial con los firmantes en blanco. Desde la fase 1.2
 * esas constancias viven en la bitácora del vínculo, pero la condición sigue
 * siendo la que mide lo que importa: que el acto pasó por el flujo.
 *
 * El correlativo AP-AAAA-NNNN lo estampa el backend al registrar y nadie más, y
 * es el identificador que el documento imprime: sin él no hay documento que
 * identificar. Espeja el guard de `AccionPersonalPdfService::generarContent()`.
 */
export function puedeDescargarPdf(movimiento: {
  estado?: EstadoAccionPersonal | null
  tiene_documento_imprimible?: boolean
  codigo_registro?: string | null
}): boolean {
  const { estado, tiene_documento_imprimible: conDocumento, codigo_registro: correlativo } = movimiento

  if (!conDocumento) return false
  if (!correlativo) return false

  // 'anulada' entró el 2026-09-29: un acto que existió y se anuló sigue
  // teniendo documento, con su sello. Negárselo dejaba a Talento Humano con un
  // correlativo emitido —muy probablemente ya impreso y entregado— y ninguna
  // forma de sacar la versión que lo desmiente. El correlativo, que se exige
  // arriba, es lo que separa lo anulado que llegó a registrarse de lo anulado
  // en borrador, que nunca fue nada.
  return estado === 'registrada' || estado === 'notificada' || estado === 'anulada'
}

/**
 * Un ingreso que pasa a registrada materializa el contrato, así que ahí se
 * completan los datos del vínculo (número, remuneración, resolución). La
 * restitución también crea el vínculo (fase 2.6): llega con los datos del
 * nombramiento que tenía, y aquí se revisan.
 */
export function requiereCompletarVinculo(
  estado?: EstadoAccionPersonal | null,
  clase?: ClaseAccionPersonal | null,
): boolean {
  return estado === 'suscrita' && (clase === 'ingreso' || clase === 'restitucion')
}
