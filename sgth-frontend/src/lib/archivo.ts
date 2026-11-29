/**
 * Entregar al navegador un archivo que llegó como `Blob` desde el backend.
 *
 * Había una copia de estas líneas en cada pantalla que descargaba algo, y
 * algunas revocaban la URL en el acto: en Firefox eso cancela la descarga.
 */

/**
 * El nombre que el backend le puso al archivo, leído de su `Content-Disposition`.
 *
 * Lo construye quien sabe qué documento es: distingue la constancia de una
 * autoridad electa de la acción de personal —que a una autoridad no se le
 * emite— y de la hoja de registro interno del obrero, y marca lo anulado con
 * un sufijo para que no se confunda en la carpeta de quien descarga los dos.
 * Inventar el nombre en la pantalla perdía todo eso.
 *
 * Devuelve `undefined` si la cabecera no viaja, y entonces quien llama pone su
 * respaldo. Hoy viaja: Next hace proxy de `/api/v1`, así que el navegador lo
 * ve como mismo origen. Servido el API desde otro origen haría falta que el
 * backend la declare en `exposed_headers` del CORS, que ya lo hace.
 */
export function nombreDelArchivo(cabecera?: string | null): string | undefined {
  if (!cabecera) return undefined

  // RFC 5987, para cuando el nombre lleve acentos.
  const codificado = /filename\*=UTF-8''([^;]+)/i.exec(cabecera)
  if (codificado) {
    try {
      return decodeURIComponent(codificado[1].trim())
    } catch {
      // Mal codificado: se intenta con el simple.
    }
  }

  const simple = /filename="?([^";]+)"?/i.exec(cabecera)

  return simple ? simple[1].trim() : undefined
}

/** Descarga el archivo con el nombre dado. */
export function guardarArchivo(blob: Blob, nombre: string): void {
  const url = URL.createObjectURL(blob)
  const enlace = document.createElement('a')
  enlace.href = url
  enlace.download = nombre
  document.body.appendChild(enlace)
  enlace.click()
  enlace.remove()
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}

/**
 * Abre el archivo en otra pestaña y, si el navegador la bloquea, lo descarga.
 * Pasa cuando se abre después de esperar al backend, ya fuera del gesto del
 * clic: con `noopener` no hay forma de saberlo, así que la pestaña se abre sin
 * él y se suelta el `opener` después. Devuelve si se abrió.
 */
export function abrirOGuardarArchivo(blob: Blob, nombre: string): boolean {
  const url = URL.createObjectURL(blob)
  const ventana = window.open(url, '_blank')

  if (!ventana) {
    URL.revokeObjectURL(url)
    guardarArchivo(blob, nombre)
    return false
  }

  ventana.opener = null
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
  return true
}

/** Abre el archivo en otra pestaña (un PDF para leerlo, no para guardarlo). */
export function abrirArchivo(blob: Blob): void {
  const url = URL.createObjectURL(blob)
  window.open(url, '_blank', 'noopener')
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}
