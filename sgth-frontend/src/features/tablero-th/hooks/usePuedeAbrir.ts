import { puedeAbrirPantalla, rolesDelMenu } from '@/config/nav'
import { useAuthStore } from '@/store/auth.store'

/**
 * ¿Puede quien mira abrir la pantalla a la que lleva una cifra? Con la misma
 * regla que la guarda del shell (`puedeAbrirPantalla`): el Inicio no ofrece un
 * enlace que termine en «No tiene acceso».
 */
export function usePuedeAbrir(): (href: string) => boolean {
  const usuario = useAuthStore((s) => s.usuario)
  const permisos = usuario?.permisos ?? []
  const roles = rolesDelMenu(usuario)

  return (href) => puedeAbrirPantalla('sgth', href.split('?')[0], permisos, roles)
}
