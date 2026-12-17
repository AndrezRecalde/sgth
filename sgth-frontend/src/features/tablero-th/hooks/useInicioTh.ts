import { useQuery } from '@tanstack/react-query'
import { inicioThService } from '../services/inicioThService'

/** Claves de consulta del Inicio de Talento Humano (regla 08). */
export const clavesInicioTh = {
  inicio: ['sgth', 'inicio'] as const,
}

/**
 * El Inicio de Talento Humano. Se refresca cada dos minutos: las bandejas
 * cambian durante la jornada, y el backend no las guarda en caché.
 */
export function useInicioTh() {
  return useQuery({ queryKey: clavesInicioTh.inicio, queryFn: inicioThService.obtener, refetchInterval: 120_000 })
}
