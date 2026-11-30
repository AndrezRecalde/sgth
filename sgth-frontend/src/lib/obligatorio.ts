import { z } from 'zod/v4'

/*
| ¿Este campo es obligatorio, ahora? Lo decide el esquema, no quien escribe la
| pantalla (observación O1 de la prueba de Acciones de Personal).
|
| El asterisco se ponía a mano, campo por campo, y la cobertura salió desigual:
| en «Aprobar y registrar el vínculo» el número de contrato y la remuneración
| eran obligatorios —su propio esquema lo dice— y no lo llevaban; en «Cómo se
| notifica», «Qué pasó» tampoco, mientras los tres campos de debajo sí.
|
| Se pregunta en dos capas:
|
|  1. El campo por sí solo, con su esquema en la forma: `z.string().min(1)`,
|     `z.number()`. No depende de nada más.
|  2. El esquema entero, con los valores de ahora y el campo vaciado. Las
|     obligaciones que dependen de otro campo —el plazo del ocasional, el
|     documento del despido, la razón de una negativa— viven en un
|     `superRefine`, y la única forma de leerlas sin repetirlas es preguntarle.
|
| Un campo es obligatorio si el esquema lo rechaza vacío **de las tres formas**
| en que un input queda vacío: `undefined`, `null` y `''`. Basta que acepte una
| para que no lo sea: `z.string()` sin `min` acepta `''`, y un `TextInput`
| borrado deja justo eso.
|
| Un tropiezo de zod que hay que sortear: si otro campo tiene ahora un error
| de **tipo** —el `servidor_id` que todavía no se eligió, una fecha sin
| tocar—, el `superRefine` no corre, y la segunda capa no vería nada. Así, en
| el inicio del período la credencial del CNE no se marcaba hasta elegir la
| autoridad. Por eso, antes de preguntar, los campos con error de tipo se
| rellenan con un valor cualquiera que lo pase (`sinErroresDeTipo()`): se
| pregunta «con lo demás lleno, ¿hace falta este?». Los errores que no son de
| tipo —un `min`, una fecha futura— no frenan el refinamiento y se dejan.
*/

const VACIOS = [undefined, null, ''] as const

type Valores = Record<string, unknown>

/** El esquema de un campo dentro de la forma, siguiendo la ruta con puntos. */
function esquemaDelCampo(esquema: z.core.$ZodType, ruta: string[]): z.core.$ZodType | undefined {
  let actual: z.core.$ZodType | undefined = esquema

  for (const parte of ruta) {
    if (!(actual instanceof z.ZodObject)) return undefined
    actual = Object.hasOwn(actual.shape, parte) ? actual.shape[parte] : undefined
  }

  return actual
}

/** Los valores con un campo cambiado, sin tocar el original. */
function conValor(valores: Valores, ruta: string[], valor: unknown): Valores {
  const [cabeza, ...resto] = ruta
  if (resto.length === 0) return { ...valores, [cabeza]: valor }

  const dentro = valores[cabeza]
  const objeto: Valores = dentro && typeof dentro === 'object' ? { ...dentro } : {}

  return { ...valores, [cabeza]: conValor(objeto, resto, valor) }
}

/** Los errores que detienen a zod antes del `superRefine`. */
const DE_TIPO = new Set(['invalid_type', 'invalid_value', 'invalid_union'])

const CANDIDATOS: unknown[] = ['x', 1, true, false, '2000-01-01', [], {}]

/** Un valor que el esquema del campo acepte sin error de tipo. */
function relleno(campo: z.core.$ZodType): { valor: unknown } | undefined {
  const candidatos = campo instanceof z.ZodEnum ? [...campo.options, ...CANDIDATOS] : CANDIDATOS

  for (const valor of candidatos) {
    const resultado = z.safeParse(campo, valor)
    if (resultado.success || resultado.error.issues.every((i) => !DE_TIPO.has(i.code))) return { valor }
  }

  return undefined
}

/** Los valores, con cada campo que tiene un error de tipo rellenado. */
function sinErroresDeTipo(esquema: z.core.$ZodType, valores: Valores): Valores {
  const resultado = z.safeParse(esquema, valores)
  if (resultado.success) return valores

  let reparados = valores
  for (const issue of resultado.error.issues) {
    if (!DE_TIPO.has(issue.code)) continue

    const ruta = issue.path.map(String)
    const campo = esquemaDelCampo(esquema, ruta)
    const valido = campo && relleno(campo)
    if (valido) reparados = conValor(reparados, ruta, valido.valor)
  }

  return reparados
}

export function esObligatorio(esquema: z.core.$ZodType, valores: Valores, campo: string): boolean {
  const ruta = campo.split('.')

  const propio = esquemaDelCampo(esquema, ruta)
  if (propio && VACIOS.every((vacio) => !z.safeParse(propio, vacio).success)) return true

  const base = sinErroresDeTipo(esquema, valores)

  return VACIOS.every((vacio) => {
    const resultado = z.safeParse(esquema, conValor(base, ruta, vacio))

    return !resultado.success && resultado.error.issues.some((i) => i.path.join('.') === campo)
  })
}
