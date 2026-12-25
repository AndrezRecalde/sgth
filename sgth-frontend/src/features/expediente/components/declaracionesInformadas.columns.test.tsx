// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { TableAction } from '@/components/ui/TableActions'
import type { DeclaracionInformada } from '@/types/api'
import { getDeclaracionesInformadasColumns, getRevisionDelArchivoColumns } from './declaracionesInformadas.columns'

// `mantine-datatable` no pinta filas en jsdom: las columnas se prueban por su fábrica.

const DECLARACION: DeclaracionInformada = {
  id: 1, servidor_id: 7, fecha_declaracion: '2026-01-05', codigo_barras: '10000001', tipo_declaracion: 'fin_gestion',
  contrato_id: null, persona_expuesta: null, documento_nombre_archivo: null, envio: null,
  servidor: { id: 7, nombre: 'Bone Luis', cedula: '0800000001' },
  informa: { nombramiento: '', contrato: 'SERVICIOS OCASIONALES', cargo: 'TÉCNICO' },
}

const listado = getDeclaracionesInformadasColumns({ onConstancia: vi.fn(), onEditar: vi.fn(), onExpediente: vi.fn(), onEliminar: vi.fn() })
const revision = getRevisionDelArchivoColumns({ onEditar: vi.fn(), onExpediente: vi.fn() })

const celda = (columnas: typeof listado, accessor: string, d: DeclaracionInformada) =>
  render(<MantineProvider theme={theme} env="test">{columnas.find((c) => c.accessor === accessor)!.render!(d, 0)}</MantineProvider>)

const acciones = (d: DeclaracionInformada) =>
  (listado.at(-1)!.render!(d, 0) as React.ReactElement<{ actions: TableAction[] }>).props.actions

describe('las columnas de las declaraciones de todos los servidores', () => {
  it('muestran el vínculo con el texto que irá en el archivo, sea nombramiento o contrato', () => {
    celda(listado, 'informa', DECLARACION)
    celda(listado, 'informa', { ...DECLARACION, informa: { nombramiento: 'PERIODO FIJO', contrato: '', cargo: '' } })

    expect(screen.getByText('SERVICIOS OCASIONALES')).toBeTruthy()
    expect(screen.getByText('PERIODO FIJO')).toBeTruthy()
  })

  it('sin vínculo lo dicen, en vez de dejar la celda vacía', () => {
    celda(listado, 'informa', { ...DECLARACION, informa: { nombramiento: '', contrato: '', cargo: '' } })

    expect(screen.getByText('Sin vínculo registrado')).toBeTruthy()
  })

  it('«Ver constancia» solo sale si se adjuntó', () => {
    expect(acciones(DECLARACION)[0]).toMatchObject({ label: 'Ver constancia', hidden: true })
    expect(acciones({ ...DECLARACION, documento_nombre_archivo: 'c.pdf' })[0].hidden).toBe(false)
  })

  it('el estado sale del archivo que la lleva, con su fecha', () => {
    celda(listado, 'envio', DECLARACION)
    celda(listado, 'envio', { ...DECLARACION, envio: { id: 3, generado_en: '2026-02-03', subido_en: null } })
    celda(listado, 'envio', { ...DECLARACION, envio: { id: 3, generado_en: '2026-02-03', subido_en: '2026-02-05' } })

    expect(screen.getByText('Por informar')).toBeTruthy()
    expect(screen.getByText('En archivo').closest('div')!.parentElement!.textContent).toContain('03/02/2026')
    expect(screen.getByText('Informada').closest('div')!.parentElement!.textContent).toContain('05/02/2026')
  })

  it('la revisión enumera los avisos de la fila', () => {
    celda(revision, 'avisos', { ...DECLARACION, avisos: [{ codigo: 'codigo', texto: 'El código tiene 7 dígitos. Lo habitual son 8.' }] })
    celda(revision, 'avisos', { ...DECLARACION, avisos: [] })

    expect(screen.getByText('El código tiene 7 dígitos. Lo habitual son 8.')).toBeTruthy()
    expect(screen.getByText('Sin observaciones')).toBeTruthy()
  })
})
