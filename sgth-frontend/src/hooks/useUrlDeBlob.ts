import { useEffect, useMemo } from 'react'

/**
 * Una URL local para mostrar un archivo traído del API (una imagen en `<img>`,
 * un PDF en un `<iframe>`), que se libera sola cuando cambia el archivo o se
 * desmonta el componente. Liberarla en la limpieza del efecto no cambia el
 * estado, así que no choca con la regla 08.
 */
export function useUrlDeBlob(blob: Blob | null | undefined): string | null {
  const url = useMemo(() => (blob ? URL.createObjectURL(blob) : null), [blob])

  useEffect(() => () => {
    if (url) URL.revokeObjectURL(url)
  }, [url])

  return url
}
