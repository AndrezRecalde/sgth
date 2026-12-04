import { useAuthStore } from '@/store/auth.store'

const SIN_PERMISOS: readonly string[] = []

/**
 * ¿Registra y cambia convenios, instituciones y modalidades? Solo Talento
 * Humano: el auditor entra a las mismas pantallas para consultar.
 *
 * Se suscribe a los permisos y no a `hasPermiso`, que es siempre la misma
 * función: con ella no se volvía a pintar al rehidratarse la sesión.
 */
export function usePuedeGestionarPasantias(): boolean {
  const permisos = useAuthStore((s) => s.usuario?.permisos ?? SIN_PERMISOS)
  return permisos.includes('gestionar-pasantias')
}

/** ¿Ve lo de Talento Humano, como los documentos? Talento Humano y el auditor; el tutor y el jefe, no. */
export function usePuedeVerPasantias(): boolean {
  const permisos = useAuthStore((s) => s.usuario?.permisos ?? SIN_PERMISOS)
  return permisos.includes('ver-pasantias')
}
