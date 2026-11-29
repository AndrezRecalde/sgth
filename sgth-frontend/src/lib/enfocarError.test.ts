// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { enfocarPrimerError } from './enfocarError'

/*
| En un formulario largo con el pie fijo abajo, el campo obligatorio que falta
| puede quedar fuera de la parte visible: se pulsaba «Registrar en borrador» y
| la pantalla se quedaba igual, con el error puesto donde no se veía. Así no se
| distingue «falta un dato» de «el botón no funciona» (hallazgo N12).
*/

/** El siguiente fotograma, que es cuando el ayudante mira el DOM. */
const siguienteFotograma = () => new Promise((listo) => requestAnimationFrame(() => listo(null)))

function formularioCon(html: string): HTMLFormElement {
  document.body.innerHTML = `<form>${html}</form>`

  return document.querySelector('form')!
}

describe('enfocarPrimerError', () => {
  it('lleva el foco al primer campo marcado como inválido', async () => {
    const form = formularioCon(`
      <input id="uno" />
      <input id="dos" aria-invalid="true" />
      <input id="tres" aria-invalid="true" />
    `)

    enfocarPrimerError(form)
    await siguienteFotograma()

    expect(document.activeElement?.id).toBe('dos')
  })

  it('no toca el foco si no hay ningún campo inválido', async () => {
    const form = formularioCon('<input id="uno" /><input id="dos" />')
    document.querySelector<HTMLInputElement>('#uno')!.focus()

    enfocarPrimerError(form)
    await siguienteFotograma()

    expect(document.activeElement?.id).toBe('uno')
  })

  it('se queda dentro del contenedor que recibe', async () => {
    document.body.innerHTML = `
      <input id="fuera" aria-invalid="true" />
      <form><input id="dentro" aria-invalid="true" /></form>
    `
    const form = document.querySelector('form')!

    enfocarPrimerError(form)
    await siguienteFotograma()

    expect(document.activeElement?.id).toBe('dentro')
  })

  it('sin contenedor busca en toda la página, y sin nada que enfocar no falla', async () => {
    document.body.innerHTML = '<input id="solo" />'

    expect(() => enfocarPrimerError(null)).not.toThrow()
    await siguienteFotograma()
  })
})
