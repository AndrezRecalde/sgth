// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { PeriodoDePrueba } from '../services/periodoDePruebaService'
import { TONO_ACCION, TONO_EN_TRAMITE } from '../utils/estadoAccionPersonal'
import { TONO_SOLICITUD_ACCION } from '@/features/portal/utils/estadoSolicitudAccion'
import { getPeriodoDePruebaColumns } from './periodosDePrueba.columns'

/*
| El color de un estado se decide en un solo sitio (regla 06). En las pestañas
| de Acciones de Personal el mismo estado salía de dos colores: «Anulada» gris
| en los lotes y roja en la bandeja, «En trámite» azul en Ausencias y ámbar en
| Autoridades, y lo que ya terminó, en el azul de lo que sigue en curso
| (revisión de diseño de Acciones de Personal, 2026-12-02).
*/

describe('los mapas de tonos', () => {
  it('una acción anulada es danger y un borrador neutral, en toda la pantalla', () => {
    expect(TONO_ACCION.anulada).toBe('danger')
    expect(TONO_ACCION.borrador).toBe('neutral')
  })

  it('«En trámite» espera que alguien la suscriba o la registre: como la suscrita', () => {
    expect(TONO_EN_TRAMITE).toBe(TONO_ACCION.suscrita)
  })

  it('las solicitudes del portal tienen un solo mapa', () => {
    expect(TONO_SOLICITUD_ACCION).toEqual({ pendiente: 'warning', atendida: 'success', rechazada: 'danger', retirada: 'neutral' })
  })
})

describe('periodosDePrueba.columns', () => {
  const columnas = getPeriodoDePruebaColumns({ puedePreparar: () => true, onPrepararDefinitivo: () => {}, onReintegrar: () => {} })
  const celda = (accessor: string, p: Partial<PeriodoDePrueba>) =>
    columnas.find((c) => c.accessor === accessor)!.render!(p as PeriodoDePrueba, 0) as React.ReactElement<{ tone?: string }>

  it('el motivo es una categoría: «Ascenso» va sin tono, como «Ingreso»', () => {
    expect(celda('motivo', { motivo: 'ascenso' }).props.tone).toBeUndefined()
    expect(celda('motivo', { motivo: 'de_prueba' }).props.tone).toBeUndefined()
  })

  it('un período concluido ya no está en curso: neutral, no info', () => {
    const { container } = render(
      <MantineProvider theme={theme} env="test">{celda('periodo', { concluida: true, dias_restantes: null, desde: '2026-08-26', hasta: '2026-11-25' })}</MantineProvider>,
    )

    // El color de la etiqueta va en las variables de su estilo: slate es neutral; ocean, info.
    const estilo = container.querySelector('.mantine-Badge-root')?.getAttribute('style') ?? ''
    expect(container.textContent).toContain('Concluido')
    expect(estilo).toContain('slate')
    expect(estilo).not.toContain('ocean')
  })
})
