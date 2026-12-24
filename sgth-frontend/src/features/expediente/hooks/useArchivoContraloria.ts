import { useState } from 'react'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { plural } from '@/lib/plural'
import { getApiErrorMessage, type DeclaracionInformada } from '@/types/api'
import { declaracionService, type RangoDelArchivo } from '../services/declaracionService'
import { mesAnterior } from '../utils/rangoDeDeclaraciones'
import { useRevisionDelArchivo } from './useDeclaraciones'

type Fechas = [string | null, string | null]

/**
 * El archivo para la Contraloría: su rango, las filas que lleva y las que se
 * dejan fuera. Se recuerdan las de fuera y no las marcadas: así una declaración
 * que se registra o se corrige con la ventana abierta entra sola.
 */
export function useArchivoContraloria(abierto: boolean, alDescargar: () => void) {
  const [fechas, setFechas] = useState<Fechas>(() => {
    const { desde, hasta } = mesAnterior()
    return [desde, hasta]
  })
  const [fuera, setFuera] = useState<number[]>([])
  const [descargando, setDescargando] = useState(false)

  const [desde, hasta] = fechas
  const rango: RangoDelArchivo | null = desde && hasta ? { desde, hasta } : null
  const revision = useRevisionDelArchivo(rango, abierto)
  const filas = rango ? revision.data ?? [] : []
  const incluidas = filas.filter((f) => !fuera.includes(f.id))

  const cambiarFechas = (nuevas: Fechas) => {
    setFechas(nuevas)
    setFuera([])
  }

  /** `visibles`, las que mostraba la tabla: las demás conservan lo que tenían. */
  const marcar = (visibles: DeclaracionInformada[], marcadas: DeclaracionInformada[]) => {
    const aLaVista = new Set(visibles.map((f) => f.id))
    const dentro = new Set(marcadas.map((f) => f.id))
    setFuera((antes) => [
      ...antes.filter((id) => !aLaVista.has(id)),
      ...[...aLaVista].filter((id) => !dentro.has(id)),
    ])
  }

  const descargar = async () => {
    if (!rango) return
    setDescargando(true)
    try {
      const { blob, nombre } = await declaracionService.archivo(rango, fuera)
      guardarArchivo(blob, nombre ?? `declaraciones_${rango.desde}_${rango.hasta}.txt`)
      notificar.exito(
        'Archivo descargado',
        `Lleva ${plural(incluidas.length, 'declaración', 'declaraciones')}. Al subirlo a la Contraloría, elija el separador «Pipe (|)».`,
        { autoClose: 12_000 },
      )
      alDescargar()
    } catch (e) {
      notificar.error('No se pudo descargar el archivo para la Contraloría', getApiErrorMessage(e))
    } finally {
      setDescargando(false)
    }
  }

  return { fechas, cambiarFechas, revision, filas, incluidas, marcar, descargar, descargando, hayRango: rango !== null }
}
