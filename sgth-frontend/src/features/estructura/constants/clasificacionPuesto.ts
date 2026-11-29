/**
 * Cómo se clasifica un puesto: su régimen, su rol y su complejidad. Espejan
 * `RolPuesto` y `NivelComplejidadPuesto` del backend.
 *
 * Estaban escritos dentro del formulario, y la misma complejidad salía como
 * «Nivel Bajo» en el formulario, «Bajo» en la tabla de grupos y «Complejidad
 * baja» en el perfil del puesto. Aquí se escriben una vez, con mayúscula solo
 * al principio, como el resto de la aplicación.
 */

/**
 * Espeja `TipoPuesto` del backend (docs/diseno-manual-de-puestos.md, P9). El de
 * plantilla es el del distributivo: tiene plazas, se concursa y cuenta en las
 * vacantes. El de contrato sostiene a los ocasionales y a los de servicios
 * profesionales: no tiene plazas ni es jefatura.
 */
export type TipoPuesto = 'plantilla' | 'contrato'

export const TIPOS_PUESTO: { value: TipoPuesto; label: string }[] = [
  { value: 'plantilla', label: 'De plantilla' },
  { value: 'contrato',  label: 'De contrato' },
]

/** Las modalidades que no ocupan plaza y van en un puesto de contrato [TH D11, D12]. */
const MODALIDADES_DE_CONTRATO = ['servicios_ocasionales', 'servicios_profesionales']

/**
 * El tipo de puesto que admite una modalidad. Espeja
 * `TipoNombramiento::admitePuesto()`: el ocasional y el profesional, en uno de
 * contrato; el resto, en uno de plantilla. El reemplazo de un ausente entra al
 * puesto del titular [TH D13], así que admite los dos y no se filtra (`null`).
 * Sin modalidad, tampoco.
 */
export function tipoDePuestoPara(modalidad?: string | null, esReemplazo = false): TipoPuesto | null {
  if (!modalidad) return null
  if (MODALIDADES_DE_CONTRATO.includes(modalidad)) return esReemplazo ? null : 'contrato'
  return 'plantilla'
}

/**
 * Por qué el puesto elegido no sirve, si no sirve. El selector lo deja a la
 * vista —un puesto que desaparece de la lista se lee como un número—, y el
 * campo lo dice antes de que lo rechace el backend.
 */
export function avisoDelTipoDePuesto(tipoDelPuesto?: TipoPuesto | null, admitido?: TipoPuesto | null): string | undefined {
  if (!tipoDelPuesto || !admitido || tipoDelPuesto === admitido) return undefined

  return admitido === 'contrato'
    ? 'Es un puesto de plantilla; aquí corresponde uno de contrato.'
    : 'Es un puesto de contrato; aquí corresponde uno de plantilla.'
}

/**
 * ¿Es una dignidad de elección popular —la Prefectura, la Viceprefectura—?
 *
 * Se reconoce por el rol del puesto o, si no lo tiene, por el de su grado:
 * `GrupoOcupacionalSeeder` marca NJS-10 y NJS-7, y es ahí donde el dato existe
 * seguro. Es el mismo criterio con que `AutoridadElectaService::dignidades()`
 * las busca para el formulario que sí les corresponde.
 *
 * A una dignidad no se llega por acción de personal: su período empieza con la
 * credencial del CNE o con la resolución del Consejo, y eso se registra en
 * «Autoridades electas». El selector la ofrecía igual, dejaba llenar el
 * formulario entero y el rechazo llegaba al enviar (hallazgo N3).
 */
export function esDignidad(puesto?: {
  rol_puesto?: string | null
  grupo_ocupacional?: { rol_puesto?: string | null } | null
} | null): boolean {
  return puesto?.rol_puesto === 'dignatario'
    || puesto?.grupo_ocupacional?.rol_puesto === 'dignatario'
}

/** Lo que el selector avisa cuando solo muestra los puestos de contrato. */
export const SOLO_PUESTOS_DE_CONTRATO = 'Solo los de contrato: los ocasionales y los profesionales no ocupan plaza.'

export type RegimenPuesto = 'losep' | 'codigo_trabajo'

/**
 * El régimen de puesto que admite una modalidad. Espeja
 * `TipoNombramiento::regimenDePuesto()`: el obrero va en el catálogo de
 * obreros y en ninguno más; el resto —el ocasional y el profesional incluidos,
 * que son de contrato pero no de obrero— en uno de la LOSEP.
 *
 * El reemplazo entra al puesto del titular ausente [TH D13], sea del régimen
 * que sea, así que no se filtra (`null`). Sin modalidad, tampoco.
 */
export function regimenDePuestoPara(modalidad?: string | null, esReemplazo = false): RegimenPuesto | null {
  if (!modalidad || esReemplazo) return null

  return modalidad === 'codigo_trabajo' ? 'codigo_trabajo' : 'losep'
}

/**
 * Por qué el puesto elegido no sirve por su régimen. Como con el tipo, el
 * selector lo deja a la vista en vez de hacerlo desaparecer: un puesto que se
 * esfuma de la lista se lee como un número.
 */
export function avisoDelRegimenDePuesto(
  regimenDelPuesto?: RegimenPuesto | null,
  admitido?: RegimenPuesto | null,
): string | undefined {
  if (!regimenDelPuesto || !admitido || regimenDelPuesto === admitido) return undefined

  return admitido === 'codigo_trabajo'
    ? 'Es un puesto de la LOSEP; aquí corresponde uno del catálogo de obreros.'
    : 'Es un puesto del catálogo de obreros; aquí corresponde uno de la LOSEP.'
}

/** Lo que el selector avisa cuando solo muestra los puestos de obreros. */
export const SOLO_PUESTOS_DE_OBREROS = 'Solo los del catálogo de obreros: un puesto de la LOSEP no se ocupa con un contrato de trabajo.'

export const REGIMENES_PUESTO: { value: RegimenPuesto; label: string }[] = [
  { value: 'losep',          label: 'LOSEP' },
  { value: 'codigo_trabajo', label: 'Código del Trabajo' },
]

export type RolPuesto =
  | 'dignatario' | 'direccion_unidad' | 'ejecucion_coordinacion' | 'ejecucion_supervision'
  | 'ejecucion_procesos' | 'ejecucion_procesos_apoyo' | 'administrativo' | 'codigo_trabajo'

/**
 * Del más alto al más bajo, como el Manual de Puestos. «Dirección de unidad» y
 * «Ejecución y supervisión» entraron con D3 (docs/diseno-manual-de-puestos.md,
 * P2), y el de apoyo se llama como en el manual. «Dignatario» sigue siendo el
 * de las autoridades electas.
 */
export const ROLES_PUESTO: { value: RolPuesto; label: string }[] = [
  { value: 'dignatario',               label: 'Dignatario' },
  { value: 'direccion_unidad',         label: 'Dirección de unidad organizacional' },
  { value: 'ejecucion_coordinacion',   label: 'Ejecución y coordinación de procesos' },
  { value: 'ejecucion_supervision',    label: 'Ejecución y supervisión de procesos' },
  { value: 'ejecucion_procesos',       label: 'Ejecución de procesos' },
  { value: 'ejecucion_procesos_apoyo', label: 'Ejecución de procesos de apoyo y tecnológico' },
  { value: 'administrativo',           label: 'Administrativo' },
  { value: 'codigo_trabajo',           label: 'Código del Trabajo' },
]

/**
 * Los roles que caben en un régimen. El de «Código del Trabajo» es el de los
 * obreros y solo va con ese régimen; ese régimen no lleva un rol de la LOSEP
 * (lo exige el backend, `CoherenciaDelPuesto`).
 */
export function rolesDelRegimen(regimen: RegimenPuesto) {
  return ROLES_PUESTO.filter((r) => (r.value === 'codigo_trabajo') === (regimen === 'codigo_trabajo'))
}

/**
 * El rol que sugiere un grupo ocupacional, si cabe en el régimen del puesto.
 * Cada grupo trae el que más usa el manual en su grado (D3).
 */
export function rolSugeridoDelGrupo(rolDelGrupo: string | null | undefined, regimen: RegimenPuesto): RolPuesto | null {
  return rolesDelRegimen(regimen).find((r) => r.value === rolDelGrupo)?.value ?? null
}

export type ComplejidadPuesto = 'bajo' | 'medio' | 'alto'

/** «Complejidad alta», no «alto»: el valor guardado concuerda con «nivel». */
export const COMPLEJIDADES: { value: ComplejidadPuesto; label: string }[] = [
  { value: 'bajo',  label: 'Baja' },
  { value: 'medio', label: 'Media' },
  { value: 'alto',  label: 'Alta' },
]

export function etiquetaComplejidad(complejidad: string): string {
  return COMPLEJIDADES.find((c) => c.value === complejidad)?.label ?? complejidad
}
