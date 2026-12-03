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
| Regla 07: dos campos lado a lado van en una rejilla con `base: 12`, que en un
| teléfono los pone uno debajo del otro. Con `Group grow` no bajaban de línea:
| la caución quedaba en dos casillas de unos 165 px, con la etiqueta cortada
| (revisión de diseño de Acciones de Personal, 2026-12-02).
*/

vi.mock('./FirmantesPanel', () => ({ FirmantesPanel: () => null }))
vi.mock('./MovimientoDocumentoDelMinisterio', () => ({ MovimientoDocumentoDelMinisterio: () => null }))

const clase = {
  codigo: 'traslado', etiqueta: 'Traslado', familia: 'cambio_administrativo', causales: [], pide_informe_uath_para: [],
  contrato_civil_para: [], documento_ct_para: [], registro_de_contrato_para: [], acto_de_autoridad_para: [],
} as Partial<ClaseDelCatalogo> as ClaseDelCatalogo

function Datos() {
  const form = useForm<MovimientoFormData>({ defaultValues: { clase: 'traslado', caucionado: true } })

  return <MovimientoDatosDelActo form={form} clase={clase} tipoNombramiento="nombramiento_permanente" />
}

describe('MovimientoDatosDelActo en el teléfono', () => {
  it('la caución va en la rejilla, con «N.º» como el resto del formulario', () => {
    render(<MantineProvider theme={theme} env="test"><Datos /></MantineProvider>)

    const numero = screen.getByText('Caución registrada con N.º')
    expect(numero.closest('.mantine-Grid-col')).toBeTruthy()
    expect(screen.queryByText('Caución registrada con No.')).toBeNull()
  })
})
