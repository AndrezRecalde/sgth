import { z } from 'zod/v4'

/*
| Los mensajes de Zod en español, para las reglas que no traen el suyo.
|
| Una regla sin texto propio mostraba el de Zod, en inglés: «Too big: expected
| string to have <=1000 characters» bajo la explicación de una acción de
| personal (hallazgo T10 de la tercera prueba de Acciones de Personal).
|
| Lo que se usa a diario —el tope y el mínimo de un texto o de un número, el
| campo vacío y el entero— sale con la redacción de los esquemas: «Máximo 1000
| caracteres», «Requerido», «No puede ser negativo». El resto lo dice el
| idioma español de Zod, que es correcto pero técnico («Entrada inválida: se
| esperaba…»).
|
| Una regla con su propio texto lo conserva: este mapa solo cubre las que no
| lo tienen.
*/

const campoVacio = (valor: unknown) =>
  valor === undefined || valor === null || valor === '' || Number.isNaN(valor)

export const mensajeEnEspanol: z.core.$ZodErrorMap = (issue) => {
  if (issue.code === 'invalid_type') {
    if (campoVacio(issue.input)) return 'Requerido'
    if (issue.expected === 'int') return 'Sin decimales'
    return undefined
  }

  if (issue.code === 'too_big' && (issue.origin === 'string' || issue.origin === 'number')) {
    const tope = issue.maximum.toString()
    if (issue.origin === 'string') {
      return issue.exact ? `Debe tener ${tope} caracteres` : `Máximo ${tope} caracteres`
    }
    return issue.inclusive ? `Máximo ${tope}` : `Menor que ${tope}`
  }

  if (issue.code === 'too_small' && (issue.origin === 'string' || issue.origin === 'number')) {
    const minimo = issue.minimum.toString()
    if (issue.origin === 'string') {
      if (issue.exact) return `Debe tener ${minimo} caracteres`
      return minimo === '1' ? 'Requerido' : `Mínimo ${minimo} caracteres`
    }
    if (minimo === '0') return issue.inclusive ? 'No puede ser negativo' : 'Debe ser mayor que cero'
    return issue.inclusive ? `Mínimo ${minimo}` : `Mayor que ${minimo}`
  }

  return undefined
}

/** Se llama una vez, al arrancar la aplicación y cada archivo de pruebas. */
export function zodEnEspanol(): void {
  z.config({ ...z.locales.es(), customError: mensajeEnEspanol })
}
