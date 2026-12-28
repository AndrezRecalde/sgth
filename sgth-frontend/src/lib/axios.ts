import axios from 'axios';
import { ENV } from '@/config/env';
import { useAuthStore } from '@/store/auth.store';

const api = axios.create({
  baseURL: ENV.API_URL,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    // El token va en una cookie HttpOnly que el navegador manda solo, y el
    // backend solo la acepta con esta cabecera: un formulario de otro sitio
    // no puede ponerla. Ver TokenDesdeCookie en el backend.
    'X-Requested-With': 'XMLHttpRequest',
  },
});

/**
 * Una subida de archivo no es JSON.
 *
 * Con la cabecera JSON por defecto, axios convierte el `FormData` en JSON: el
 * archivo sale como `{}` y el backend responde «debe ser un archivo». Cada
 * servicio tenía que acordarse de pedir `multipart/form-data`, y seis veces no
 * se hizo: el Portal, el PDF del contrato (#844), los memorandos de baja y de
 * custodia, los adjuntos de comunicados y la declaración juramentada. Sin
 * cabecera, la pone el navegador, con el límite (`boundary`) que separa las
 * partes.
 */
api.interceptors.request.use((config) => {
  if (config.data instanceof FormData) config.headers.delete('Content-Type')
  return config
})

/**
 * El 401 del login no es una sesión caducada: es una contraseña mal escrita.
 *
 * Se trataba igual que cualquier otro 401, así que un intento fallido
 * recargaba la pantalla de acceso. El aviso de credenciales incorrectas
 * apenas llegaba a verse, y se perdía el `next` —el permiso del QR al que se
 * venía—, de modo que al acertar la clave se acababa en el portal.
 */
const esIntentoDeLogin = (url: string | undefined) => url === '/auth/login'

/**
 * Una descarga pide `responseType: 'blob'`, y entonces el JSON de error del
 * backend también llega como Blob. `getApiErrorMessage` no encontraba ahí el
 * `mensaje` y caía en el de axios: «Request failed with status code 403», en
 * inglés, en cada descarga fallida (documento, declaración, acción de
 * personal, certificado). Se convierte de vuelta a objeto aquí, una vez.
 */
async function errorDeBlobAJson(error: { response?: { data?: unknown } }) {
  const data = error.response?.data
  if (!(data instanceof Blob) || !data.type.includes('json')) return
  try {
    error.response!.data = JSON.parse(await data.text())
  } catch {
    // No era JSON válido: se queda como vino y manda el mensaje de axios.
  }
}

api.interceptors.response.use(
  (response) => response,
  async (error) => {
    await errorDeBlobAJson(error);
    if (error.response?.status === 401 && !esIntentoDeLogin(error.config?.url)) {
      if (typeof window !== 'undefined') {
        useAuthStore.getState().clearAuth();
        if (window.location.pathname !== '/login' || !window.location.search.includes('logout=true')) {
          // Con recarga, y no con el router: la sesión caducó y la caché de
          // TanStack Query guarda datos de quien la tenía.
          // eslint-disable-next-line @next/next/no-location-assign-relative-destination
          window.location.href = '/login?logout=true';
        }
      }
    }
    return Promise.reject(error);
  }
);

export default api;
