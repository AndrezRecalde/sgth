import { beforeEach, describe, expect, it, vi } from 'vitest'
import { notificar } from './notificar'

// vi.mock se eleva por encima de los import, así que `notificar` ya recibe
// el doble aunque se importe arriba.
const { show, update } = vi.hoisted(() => ({ show: vi.fn(), update: vi.fn() }))
vi.mock('@mantine/notifications', () => ({ notifications: { show, update } }))

/*
| Ninguna notificación fijaba duración y regía la de Mantine: 4 segundos
| para todo, también para un error de tres renglones que nadie alcanzaba a
| leer (observación O3). Cada desenlace tiene ahora la suya, y el error se
| queda hasta que lo cierren.
*/

const conDuracion = (autoClose: number | false) => expect.objectContaining({ autoClose })

describe('notificar · cuánto se queda cada desenlace', () => {
  beforeEach(() => {
    show.mockClear()
    update.mockClear()
  })

  it('el error no se cierra solo', () => {
    notificar.error('No se pudo anular el permiso', 'Ya fue aprobado.')
    expect(show).toHaveBeenNthCalledWith(1, conDuracion(false))
  })

  it('el de una mutación que falla, tampoco', () => {
    notificar.alFallar('No se pudo guardar la acción')(new Error('fallo'))
    expect(show).toHaveBeenNthCalledWith(1, conDuracion(false))
  })

  it('el éxito, 5 segundos; el aviso, 9', () => {
    notificar.exito('Permiso registrado')
    notificar.aviso('Guardado con reparos', 'Faltan dos comprobantes')

    expect(show).toHaveBeenNthCalledWith(1, conDuracion(5000))
    expect(show).toHaveBeenNthCalledWith(2, conDuracion(9000))
  })

  it('una duración propia manda sobre la del desenlace', () => {
    notificar.aviso('Alerta de alergia', 'Penicilina', { autoClose: false })
    notificar.exito('Excedente vencido', 'Se descontaron 3 días', { autoClose: 8000 })

    expect(show).toHaveBeenNthCalledWith(1, conDuracion(false))
    expect(show).toHaveBeenNthCalledWith(2, conDuracion(8000))
  })

  it('una espera que termina en error también se queda', () => {
    notificar.proceso('Exportando PDF').error('No se pudo exportar el PDF')
    expect(update).toHaveBeenCalledWith(conDuracion(false))
  })
})

/*
| Un documento que se pide desde el menú de una fila: el menú se cierra al
| hacer clic y la pantalla quedaba quieta hasta que aparecía el PDF
| (Solicitudes a bodega, Bajas, actas, adjuntos de los tickets).
*/
describe('notificar.documento · la espera visible de un documento', () => {
  const textos = { espera: 'Generando la solicitud SB-2026-0002', fallo: 'No se pudo generar el PDF de la solicitud' }

  beforeEach(() => {
    show.mockClear()
    update.mockClear()
  })

  it('mientras llega, un aviso con carga que no se cierra solo; abierto, pasa a listo', async () => {
    await notificar.documento(textos, async () => {
      expect(show).toHaveBeenCalledWith(expect.objectContaining({
        title: 'Generando la solicitud SB-2026-0002', loading: true, autoClose: false, withCloseButton: false,
      }))
      expect(update).not.toHaveBeenCalled()
      return true
    })

    expect(update).toHaveBeenCalledWith(expect.objectContaining({
      id: show.mock.calls[0][0].id, title: 'Documento listo', message: 'Se abrió en otra pestaña.', loading: false,
    }))
  })

  it('si el navegador no deja abrir otra pestaña, dice que se guardó', async () => {
    await notificar.documento(textos, async () => false)

    expect(update).toHaveBeenCalledWith(expect.objectContaining({ message: expect.stringContaining('se guardó en sus descargas') }))
  })

  it('si falla, el mismo aviso pasa a error con lo que respondió el API, y la mutación queda fallida', async () => {
    const error = { response: { data: { mensaje: 'La solicitud SB-2026-0002 no es de un ticket a su nombre.' } } }

    await expect(notificar.documento(textos, async () => { throw error })).rejects.toBe(error)
    expect(show).toHaveBeenCalledTimes(1)
    expect(update).toHaveBeenCalledWith(expect.objectContaining({
      title: 'No se pudo generar el PDF de la solicitud',
      message: 'La solicitud SB-2026-0002 no es de un ticket a su nombre.',
      autoClose: false,
    }))
  })
})
