// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { MovimientoPersonal } from '@/types/api'
import { AccionRelacionada } from './AccionRelacionada'

/*
| El cajón que dice con qué acto se enlaza esta acción (fase 2.4).
|
| Su último `return` no tenía condición, así que afirmaba «Salida del
| reemplazo: la preparó el reintegro X del titular» de cualquier acto
| enlazado. En la prueba de flujo se vio en una asunción definitiva, cuyo
| enlace era la cesación por renuncia de la Prefecta: ni era un reintegro ni
| nadie volvía a ningún puesto (hallazgo H14).
*/

const pintar = (m: Partial<MovimientoPersonal>) =>
  render(
    <MantineProvider theme={theme}>
      <AccionRelacionada m={m as MovimientoPersonal} />
    </MantineProvider>,
  )

/** Un enlace como lo sirve el recurso del backend. */
const enlace = (clase: NonNullable<MovimientoPersonal['clase']>, codigo: string, etiqueta: string) => ({
  id: 1,
  clase,
  codigo_registro: codigo,
  etiqueta,
  fecha_efectiva: '2026-11-02',
  fecha_inicio: null,
  fecha_fin: null,
})

describe('AccionRelacionada', () => {
  it('sin enlace no pinta nada', () => {
    pintar({ clase: 'traslado' })

    expect(screen.queryByRole('alert')).toBeNull()
  })

  it('la cesación que nace de un reintegro sí es la salida del reemplazo', () => {
    // La cesación del reemplazo: su subtipo es «contrato finalizado», su clase
    // es cesación, y lo que la distingue es a qué se enlaza.
    pintar({ clase: 'cesacion', relacionado: enlace('reintegro', 'AP-2026-0031', 'Reintegro') })

    expect(screen.getByText(/Salida del reemplazo: la preparó el reintegro AP-2026-0031/)).toBeTruthy()
  })

  it('la asunción definitiva no se inventa un reintegro', () => {
    // El caso de H14, tal como se vio: el enlace es la cesación que la originó.
    pintar({
      clase: 'asuncion_definitiva',
      relacionado: enlace('cesacion', 'AU-2026-0005', 'Cesación de Funciones'),
    })

    expect(screen.queryByText(/reintegro/i)).toBeNull()
    expect(screen.queryByText(/vuelve a su puesto/)).toBeNull()
    // El enlace se nombra, sin decir qué papel cumple.
    expect(screen.getByText(/Se enlaza con la cesación de funciones AU-2026-0005/)).toBeTruthy()
  })

  it('la subrogación por ley tampoco', () => {
    pintar({
      clase: 'subrogacion',
      relacionado: enlace('licencia_consejo', 'AU-2026-0002', 'Licencia del Consejo'),
    })

    expect(screen.queryByText(/reintegro/i)).toBeNull()
    expect(screen.getByText(/Se enlaza con la licencia del consejo AU-2026-0002/)).toBeTruthy()
  })

  it('el reintegro dice qué ausencia cierra y hasta cuándo', () => {
    pintar({
      clase: 'reintegro',
      fecha_efectiva: '2026-11-02',
      relacionado: enlace('comision_con_remuneracion', 'AP-2026-0025', 'Comisión de Servicios'),
    })

    expect(screen.getByText(/Cierra la Comisión de Servicios AP-2026-0025/)).toBeTruthy()
    // La víspera del regreso.
    expect(screen.getByText(/01\/11\/2026/)).toBeTruthy()
  })

  it('la restitución dice qué cesación deja sin efecto', () => {
    pintar({
      clase: 'restitucion',
      relacionado: enlace('cesacion', 'AP-2026-0010', 'Cesación de Funciones'),
    })

    expect(screen.getByText(/Deja sin efecto por orden judicial la cesación de funciones AP-2026-0010/)).toBeTruthy()
  })

  it('la remoción del provisional dice de qué restitución salió', () => {
    pintar({
      clase: 'cesacion',
      relacionado: enlace('restitucion', 'AP-2026-0011', 'Restitución'),
    })

    expect(screen.getByText(/Remoción del provisional: la preparó la restitución AP-2026-0011/)).toBeTruthy()
  })
})
