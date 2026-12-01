/**
 * El número que escribió alguien en un `NumberInput` de Mantine, o `undefined`
 * si el campo quedó vacío o no dice un número.
 *
 * Mantine no siempre entrega un número: mientras el valor termina en cero
 * después del punto o en el punto mismo («1850.40», «1850.0», «1850.») lo
 * entrega como texto, para no borrarle a quien escribe el cero o el punto que
 * acaba de teclear. El patrón `typeof v === 'number' ? v : undefined` tiraba ese
 * texto, y «1850.40» se guardaba vacío: el acta de finiquito no se registraba
 * con un valor pagado de 1850.40 (hallazgo T6 de la tercera prueba de Acciones
 * de Personal). Lo mismo pasaba en otros treinta campos, con 0, 1 o `NaN` en
 * vez del vacío.
 *
 * Convertirlo al escribir no le borra nada en pantalla: el campo solo se
 * reescribe cuando cambia el número, y «1850.0» vale lo mismo que «1850».
 *
 * Donde el campo vacío vale otra cosa, se dice con `??`:
 * `field.onChange(numeroDe(v) ?? 0)`.
 */
export function numeroDe(v: number | string | null | undefined): number | undefined {
  if (typeof v === 'number') return Number.isFinite(v) ? v : undefined
  if (v == null || v.trim() === '') return undefined

  const n = Number(v)

  return Number.isFinite(n) ? n : undefined
}
