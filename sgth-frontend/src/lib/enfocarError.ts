/**
 * Llevar la vista al primer campo con error cuando el envío no pasa.
 *
 * En un formulario largo, con el pie fijo abajo, el usuario pulsa «Registrar
 * en borrador» y la pantalla se queda igual: el error está puesto, en rojo,
 * pero fuera de la parte visible. Ni aviso, ni desplazamiento, ni nada que
 * distinga «falta un dato» de «el botón no funciona» (hallazgo N12).
 *
 * Se busca por `aria-invalid`, que es lo que Mantine pone en el control
 * cuando lleva `error`, y no por el nombre del campo: muchos van dentro de un
 * `Controller` que no propaga el `name` al input de dentro.
 *
 * El foco se pide en el siguiente fotograma porque el atributo lo escribe
 * React al repintar, y en el instante del `submit` todavía no está.
 */
export function enfocarPrimerError(contenedor?: HTMLElement | null): void {
  const raiz: ParentNode = contenedor ?? document

  requestAnimationFrame(() => {
    const campo = raiz.querySelector<HTMLElement>('[aria-invalid="true"]')

    if (!campo) return

    // El desplazamiento va primero, pero el foco es lo que no se puede
    // perder: si `scrollIntoView` no existe —jsdom no lo implementa— o falla,
    // el campo se enfoca igual y el navegador lo trae a la vista por su
    // cuenta.
    try {
      campo.scrollIntoView?.({ block: 'center', behavior: 'smooth' })
      // Con el desplazamiento suave hecho, `preventScroll` evita el segundo
      // salto, seco, que haría el foco.
      campo.focus({ preventScroll: true })
    } catch {
      campo.focus()
    }
  })
}
