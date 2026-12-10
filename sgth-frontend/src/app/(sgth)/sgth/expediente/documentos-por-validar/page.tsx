import type { Metadata } from 'next'
import { DocumentosPorValidarView } from '@/features/expediente/components/DocumentosPorValidarView'

export const metadata: Metadata = {
  title: 'Documentos por validar',
  description: 'La cédula y la papeleta que los servidores entregan desde el Portal, a la espera de Talento Humano',
}

interface Props {
  /** `?servidor=` deja solo las de un servidor: es el enlace de su expediente. */
  searchParams: Promise<{ servidor?: string }>
}

export default async function DocumentosPorValidarPage({ searchParams }: Props) {
  const { servidor } = await searchParams
  const servidorId = Number(servidor)

  return <DocumentosPorValidarView servidorId={Number.isInteger(servidorId) && servidorId > 0 ? servidorId : null} />
}
