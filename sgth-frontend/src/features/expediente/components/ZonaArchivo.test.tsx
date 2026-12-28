// @vitest-environment jsdom
import { expect, it, vi } from 'vitest'
import { fireEvent, render, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { ZonaArchivo } from './ZonaArchivo'

/*
| Una zona de un solo archivo, con el `Dropzone` de verdad (2026-12-27). Desde
| Mantine 9.6, dos archivos soltados a la vez cargaban el primero y mostraban
| además el error: aquí o entra uno que sirve, o no entra ninguno.
*/

const pdf = (nombre: string) => new File(['%PDF'], nombre, { type: 'application/pdf' })
const texto = new File(['hola'], 'nota.txt', { type: 'text/plain' })

function soltar(...archivos: File[]) {
  const onChange = vi.fn()
  const onRechazo = vi.fn()
  const { container } = render(
    <MantineProvider theme={theme} env="test">
      <ZonaArchivo value={null} onChange={onChange} onRechazo={onRechazo}
        accept={['application/pdf']} maxMb={5} formatos="PDF — máx. 5 MB" />
    </MantineProvider>,
  )
  const zona = container.querySelector('.mantine-Dropzone-root')
  if (!zona) throw new Error('No se encontró la zona')

  fireEvent.drop(zona, {
    dataTransfer: {
      files: archivos,
      items: archivos.map((a) => ({ kind: 'file', type: a.type, getAsFile: () => a })),
      types: ['Files'],
    },
  })
  return { onChange, onRechazo }
}

it('un archivo que sirve se carga, sin avisos', async () => {
  const contrato = pdf('contrato.pdf')
  const { onChange, onRechazo } = soltar(contrato)

  await waitFor(() => expect(onChange).toHaveBeenCalledExactlyOnceWith(contrato))
  expect(onRechazo).not.toHaveBeenCalled()
})

it('uno que no cumple el tipo dice qué se acepta', async () => {
  const { onChange, onRechazo } = soltar(texto)

  await waitFor(() => expect(onRechazo).toHaveBeenCalledExactlyOnceWith('El archivo no sirve. Se acepta: PDF — máx. 5 MB.'))
  expect(onChange).not.toHaveBeenCalled()
})

it.each([
  ['los dos sirven', [pdf('a.pdf'), pdf('b.pdf')]],
  ['uno no cumple el tipo', [pdf('a.pdf'), texto]],
])('dos a la vez no cargan ninguno, aunque %s', async (_caso, archivos) => {
  const { onChange, onRechazo } = soltar(...archivos)

  await waitFor(() => expect(onRechazo).toHaveBeenCalledExactlyOnceWith('Solo se puede subir un archivo a la vez.'))
  expect(onChange).not.toHaveBeenCalled()
})
