interface Opciones {
  /** Llegó un archivo, uno solo, que cumple tipo y tamaño. */
  onArchivo: (archivo: File) => void
  /** No se carga nada; el mensaje dice por qué. */
  onRechazo: (mensaje: string) => void
  /** Lo que se dice cuando no cumple tipo o tamaño. */
  noSirve: string
}

/**
 * Las props de un `Dropzone` donde cabe un solo archivo.
 *
 * Con `multiple={false}` y dos archivos soltados a la vez, Mantine (desde la
 * 9.6) rechaza el segundo y acepta el primero: `onReject` y `onDrop` corren los
 * dos, y quedaba el error en pantalla con un archivo cargado que nadie eligió.
 * Aquí se decide con todo lo soltado a la vista: o llega un archivo que sirve, o
 * no se carga nada.
 */
export function soloUnArchivo({ onArchivo, onRechazo, noSirve }: Opciones) {
  return {
    multiple: false,
    // Obligatoria en `Dropzone`; quien decide es `onDropAny`, que ve las dos listas.
    onDrop: () => {},
    onDropAny: (aceptados: File[], rechazados: readonly unknown[]) => {
      if (aceptados.length + rechazados.length > 1) {
        onRechazo('Solo se puede subir un archivo a la vez.')
      } else if (rechazados.length > 0) {
        onRechazo(noSirve)
      } else if (aceptados.length > 0) {
        onArchivo(aceptados[0])
      }
    },
  }
}
