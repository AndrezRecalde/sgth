// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { useForm } from 'react-hook-form'
import { theme } from '@/config/mantine.theme'
import type { MovimientoFormData } from '../schemas/movimiento.schema'
import type { ClaseDelCatalogo } from '@/types/api'
import { MovimientoDatosDelActo } from './MovimientoDatosDelActo'

/*
| El interruptor de la ficha decía en todas las clases que la acción no se
| registraría «sin dictamen de aptitud». Desde el 2026-12-02 la cesación pide
| la ficha cerrada, no la aptitud: la jubilación con ficha «no apto» no se podía
| registrar (verificación de la tercera prueba de Acciones de Personal).
*/

// Consultan la API; aquí no hacen falta.
vi.mock('./FirmantesPanel', () => ({ FirmantesPanel: () => null }))
vi.mock('./MovimientoDocumentoDelMinisterio', () => ({ MovimientoDocumentoDelMinisterio: () => null }))

const base: ClaseDelCatalogo = {
  codigo: 'cesacion',
  etiqueta: 'Cesación de Funciones',
  familia: 'cesacion',
  se_crea_desde_formulario: true,
  es_de_autoridad_electa: false,
  requiere_vinculo: true,
  nombramientos_elegibles: [],
  causales: [],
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
  documento_ct_para: [],
  dictamen_medico_por_defecto: false,
  aviso: null,
}

const cesacion = base
const ingreso: ClaseDelCatalogo = {
  ...base, codigo: 'ingreso', etiqueta: 'Ingreso y Vinculación', familia: 'ingreso', requiere_vinculo: false,
}

function Datos({ clase }: { clase: ClaseDelCatalogo }) {
  const form = useForm<MovimientoFormData>({ defaultValues: { clase: clase.codigo, requiere_dictamen_medico: true } })

  return <MovimientoDatosDelActo form={form} clase={clase} tipoNombramiento="nombramiento_permanente" />
}

const pintar = (clase: ClaseDelCatalogo) =>
  render(
    <MantineProvider theme={theme} env="test">
      <Datos clase={clase} />
    </MantineProvider>,
  )

describe('MovimientoDatosDelActo · la ficha de salud ocupacional', () => {
  it('en la cesación, la ficha se espera cerrada, sin pedir aptitud', () => {
    pintar(cesacion)

    expect(screen.getByText(
      'Si se marca, no podrá registrarse hasta que el dispensario cierre la evaluación de retiro.',
    )).toBeTruthy()
    expect(screen.queryByText(/dictamen de aptitud/)).toBeNull()
  })

  it('en el ingreso, sigue pidiendo aptitud', () => {
    pintar(ingreso)

    expect(screen.getByText('Si se marca, no podrá registrarse sin dictamen de aptitud del dispensario.')).toBeTruthy()
  })
})
