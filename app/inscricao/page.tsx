import type { Metadata } from 'next';
import Inscricao from '@/components/inscricao';

export const metadata: Metadata = {
  title: 'Inscrição | Cabeleireiro Científico Formulador',
  description: 'Garanta sua vaga no Curso Cabeleireiro Científico Formulador. Pagamento seguro via Mercado Pago.',
};

export default function InscricaoPage() {
  return <Inscricao />;
}
