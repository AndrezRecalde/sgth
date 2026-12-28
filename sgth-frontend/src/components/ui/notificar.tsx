import { notifications } from '@mantine/notifications'
import { IconAlertTriangle, IconCheck, IconX } from '@tabler/icons-react'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { getApiErrorMessage } from '@/types/api'
import { erroresDeCampo } from '@/lib/erroresDeCampo'

/*
| El resultado de una acción del usuario, siempre con el mismo color e icono
| para el mismo desenlace (regla 08):
|
|   notificar.exito('Permiso registrado', 'PER-2026-00012 quedó pendiente')
|   notificar.error('No se pudo anular el viático', getApiErrorMessage(error))
|   notificar.aviso('Guardado con reparos', 'Faltan dos comprobantes')
|
| Antes eran 310 llamadas a `notifications.show` que repetían color e icono a
| mano: el mismo «se guardó» salía en verde, naranja o azul según el módulo.
|
| El `onError` de una mutación, con el mensaje que devolvió el API:
|
|   useMutation({ …, onError: notificar.alFallar('No se pudo crear el cargo') })
|
| El título dice qué falló. «Error» no dice nada: con 105 mutaciones que lo
| usaban, la misma notificación roja servía para un cargo, un turno o una
| nómina, y el usuario no sabía cuál de sus acciones no se había guardado.
|
| Para una espera que termina en éxito o error —exportar un PDF—:
|
|   const aviso = notificar.proceso('Exportando PDF', 'Generando el archivo…')
|   try { …; aviso.exito('PDF descargado', '…') }
|   catch { aviso.error('No se pudo exportar el PDF', '…') }
|
| Un documento que se pide al backend y se abre, desde el `mutationFn`:
|
|   mutationFn: ({ id, folio }) => notificar.documento(
|     { espera: `Generando el acta ${folio}`, fallo: 'No se pudo abrir el acta' },
|     async () => abrirOGuardarArchivo(await servicio.acta(id), `acta-${folio}.pdf`),
|   )
*/

type Desenlace = 'exito' | 'error' | 'aviso'

const ESTILO: Record<Desenlace, { color: string; icon: React.ReactNode }> = {
  exito: { color: SEMANTIC_COLOR.success, icon: <IconCheck size={16} /> },
  error: { color: SEMANTIC_COLOR.danger, icon: <IconX size={16} /> },
  aviso: { color: SEMANTIC_COLOR.warning, icon: <IconAlertTriangle size={16} /> },
}

/*
| Cuánto se queda cada desenlace en pantalla (observación O3 de la prueba de
| Acciones de Personal).
|
| Antes ninguno fijaba duración y regía la de Mantine, 4 segundos para todo:
| lo mismo un «Permiso registrado» de dos palabras que un error de tres
| renglones. En la prueba se perdieron varios avisos y hubo que repetir
| pasos para volver a leerlos, y los mensajes de error se alargaron después
| a propósito para decir el caso y no solo la regla (#707).
|
| El error es el único que obliga a hacer algo, así que se queda hasta que
| lo cierren; ya trae su botón. No se acumulan solos: solo los dispara una
| acción del usuario, nunca una consulta en segundo plano.
*/
const DURACION: Record<Desenlace, number | false> = {
  exito: 5000,
  aviso: 9000,
  error: false,
}

interface Opciones {
  /**
   * Milisegundos en pantalla, o `false` para que se quede hasta cerrarla.
   * Manda sobre `DURACION`: solo para mensajes más largos de lo normal, o
   * para un éxito o un aviso que no se puede perder —una alerta de alergia
   * al emitir una receta no se cierra sola—.
   */
  autoClose?: number | false
  /** Nombre fijo, para poder retirarlo después con `notificar.cerrar(id)`. */
  id?: string
}

let secuencia = 0

function mostrar(desenlace: Desenlace, title: string, message?: React.ReactNode, opciones: Opciones = {}) {
  notifications.show({ title, message, ...ESTILO[desenlace], autoClose: DURACION[desenlace], ...opciones })
}

export const notificar = {
  exito: (title: string, message?: React.ReactNode, opciones?: Opciones) => mostrar('exito', title, message, opciones),
  error: (title: string, message?: React.ReactNode, opciones?: Opciones) => mostrar('error', title, message, opciones),
  aviso: (title: string, message?: React.ReactNode, opciones?: Opciones) => mostrar('aviso', title, message, opciones),

  /**
   * Retira un aviso que dejó de ser cierto, por el `id` con el que se mostró.
   * Hace falta sobre todo con un error, que no se cierra solo: el del ingreso
   * fallido seguía en pantalla después de entrar bien.
   */
  cerrar: (id: string) => { notifications.hide(id) },

  /** Manejador de error para `onError`: el título dice qué falló; el mensaje, lo que respondió el API. */
  alFallar: (title: string) => (error: unknown) => mostrar('error', title, getApiErrorMessage(error)),

  /**
   * Igual, pero se calla cuando el 422 trae errores por campo, porque esos ya
   * los pinta el formulario debajo de cada casilla (regla 07). Notificarlos
   * además repite el mismo mensaje en dos sitios y obliga a leerlo dos veces.
   * Lo demás —un 500, un 403, un 422 con un solo mensaje— sí se notifica: sin
   * eso la acción fallaría en silencio.
   */
  alFallarSalvoCampos: (title: string) => (error: unknown) => {
    if (!erroresDeCampo(error)) mostrar('error', title, getApiErrorMessage(error))
  },

  /** Una espera visible que después se convierte en su resultado. */
  proceso(title: string, message?: React.ReactNode) {
    const id = `sgth-proceso-${++secuencia}`
    notifications.show({
      id,
      title,
      message,
      loading: true,
      autoClose: false,
      withCloseButton: false,
    })

    const terminar = (desenlace: Desenlace) => (titulo: string, mensaje?: React.ReactNode) =>
      notifications.update({
        id,
        title: titulo,
        message: mensaje,
        loading: false,
        autoClose: DURACION[desenlace],
        withCloseButton: true,
        ...ESTILO[desenlace],
      })

    return { exito: terminar('exito'), error: terminar('error'), aviso: terminar('aviso') }
  },

  /**
   * Un documento que se pide al backend y se abre o se guarda, con su espera
   * visible. Hace falta sobre todo cuando se pide desde el menú de una fila:
   * el menú se cierra al hacer clic, así que un `loading` en la opción no se
   * llega a ver, y la pantalla quedaba quieta hasta que aparecía el PDF
   * (Solicitudes a bodega, Bajas, actas de custodia y de préstamo, adjuntos
   * de los tickets).
   *
   * `trabajo` devuelve lo de `abrirOGuardarArchivo`: si se abrió en otra
   * pestaña o, porque el navegador la bloqueó, se guardó. Si falla, el mismo
   * aviso pasa a error con lo que respondió el API, y el error se vuelve a
   * lanzar para que la mutación quede fallida: no hace falta su `onError`.
   */
  async documento(textos: { espera: string; fallo: string }, trabajo: () => Promise<boolean>): Promise<void> {
    const aviso = notificar.proceso(textos.espera, 'Se abrirá en cuanto esté listo.')
    try {
      const abierto = await trabajo()
      aviso.exito('Documento listo', abierto ? 'Se abrió en otra pestaña.' : 'El navegador no dejó abrir otra pestaña: se guardó en sus descargas.')
    } catch (error) {
      aviso.error(textos.fallo, getApiErrorMessage(error))
      throw error
    }
  },
}
