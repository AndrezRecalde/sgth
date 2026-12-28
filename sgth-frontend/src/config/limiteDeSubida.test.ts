import { describe, expect, it } from 'vitest'
import { FOTOS_POR_TANDA, PESO_MAXIMO_FOTO_MB } from '@/features/comunicacion/constants/resultadosCarga'
import { ADJUNTOS_TICKET } from '@/features/helpdesk/constants/estados'
import { INFORME_PROVEEDOR } from '@/features/helpdesk/constants/proveedor'
import nextConfig from '../../next.config'

/**
 * Lo que pasa de este tope no llega a Laravel: Next reenvía la petición
 * cortada y se queda sin respuesta, sin un mensaje que lo explique. Si una
 * pantalla empieza a aceptar archivos más grandes, el tope sube con ella.
 */
describe('tope de lo que Next reenvía a Laravel', () => {
  const tope = Number(String(nextConfig.experimental?.proxyClientMaxBodySize).replace('mb', ''))

  it.each([
    ['una tanda de la carga masiva de fotos', FOTOS_POR_TANDA * PESO_MAXIMO_FOTO_MB],
    ['el informe técnico del proveedor', INFORME_PROVEEDOR.maxMb],
    ['un adjunto de un ticket', ADJUNTOS_TICKET.maxMb],
  ])('deja pasar %s', (_, mb) => {
    // Estrictamente mayor: el formulario pesa algo más que sus archivos.
    expect(tope).toBeGreaterThan(mb)
  })
})
