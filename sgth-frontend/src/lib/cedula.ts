/**
 * El décimo dígito de una cédula sale de los nueve anteriores (módulo 10): un
 * número mal tecleado casi siempre deja de coincidir.
 */
function digitoVerificador(cedula: string): number {
  const suma = [...cedula.slice(0, 9)].reduce((total, caracter, i) => {
    const valor = Number(caracter) * (i % 2 === 0 ? 2 : 1)

    return total + (valor > 9 ? valor - 9 : valor)
  }, 0)

  return (10 - (suma % 10)) % 10
}

/**
 * ¿La cédula está completa, pero su último dígito no corresponde a los demás?
 *
 * Solo sirve para avisar, nunca para rechazar: es un indicio de que se tecleó
 * mal, no una prueba. Con menos de diez dígitos no opina, porque de eso ya se
 * encarga el esquema del formulario.
 */
export function cedulaPareceMalEscrita(cedula: string | null | undefined): boolean {
  if (!cedula || !/^\d{10}$/.test(cedula)) return false

  return digitoVerificador(cedula) !== Number(cedula[9])
}
