// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { useForm } from 'react-hook-form'
import { theme } from '@/config/mantine.theme'
import type { MovimientoFormData } from '../schemas/movimiento.schema'
import type { CausalDelCatalogo, ClaseDelCatalogo } from '@/types/api'
import { MovimientoPasoTipo } from './MovimientoPasoTipo'

/*
| «Despido Intempestivo» salía en el mismo menú que la renuncia y el acuerdo
| de partes, sin ninguna advertencia (observación O4). Al elegirlo, el paso
| dice lo que compromete; el texto lo manda el catálogo.
*/

const AVISO = 'El despido sin causa legal obliga a pagar la indemnización del Código del Trabajo, Art. 188.'

const causal = (codigo: 'despido_intempestivo' | 'desahucio', aviso: string | null): CausalDelCatalogo => ({
  codigo,
  etiqueta: codigo === 'desahucio' ? 'Renuncia (desahucio)' : 'Despido intempestivo',
  base_legal: 'Código del Trabajo',
  base_legal_por_nombramiento: [],
  nombramientos_elegibles: ['codigo_trabajo'],
  dictamen_medico_por_defecto: false,
  aviso,
  pide_documento_que_la_dispone: aviso !== null,
  documento_que_la_dispone: aviso !== null ? 'documento que dispone el despido' : null,
  ayuda_del_documento: null,
  supuestos_que_excluye: [],
})

const causales = [causal('desahucio', null), causal('despido_intempestivo', AVISO)]

const cesacion: ClaseDelCatalogo = {
  codigo: 'cesacion',
  etiqueta: 'Cesación de Funciones',
  familia: 'cesacion',
  se_crea_desde_formulario: true,
  es_de_autoridad_electa: false,
  requiere_vinculo: true,
  nombramientos_elegibles: [],
  causales,
  base_legal: null,
  pide_situacion_propuesta: false,
  pide_periodo: false,
  pide_institucion_destino: false,
  admite_para_estudios_o_eventos: false,
  pide_datos_judiciales: false,
  pide_informe_uath_para: [],
  pide_contratacion: false,
  tiene_plazo_para_presentarse: false,
  pide_acta_concurso: false,
  pide_datos_del_periodo: false,
  pide_datos_de_licencia_del_consejo: false,
  pide_adenda: false,
  cambio_del_obrero: null,
  registro_de_contrato_para: [],
  acto_de_autoridad_para: [],
  contrato_civil_para: [],
  documento_ct_para: ['codigo_trabajo'],
  dictamen_medico_por_defecto: false,
  aviso: null,
}

function Paso({ elegida }: { elegida: string }) {
  const form = useForm<MovimientoFormData>({ defaultValues: { clase: 'cesacion', causal: elegida } })

  return (
    <MovimientoPasoTipo
      form={form}
      catalogo={{ familias: [], clases: [], instrumentos: [], supuestos_provisional: [] }}
      clases={[]}
      causales={causales}
      claseElegida={cesacion}
      causalElegida={elegida}
      preguntaLaClase={false}
      agruparPorFamilia={false}
      elegirClase={vi.fn()}
      elegirCausal={vi.fn()}
      onCancel={vi.fn()}
      onContinuar={vi.fn()}
    />
  )
}

const pintar = (elegida: string) =>
  render(
    <MantineProvider theme={theme}>
      <Paso elegida={elegida} />
    </MantineProvider>,
  )

describe('MovimientoPasoTipo · el aviso de la causal', () => {
  it('elegir el despido intempestivo dice lo que compromete', () => {
    pintar('despido_intempestivo')

    expect(screen.getByText(AVISO)).toBeTruthy()
  })

  it('una causal sin aviso no pinta ninguno', () => {
    pintar('desahucio')

    expect(screen.queryByText(AVISO)).toBeNull()
  })
})
