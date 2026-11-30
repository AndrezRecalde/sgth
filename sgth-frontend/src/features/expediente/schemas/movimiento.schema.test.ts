import { describe, expect, it } from 'vitest'
import { crearMovimientoSchema } from './movimiento.schema'
import type { CatalogoAccionesPersonal, ClaseDelCatalogo } from '@/types/api'

/*
| El plazo del contrato de servicios ocasionales no se pedía hasta el último
| paso: Talento Humano preparaba, suscribía y registraba la acción, y la falta
| salía al aprobar el vínculo, donde la mira ContratoServidorService
| (hallazgo H11). Aquí se comprueba que el formulario lo pide al crear la
| acción, como lo exige también el Store request del backend.
*/

/** La clase «Ingreso y Vinculación» tal como la manda el catálogo. */
const ingreso: ClaseDelCatalogo = {
  codigo: 'ingreso',
  etiqueta: 'Ingreso y Vinculación',
  familia: 'ingreso',
  se_crea_desde_formulario: true,
  es_de_autoridad_electa: false,
  requiere_vinculo: false,
  nombramientos_elegibles: [],
  causales: [],
  base_legal: null,
  pide_situacion_propuesta: true,
  pide_periodo: false,
  pide_institucion_destino: false,
  admite_para_estudios_o_eventos: false,
  pide_datos_judiciales: false,
  pide_informe_uath_para: [],
  pide_contratacion: true,
  tiene_plazo_para_presentarse: false,
  pide_acta_concurso: false,
  pide_datos_del_periodo: false,
  pide_datos_de_licencia_del_consejo: false,
  pide_adenda: false,
  cambio_del_obrero: null,
  registro_de_contrato_para: ['servicios_ocasionales'],
  acto_de_autoridad_para: [],
  contrato_civil_para: ['servicios_profesionales'],
  documento_ct_para: [],
  dictamen_medico_por_defecto: false,
  aviso: null,
}

const catalogo: CatalogoAccionesPersonal = {
  familias: [],
  clases: [ingreso],
  instrumentos: [],
  supuestos_provisional: [],
}

const datosDe = (nombramiento: string, fechaFin: string | null) => ({
  clase: 'ingreso',
  descripcion: 'Ingreso de prueba',
  fecha_efectiva: '2027-01-02',
  tipo_nombramiento_propuesto: nombramiento,
  fecha_fin_propuesta: fechaFin,
})

const faltaElPlazo = (nombramiento: string, fechaFin: string | null = null): boolean => {
  const resultado = crearMovimientoSchema(catalogo).safeParse(datosDe(nombramiento, fechaFin))

  return !!resultado.error?.issues.some((i) => i.path[0] === 'fecha_fin_propuesta')
}

describe('crearMovimientoSchema · el plazo del ocasional', () => {
  it('el ingreso de un ocasional sin plazo no pasa', () => {
    expect(faltaElPlazo('servicios_ocasionales')).toBe(true)
  })

  it('con plazo, pasa', () => {
    expect(faltaElPlazo('servicios_ocasionales', '2027-12-31')).toBe(false)
  })

  it('servicios profesionales no lo necesita: sin plazo toma el 31 de diciembre de su año', () => {
    expect(faltaElPlazo('servicios_profesionales')).toBe(false)
  })

  it('un nombramiento permanente tampoco: no lleva plazo', () => {
    expect(faltaElPlazo('nombramiento_permanente')).toBe(false)
  })
})
