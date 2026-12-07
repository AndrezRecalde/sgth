import { useState } from 'react'
import { notificar } from '@/components/ui'
import { useQuery } from '@tanstack/react-query'
import { guardarArchivo } from '@/lib/archivo'
import type { ConsolidadoPermisoParams } from '@/types/api'
import { asistenciaService } from '../services/asistenciaService'

/** Los filtros consultados, tal como viajan al backend. */
export type ParamsConsolidado = ConsolidadoPermisoParams

type Formato = 'excel' | 'pdf'

/**
 * El consolidado de permisos de un rango y un tipo.
 *
 * Recibe los filtros YA CONSULTADOS, no los que se están escribiendo: `null`
 * mientras nadie haya pulsado «Consultar».
 *
 * Antes recibía los filtros en vivo y una bandera `habilitado` que se
 * encendía al pulsar el botón y ya no se apagaba. El efecto era que la guarda
 * solo servía para la primera consulta: a partir de ahí, cada cambio de fecha
 * o de tipo cambiaba la clave de la consulta y TanStack la lanzaba sola.
 * Afinar un rango disparaba un GROUP BY sobre los permisos de toda la
 * institución por cada clic del calendario, que es justo lo que el diseño
 * quería evitar.
 */
export function useConsolidadoPermisos(params: ParamsConsolidado | null) {
  return useQuery({
    queryKey:  ['consolidado-permisos', params],
    queryFn:   () => asistenciaService.consolidado.obtener(params!),
    enabled:   !!params,
    staleTime: 0,
  })
}

/** «Edificio del Dispensario Médico» → `edificio-del-dispensario-medico`. */
function paraElNombre(texto: string): string {
  return texto
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
}

/**
 * El nombre del archivo exportado: el tipo, cada filtro que viajó y la fecha
 * de inicio.
 *
 * Solo contaba el servidor y la unidad, así que un Excel filtrado por régimen
 * o por lugar bajaba con el mismo nombre que el de toda la institución, y en
 * la carpeta de descargas no había cómo distinguirlos.
 *
 * El servidor sigue mandando sobre la unidad, como antes. El régimen y el
 * lugar van cuando viajan, que es solo sin servidor: así lo arma la pestaña.
 */
export function nombreDelArchivo(params: ParamsConsolidado, ext: string): string {
  const quien = params.servidor_id
    ? `_servidor-${params.servidor_id}`
    : params.unidad_administrativa_id
      ? `_unidad-${params.unidad_administrativa_id}`
      : ''
  const regimen = params.regimen_laboral ? `_regimen-${params.regimen_laboral}` : ''
  const lugar = params.lugar_trabajo ? `_lugar-${paraElNombre(params.lugar_trabajo)}` : ''

  return `consolidado_permisos_${params.tipo}${quien}${regimen}${lugar}_${params.fecha_inicio}.${ext}`
}

/**
 * Descarga el consolidado en Excel o PDF, avisando mientras se genera. El
 * Excel es un .xlsx desde el 2026-11-24: antes era un CSV sin título ni período.
 */
export function useExportarConsolidado() {
  const [exportando, setExportando] = useState<Formato | null>(null)

  const exportar = async (formato: Formato, params: ParamsConsolidado) => {
    setExportando(formato)

    const nombre = formato === 'excel' ? 'Excel' : 'PDF'
    const progreso = notificar.proceso(`Exportando ${nombre}...`, 'Generando el archivo, espere un momento.')

    try {
      const blob = formato === 'excel'
        ? await asistenciaService.consolidado.exportarExcel(params)
        : await asistenciaService.consolidado.exportarPdf(params)

      const ext = formato === 'excel' ? 'xlsx' : 'pdf'

      // `guardarArchivo` y no las mismas líneas a mano: aquí se revocaba la
      // URL del blob en el acto, justo después del `click()`, y en Firefox eso
      // cancela la descarga. El enlace tampoco llegaba a entrar en el DOM.
      guardarArchivo(blob, nombreDelArchivo(params, ext))

      progreso.exito('Archivo descargado', `Consolidado exportado en ${nombre}.`)
    } catch {
      progreso.error('No se pudo exportar el consolidado de permisos', 'Inténtelo de nuevo en unos segundos.')
    } finally {
      setExportando(null)
    }
  }

  return { exportar, exportando }
}
