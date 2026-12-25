import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { plural } from '@/lib/plural'
import { getApiErrorMessage, type DeclaracionInformada } from '@/types/api'
import { envioDeclaracionesService } from '../services/envioDeclaracionesService'
import { mesAnterior } from '../utils/rangoDeDeclaraciones'
import { CLAVE_DECLARACIONES, useRevisionDelArchivo } from './useDeclaraciones'

type Fechas = [string | null, string | null]

/**
 * El archivo para la Contraloría: su rango, las filas que lleva y las que se
 * dejan fuera. Se recuerdan las de fuera y no las marcadas: así una declaración
 * que se registra o se corrige con la ventana abierta entra sola.
 */
export function useArchivoContraloria(abierto: boolean, alGenerar: () => void) {
  const qc = useQueryClient()
  const [fechas, setFechas] = useState<Fechas>(() => {
    const { desde, hasta } = mesAnterior()
    return [desde, hasta]
  })
  const [fuera, setFuera] = useState<number[]>([])
  const [generando, setGenerando] = useState(false)

  const [desde, hasta] = fechas
  const rango = desde && hasta ? { desde, hasta } : null
  const revision = useRevisionDelArchivo(rango?.hasta ?? null, abierto)
  const filas = rango ? revision.data ?? [] : []
  const incluidas = filas.filter((f) => !fuera.includes(f.id))
  // Con fecha de antes del rango y sin informar: se registraron tarde.
  const anteriores = rango ? filas.filter((f) => f.fecha_declaracion < rango.desde) : []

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

  const generar = async () => {
    if (!rango) return
    setGenerando(true)
    try {
      const envio = await envioDeclaracionesService.generar(rango, incluidas.map((f) => f.id))
      await descargar(envio.id, envio.filas)
      alGenerar()
    } catch (e) {
      notificar.error('No se pudo generar el archivo para la Contraloría', getApiErrorMessage(e))
    } finally {
      // También si falla: pudo ser porque la lista ya había cambiado.
      void qc.invalidateQueries({ queryKey: [CLAVE_DECLARACIONES] })
      setGenerando(false)
    }
  }

  return { fechas, cambiarFechas, revision, filas, anteriores, incluidas, marcar, generar, generando, rango }
}

/** El archivo ya está guardado: si la descarga falla, no se pierde. */
async function descargar(envio: number, filas: number) {
  try {
    const { blob, nombre } = await envioDeclaracionesService.archivo(envio)
    guardarArchivo(blob, nombre ?? `declaraciones-${envio}.txt`)
    notificar.exito(
      'Archivo generado',
      `Lleva ${plural(filas, 'declaración', 'declaraciones')}. Al subirlo a la Contraloría, elija el separador «Pipe (|)», y cuando lo acepte márquelo en «Envíos» como subido.`,
      { autoClose: 15_000 },
    )
  } catch (e) {
    notificar.aviso('El archivo se generó, pero no se descargó', `Está en «Envíos»: descárguelo desde ahí. ${getApiErrorMessage(e)}`)
  }
}
