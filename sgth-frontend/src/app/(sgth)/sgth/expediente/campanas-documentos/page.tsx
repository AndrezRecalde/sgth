import type { Metadata } from 'next'
import { CampanasDocumentosView } from '@/features/expediente/components/CampanasDocumentosView'

export const metadata: Metadata = {
  title: 'Campañas de documentos',
  description: 'Talento Humano pide a los servidores su cédula y su papeleta de votación desde el Portal',
}

export default function CampanasDocumentosPage() {
  return <CampanasDocumentosView />
}
