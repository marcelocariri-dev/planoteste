import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import { copiarCasos, type CasoCopiavel } from '../lib/casoTexto';

interface Props {
  casos: CasoCopiavel[];
  rotulo?: string;
  /** só ícone (para linhas de tabela) */
  icone?: boolean;
  className?: string;
}

export function BotaoCopiarCaso({ casos, rotulo = 'Copiar', icone = false, className = '' }: Props) {
  const [estado, setEstado] = useState<'ocioso' | 'ok' | 'erro'>('ocioso');

  const copiar = async (e: React.MouseEvent) => {
    e.preventDefault();
    e.stopPropagation();
    const ok = await copiarCasos(casos);
    setEstado(ok ? 'ok' : 'erro');
    setTimeout(() => setEstado('ocioso'), 1800);
  };

  const texto = estado === 'ok' ? 'Copiado!' : estado === 'erro' ? 'Falhou' : rotulo;
  const Icone = estado === 'ok' ? Check : Copy;
  return icone ? (
    <button type="button" className={`btn-icone ${className}`} title={casos.length > 1 ? 'Copiar casos formatados' : 'Copiar caso formatado'} onClick={copiar} disabled={casos.length === 0}>
      <Icone size={18} />
    </button>
  ) : (
    <button type="button" className={`btn btn-pequeno ${className}`} onClick={copiar} disabled={casos.length === 0}>
      <Icone size={13} /> {texto}
    </button>
  );
}
