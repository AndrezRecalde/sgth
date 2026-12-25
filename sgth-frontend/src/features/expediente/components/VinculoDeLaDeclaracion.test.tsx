// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { VinculoParaDeclarar, VinculosDeDeclaracion } from '@/types/api'
import { VinculoDeLaDeclaracion } from './VinculoDeLaDeclaracion'

/*
| Quien pasa de un contrato a un nombramiento presenta su fin de gestión ya con
| el vínculo nuevo, y en el archivo salía con ese. El formulario enseña con cuál
| irá y deja cambiarlo.
*/

let datos: VinculosDeDeclaracion

vi.mock('../hooks/useDeclaraciones', () => ({
  useVinculosDeDeclaracion: () => ({ data: datos, isLoading: false, error: null }),
}))

const vinculo = (id: number, cambios: Partial<VinculoParaDeclarar> = {}): VinculoParaDeclarar => ({
  id, etiqueta: `Vínculo ${id}`, cargo: `Cargo ${id}`, desde: '2025-01-01', hasta: null, nivel_jerarquico_superior: false, ...cambios,
})

const alElegir = vi.fn()

function pintar(cambios: Partial<React.ComponentProps<typeof VinculoDeLaDeclaracion>> = {}) {
  return render(
    <MantineProvider theme={theme} env="test">
      <VinculoDeLaDeclaracion
        servidorId={7} tipo="fin_gestion" fecha="2026-01-10" value={null}
        onChange={alElegir} esPersonaExpuesta={false} {...cambios}
      />
    </MantineProvider>,
  )
}

const elegir = (opcion: RegExp) => {
  fireEvent.click(screen.getByRole('combobox', { name: /Se informará con este vínculo/ }))
  fireEvent.click(screen.getByRole('option', { name: opcion }))
}

describe('VinculoDeLaDeclaracion', () => {
  beforeEach(() => {
    alElegir.mockReset()
    datos = { propuesto_id: 1, vinculos: [vinculo(2), vinculo(1, { hasta: '2025-12-31' })] }
  })

  it('con un solo vínculo no hay nada que elegir: solo se dice', () => {
    datos = { propuesto_id: 1, vinculos: [vinculo(1)] }
    pintar()

    expect(screen.getByText(/Vínculo 1 · Cargo 1/)).toBeTruthy()
    expect(screen.queryByRole('combobox')).toBeNull()
  })

  it('con varios, muestra el que propone el sistema y no otro', () => {
    pintar()

    expect(screen.getByDisplayValue('Vínculo 1 · Cargo 1 (01/01/2025 – 31/12/2025)')).toBeTruthy()
    expect(screen.getByText(/Lo propone el sistema/)).toBeTruthy()
  })

  it('elegir otro lo guarda', () => {
    pintar()
    elegir(/Vínculo 2/)

    expect(alElegir).toHaveBeenCalledWith(2)
  })

  it('volver al propuesto no lo fija: sigue la regla del sistema', () => {
    pintar({ value: 2 })
    expect(screen.getByText(/No es el que propone el sistema/)).toBeTruthy()
    elegir(/Vínculo 1/)

    expect(alElegir).toHaveBeenCalledWith(null)
  })

  it('si el elegido se canceló después, vuelve al propuesto en vez de impedir que se guarde', () => {
    datos = { propuesto_id: 1, vinculos: [vinculo(1)] }
    pintar({ value: 9 })

    expect(alElegir).toHaveBeenCalledWith(null)
  })

  it('el que trae «Por presentar», si coincide con el propuesto, no avisa de nada', () => {
    pintar({ value: 1 })

    expect(screen.getByText(/Lo propone el sistema/)).toBeTruthy()
    expect(alElegir).not.toHaveBeenCalled()
  })

  it('un elegido que sigue vigente no se toca', () => {
    pintar({ value: 2 })

    expect(alElegir).not.toHaveBeenCalled()
  })

  it('sin ningún vínculo, avisa de cómo saldría en el archivo', () => {
    datos = { propuesto_id: null, vinculos: [] }
    pintar()

    expect(screen.getByText(/irá sin nombramiento, contrato ni cargo/)).toBeTruthy()
  })

  it('en el nivel jerárquico superior recuerda revisar la constancia, hasta que se responde que sí', () => {
    datos = { propuesto_id: 1, vinculos: [vinculo(1, { nivel_jerarquico_superior: true })] }
    const { unmount } = pintar()
    expect(screen.getByText(/nivel jerárquico superior/)).toBeTruthy()
    unmount()

    pintar({ esPersonaExpuesta: true })
    expect(screen.queryByText(/nivel jerárquico superior/)).toBeNull()
  })

  it('sin servidor o sin fecha todavía no dice nada', () => {
    pintar({ servidorId: undefined })
    pintar({ fecha: '' })

    expect(screen.queryByText(/Se informará/)).toBeNull()
  })
})
