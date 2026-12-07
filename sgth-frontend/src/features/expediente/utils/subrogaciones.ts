import type { SemanticTone } from '@/config/design.tokens'
import type {
  EstadoSubrogacion, MotivoSubrogacion, PuestoConRelaciones, ServidorBusqueda, TipoAusenciaTitular,
  TipoSubrogacion,
} from '@/types/api'
import { hoyIso } from '@/lib/fecha'
import { esLosep } from './nombramiento'

/*
| Las etiquetas y los tonos del módulo, en un solo sitio.
|
| Estaban escritas tres veces: `TIPO_OPTIONS`/`MOTIVO_OPTIONS` dentro del modal,
| `TIPO_LABELS`/`MOTIVO_LABELS` dentro del archivo de columnas, y una tercera
| lista en línea en el filtro de la vista. Tres copias del mismo enum del
| backend, que es donde nace la verdad.
*/

export const TIPO_LABELS: Record<TipoSubrogacion, string> = {
  subrogacion: 'Subrogación',
  encargo:     'Encargo',
}

export const MOTIVO_LABELS: Record<MotivoSubrogacion, string> = {
  vacaciones:         'Vacaciones',
  comision_servicios: 'Comisión de Servicios',
  enfermedad:         'Enfermedad',
  licencia:           'Licencia',
  encargo_vacante:    'Encargo por Vacante',
  otro:               'Otro',
}

/** De qué ausencia del titular sale la subrogación (fase 5.2). */
export const AUSENCIA_LABELS: Record<TipoAusenciaTitular, string> = {
  vacacion:        'Vacaciones',
  licencia:        'Licencia con remuneración',
  reposo:          'Reposo médico',
  accion_personal: 'Comisión o licencia por acción de personal',
  otra:            'Otra ausencia, con su resolución',
}

export const ESTADO_LABELS: Record<EstadoSubrogacion, string> = {
  pendiente:  'Pendiente',
  activa:     'Activa',
  finalizada: 'Finalizada',
  cancelada:  'Cancelada',
}

/**
 * El tono sale de lo que el estado significa en el flujo, no de un color
 * elegido por pantalla (regla 06).
 *
 * `pendiente` espera algo de alguien —que su Acción de Personal se registre—,
 * `activa` es lo que terminó bien y surte efecto, `finalizada` ya no cuenta y
 * `cancelada` terminó mal.
 */
export const TONO_SUBROGACION: Record<EstadoSubrogacion, SemanticTone> = {
  pendiente:  'warning',
  activa:     'success',
  finalizada: 'neutral',
  cancelada:  'danger',
}

/** Para un `Select`: el mismo orden en el que los declara el backend. */
export const TIPO_OPTIONS = Object.entries(TIPO_LABELS)
  .map(([value, label]) => ({ value, label }))

/**
 * «la subrogación» o «el encargo»: los avisos, títulos y confirmaciones nombran
 * la figura de la fila. Decían «subrogación» también de un encargo. Con
 * `alEmpezar`, para abrir una frase: «La subrogación…», «El encargo…».
 */
export function laFigura(tipo: TipoSubrogacion, { alEmpezar = false } = {}): string {
  if (tipo === 'encargo') return alEmpezar ? 'El encargo' : 'el encargo'

  return alEmpezar ? 'La subrogación' : 'la subrogación'
}

/**
 * «Apellido Nombre», o `null` si no hay persona —el titular de un encargo—.
 * Estaba escrito dos veces, en las columnas y en el cajón de detalle.
 */
export function nombreDe(s?: { nombre?: string | null; apellido?: string | null } | null): string | null {
  if (!s) return null

  return [s.apellido, s.nombre].filter(Boolean).join(' ') || null
}

/**
 * Si el puesto es una dignidad de elección popular —la Prefectura o la
 * Viceprefectura—, que no se subroga ni se encarga desde este módulo. La misma
 * regla que `Puesto::esDignidadDeEleccionPopular` en el backend: el rol del
 * puesto, y si no lo tiene, el de su grado.
 */
export function esDignidad(puesto?: PuestoConRelaciones | null): boolean {
  return puesto?.rol_puesto === 'dignatario' || puesto?.grupo_ocupacional?.rol_puesto === 'dignatario'
}

/**
 * ¿Empieza después de hoy? Entonces no se finaliza: se cancela, como dice el
 * backend. La fecha llega como `2026-11-15T05:00:00Z` —medianoche de Ecuador—,
 * y su día es el de los diez primeros caracteres; hoy, el de la hora local.
 */
export function todaviaNoEmpieza(fechaInicio: string, hoy: string = hoyIso()): boolean {
  return fechaInicio.slice(0, 10) > hoy
}

/**
 * Si el puesto es del nivel jerárquico superior, el único que se subroga
 * (LOSEP, Art. 126; fase 5.2). La misma regla que `Puesto::
 * esNivelJerarquicoSuperior` en el backend: el grado empieza por «NJS».
 *
 * El motivo ya no se elige: en la subrogación sale de la ausencia del titular,
 * y en el encargo es la vacante. Elegirlo a mano dejaba subrogar «por
 * vacaciones» a un titular que no las tenía.
 */
export function esNivelJerarquicoSuperior(puesto?: PuestoConRelaciones | null): boolean {
  return (puesto?.grupo_ocupacional?.grado_codigo ?? '').toUpperCase().startsWith('NJS')
}

/**
 * Por qué el puesto no se encarga, o `null` si se puede: el encargo es de una
 * jefatura vacante del régimen LOSEP (LOSEP, Art. 127; hallazgo T1 de la
 * tercera prueba). La misma regla que `SubrogacionService::exigirJefaturaLosep`.
 */
export function porQueNoSeEncarga(
  puesto?: PuestoConRelaciones | null,
): 'regimen' | 'jefatura' | null {
  if (!puesto) return null
  if (puesto.regimen_laboral && puesto.regimen_laboral !== 'losep') return 'regimen'

  return puesto.es_jefe ? null : 'jefatura'
}

/**
 * Por qué la persona no puede subrogar ni quedar encargada, o `null` si puede:
 * tiene que ser un servidor en funciones del régimen LOSEP (hallazgo T1). La
 * misma regla que `SubrogacionService::exigirVinculoLosep`.
 *
 * El buscador manda el vínculo solo a Talento Humano: si no llegó, no se avisa
 * y decide el backend.
 */
export function porQueNoCubre(
  servidor?: ServidorBusqueda | null,
): 'sin_vinculo' | 'regimen' | null {
  if (!servidor || servidor.contrato_vigente === undefined) return null
  if (servidor.contrato_vigente === null) return 'sin_vinculo'

  return esLosep(servidor.contrato_vigente.tipo_nombramiento) ? null : 'regimen'
}
