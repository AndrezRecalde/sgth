# 08 · Datos y estado

## Quién guarda qué

| Tipo de estado | Herramienta | Ejemplo |
|---|---|---|
| Datos del servidor | TanStack Query v5 | listado de servidores, ficha FEMO |
| Estado global del cliente | Zustand v5 | sesión, sidebar plegado, buscador |
| Estado local de un componente | `useState` | modal abierto, pestaña activa |
| Estado que debe sobrevivir a «Atrás» | la dirección: `useSearchParams` + `window.history.replaceState` | pestaña de la ficha del equipo, desde cuyo Historial se abren tickets y préstamos |
| Estado de un formulario | React Hook Form | ver [07](07-formularios.md) |

**Nunca `useState` para datos del API.** Se pierde la caché, la
revalidación, el reintento y el estado de carga, y dos pantallas que muestran
lo mismo se desincronizan.

**Nunca Context API para estado global.** Está Zustand, y no re-renderiza el
árbol entero.

## Capas

```
componente → hook (useServidores)
                → servicio (servidorService)
                    → lib/axios
```

El componente no llama a `axios` ni conoce la URL. El servicio no sabe de
React. El hook une las dos cosas.

```ts
// features/expediente/services/servidorService.ts
import api from '@/lib/axios'
import type { Servidor, RespuestaPaginada } from '@/types/api'

export const servidorService = {
  listar: (params: FiltrosServidor) =>
    api.get<RespuestaPaginada<Servidor>>('/servidores', { params }).then((r) => r.data),

  crear: (datos: ServidorFormData) =>
    api.post<{ datos: Servidor }>('/servidores', datos).then((r) => r.data.datos),
}
```

```ts
// features/expediente/hooks/useServidores.ts
export function useServidores(filtros: FiltrosServidor) {
  return useQuery({
    queryKey: ['servidores', filtros],
    queryFn: () => servidorService.listar(filtros),
  })
}
```

**Siempre `axios` desde `@/lib/axios`**, nunca `fetch` nativo: ahí viven la
URL base, la cabecera `X-Requested-With` —sin ella el backend no acepta la
cookie del token— y el manejo del 401.

## Claves de consulta

Jerárquicas, del recurso a lo particular. Todo lo que cambie el resultado va en
la clave, o la caché devuelve datos de otro filtro:

```ts
['servidores']                          // todos
['servidores', filtros]                 // listado filtrado
['servidores', id]                      // uno
['servidores', id, 'documentos']        // relación
```

## Mutaciones

Una mutación **siempre** invalida lo que dejó obsoleto y **siempre** avisa al
usuario del resultado:

```ts
export function useServidorMutations() {
  const qc = useQueryClient()

  const crear = useMutation({
    mutationFn: servidorService.crear,
    onSuccess: (servidor) => {
      qc.invalidateQueries({ queryKey: ['servidores'] })
      notificar.exito('Servidor creado', `${servidor.nombre_completo} quedó registrado.`)
    },
    onError: notificar.alFallar('No se pudo crear el servidor'),
  })

  return { crear }
}
```

## Notificaciones

Se usan para el **resultado de una acción del usuario**, no para informar de
una carga.

Van **siempre** por `notificar`, de `@/components/ui`. ESLint rechaza el
`notifications` de Mantine fuera del catálogo: el color y el icono los decide
el desenlace, no quien escribe la llamada.

```ts
notificar.exito('Permiso anulado', 'PER-2026-00012 dejó de contar')   // la acción se completó
notificar.error('No se pudo anular', getApiErrorMessage(error))       // la acción falló
notificar.aviso('Solicitudes generadas', '0 creadas, 3 omitidas')     // se completó con reparos

// El onError de una mutación: título propio, mensaje del API (getApiErrorMessage)
useMutation({ …, onError: notificar.alFallar('No se pudo anular el permiso') })

// Una espera que termina en uno de los tres (exportar un PDF)
const progreso = notificar.proceso('Exportando PDF', 'Generando el archivo…')
progreso.exito('PDF descargado', '…')   // o progreso.error(…)

// Un documento que se pide al backend y se abre, desde el mutationFn (sin onError)
mutationFn: ({ id, folio }) => notificar.documento(
  { espera: `Generando el acta ${folio}`, fallo: 'No se pudo abrir el acta' },
  async () => abrirOGuardarArchivo(await servicio.acta(id), `acta-${folio}.pdf`),
)
```

**Un documento que se pide desde el menú de una fila lleva `notificar.documento`.**
El menú se cierra al hacer clic, así que un `loading` en la opción no se llega
a ver, y la pantalla quedaba quieta hasta que aparecía el PDF (Solicitudes a
bodega, Bajas, actas de custodia y de préstamo, 2026-12-13). Desde un botón que
sigue a la vista basta su `loading`; si el botón se repite por fila, que gire
solo el de la fila pedida (`isPending && variables?.id === fila.id`).

**Anular, rechazar o dar de baja es un éxito** si se hizo: el usuario pidió
eso y ocurrió. Antes esas notificaciones salían en naranja o azul, y el mismo
«se guardó» tenía cuatro colores según el módulo.

**Cada desenlace tiene su duración**, fijada en `DURACION` de `notificar.tsx`:
el éxito 5 segundos, el aviso 9 y **el error no se cierra solo**, porque es el
único que obliga a hacer algo. Hasta el 2026-11-30 regía el valor de Mantine,
4 segundos para todo, y los errores largos se perdían antes de leerlos.

`autoClose` como tercer argumento solo para un éxito o un aviso más largo de lo
normal, o `false` para el que no se puede perder: la alerta de alergia al
emitir una receta. A un error no hace falta pasárselo.

**Un error que deja de ser cierto se retira.** Como no se cierra solo, si al
reintentar la acción sale bien el aviso rojo se quedaría contradiciéndola. Se
muestra con un `id` y el siguiente intento lo cierra con `notificar.cerrar(id)`
en su `onMutate`, como en `useLogin`.

**El título dice qué pasó y con qué**: "Servidor creado" es mejor que
"Operación exitosa", y "No se pudo anular el viático" es mucho mejor que
"Error". Había 105 notificaciones tituladas «Error»: la misma caja roja para un
cargo, un turno o una nómina, y el usuario no sabía cuál de sus acciones no se
había guardado. El detalle (qué validación falló, qué estado lo impide) va en
el mensaje, que en `alFallar` lo pone el API.

Un `onError` compartido por todas las mutaciones de un hook obliga a un título
genérico; cada mutación declara el suyo. ESLint rechaza los títulos «Error»,
«Éxito», «Eliminado», «Registrado», «Error al …» y «No se pudo <verbo>» sin
decir qué, también en los dos lados de un ternario. Hasta el 2026-12-02 solo
miraba el literal directo, y «edicion ? 'No se pudo guardar' : 'No se pudo
registrar'» pasaba.

Una mutación que cambia de estado dice **a cuál**: la transición de una acción
de personal notificaba «La acción de personal avanzó de estado» también al
anularla. Ahora el título sale del estado al que llega («Acción anulada»,
«Acción suscrita»), igual que el del fallo («No se pudo anular…»).

Un error que el usuario puede corregir en un campo va **al campo**, no a una
notificación (ver [07](07-formularios.md)).

## Autenticación

```
1. POST /auth/login → { primer_login, usuario }
   y Set-Cookie: sgth_token (HttpOnly) + sgth_sesion (legible)
2. Zustand guarda solo el usuario; el token nunca pasa por el JavaScript
3. primer_login === true → /cambiar-password
4. Salir: POST /auth/logout (borra las dos cookies) → clearAuth()
   → /login?logout=true (proxy.ts las borra también, por si el logout falló)
```

El token no se guarda en `localStorage` ni en una cookie legible: lo que el
JavaScript de la página puede leer, un XSS también. `clearAuth()` no puede
borrar `sgth_token` —es HttpOnly—, por eso toda salida termina en
`/login?logout=true`.

Al cerrar sesión se recarga la página a propósito. Es la forma de descartar la
caché de TanStack Query, que guarda datos del servidor del usuario que sale.

## Efectos

Un efecto sincroniza React con algo de fuera. Llamar a `setState` dentro del
cuerpo de un efecto encadena renders y ESLint lo marca como error.

- ¿Es un valor externo que quieres observar? → `useSyncExternalStore`
  (así lee `useHydrated` la rehidratación del store).
- ¿Es estado que hay que ajustar cuando cambia una prop? → ajústalo **durante
  el render**, como hace `NavItemNested` para desplegar el submenú activo.
- ¿Es una reacción a algo que hizo el usuario? → va en el manejador del evento,
  no en un efecto.
