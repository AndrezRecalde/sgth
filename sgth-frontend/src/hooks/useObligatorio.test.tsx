// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import {
  notificacionSchema, type NotificacionFormData,
} from '@/features/expediente/schemas/notificacion.schema'
import { CamposObligatorios, useCamposObligatorios, useObligatorio } from './useObligatorio'

/*
| El asterisco sale del esquema y sigue a los valores del formulario
| (observación O1): «Qué pasó» es obligatorio cuando se notifica en persona y
| deja de serlo por el portal, sin que la pantalla repita esa condición. Y una
| pieza del formulario lo lee por contexto, sin tener el esquema.
*/

function Pieza() {
  const obligatorio = useObligatorio<NotificacionFormData>()

  return <span>pieza: {obligatorio('testigo_nombre') ? 'obligatorio' : 'opcional'}</span>
}

function Formulario() {
  const form = useForm<NotificacionFormData>({
    resolver: zodResolver(notificacionSchema),
    defaultValues: { medio: 'portal', resultado: 'negada' },
  })
  const { obligatorio, contexto } = useCamposObligatorios(notificacionSchema, form.control)

  return (
    <CamposObligatorios value={contexto}>
      <span>qué pasó: {obligatorio('resultado') ? 'obligatorio' : 'opcional'}</span>
      <Pieza />
      <button type="button" onClick={() => form.setValue('medio', 'personal')}>en persona</button>
    </CamposObligatorios>
  )
}

describe('useCamposObligatorios', () => {
  it('por el portal, «Qué pasó» no es obligatorio', () => {
    render(<Formulario />)

    expect(screen.getByText('qué pasó: opcional')).toBeTruthy()
  })

  it('al cambiar a en persona, lo es, sin repetir la condición en la pantalla', () => {
    render(<Formulario />)

    fireEvent.click(screen.getByText('en persona'))

    expect(screen.getByText('qué pasó: obligatorio')).toBeTruthy()
  })

  it('una pieza lo lee por contexto: el testigo de una negativa en persona', () => {
    render(<Formulario />)
    expect(screen.getByText('pieza: opcional')).toBeTruthy()

    fireEvent.click(screen.getByText('en persona'))

    expect(screen.getByText('pieza: obligatorio')).toBeTruthy()
  })

  it('fuera de un formulario, nada se marca', () => {
    render(<Pieza />)

    expect(screen.getByText('pieza: opcional')).toBeTruthy()
  })
})
