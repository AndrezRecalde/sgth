import type { Metadata } from 'next'
import { DocumentosPorValidarView } from '@/features/expediente/components/DocumentosPorValidarView'

export const metadata: Metadata = {
  title: 'Documentos por validar',
  description: 'La cédula y la papeleta que los servidores entregan desde el Portal, a la espera de Talento Humano',
}

export default function DocumentosPorValidarPage() {
  return <DocumentosPorValidarView />
}
