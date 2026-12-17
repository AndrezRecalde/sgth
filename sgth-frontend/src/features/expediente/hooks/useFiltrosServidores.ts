import { useCallback, useState } from 'react'
import type { EstadoContrato, ServidorParams, TipoNombramiento } from '@/types/api'

/**
 * En qué situación está la persona. Sustituye a tres filtros que se pisaban
 * entre sí —«Estado del servidor», «Vínculo laboral» y «Estado contrato»—: la
 * pregunta real es una sola y cada respuesta se traduce a su parámetro.
 */
export type Situacion = 'en_funciones' | 'sin_vinculo' | 'inactivos' | 'contrato_por_terminar'

/**
 * Los días de «Contrato termina en 30 días»: la ventana de los plazos del
 * Inicio de Talento Humano (`PlazosTh::DIAS`), cuya fila «N contratos
 * terminan» lleva aquí.
 */
export const DIAS_CONTRATO_POR_TERMINAR = 30

const SITUACION_A_PARAMS: Record<Situacion, ServidorParams> = {
  en_funciones: { en_funciones: true },
  sin_vinculo:  { pendiente_vinculacion: true },
  inactivos:    { estado: false },
  contrato_por_terminar: { contrato_vence_en_dias: DIAS_CONTRATO_POR_TERMINAR },
}

export const SITUACION_OPTIONS = [
  { value: 'en_funciones', label: 'En funciones' },
  { value: 'sin_vinculo',  label: 'Sin vínculo registrado' },
  { value: 'inactivos',    label: 'Inactivos' },
  { value: 'contrato_por_terminar', label: `Contrato termina en ${DIAS_CONTRATO_POR_TERMINAR} días` },
]

/** `?situacion=` de la URL, si es una de las de arriba. */
export function situacionDeLaUrl(valor: string | undefined): Situacion | null {
  return valor && Object.hasOwn(SITUACION_A_PARAMS, valor) ? (valor as Situacion) : null
}

/**
 * Filtros y página del listado de servidores.
 *
 * Cada setter vuelve a la página 1. Antes solo lo hacía el de vínculo: desde
 * la página 4, una búsqueda con tres resultados pedía la página 4 de esos
 * tres, venía vacía y la pantalla decía «No hay servidores registrados».
 *
 * La situación puede llegar ya puesta desde la URL (`?situacion=`): así abre
 * el Expediente una fila del Inicio de Talento Humano.
 */
export function useFiltrosServidores(situacionInicial: Situacion | null = null) {
  const [page, setPage] = useState(1)
  const [search, setSearchState] = useState('')
  const [situacion, setSituacion] = useState<Situacion | null>(situacionInicial)
  const [contratoEstado, setContratoEstado] = useState<EstadoContrato | null>(null)
  const [unidadId, setUnidadId] = useState<number | null>(null)
  const [tipoNombramiento, setTipoNombramiento] = useState<TipoNombramiento | null>(null)
  const [anioIngreso, setAnioIngreso] = useState<number | null>(null)

  // Estable: la barra de filtros la llama desde un efecto con el texto ya
  // retrasado, y una función nueva en cada render lo volvería a disparar.
  const setSearch = useCallback((v: string) => {
    setSearchState(v)
    setPage(1)
  }, [])

  const conPaginaUno = <T,>(set: (v: T) => void) => (v: T) => {
    set(v)
    setPage(1)
  }

  const filtros: ServidorParams = {
    search: search || undefined,
    ...(situacion ? SITUACION_A_PARAMS[situacion] : {}),
    contrato_estado: contratoEstado ?? undefined,
    unidad_administrativa_id: unidadId ?? undefined,
    tipo_nombramiento: tipoNombramiento ?? undefined,
    anio_ingreso: anioIngreso ?? undefined,
  }

  /** Hay algún filtro puesto: un listado vacío es «sin resultados», no «sin servidores». */
  const hayFiltros = Object.values(filtros).some((v) => v !== undefined)

  /** Cuántos filtros secundarios hay puestos, para el botón que los despliega. */
  const filtrosSecundarios =
    [contratoEstado, unidadId, tipoNombramiento, anioIngreso]
      .filter((v) => v !== null).length

  return {
    page,
    setPage,
    filtros,
    hayFiltros,
    filtrosSecundarios,
    situacion,
    setSearch,
    setSituacion: conPaginaUno(setSituacion),
    setContratoEstado: conPaginaUno((v: string | null) => setContratoEstado(v as EstadoContrato | null)),
    setUnidadId: conPaginaUno(setUnidadId),
    setTipoNombramiento: conPaginaUno((v: string | null) => setTipoNombramiento(v as TipoNombramiento | null)),
    setAnioIngreso: conPaginaUno(setAnioIngreso),
  }
}
