import { CalendarClock } from 'lucide-react';
import type { RegraResumo } from '../types';

const formatar = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString('pt-BR');

/** Data de entrega com destaque: atrasada (vermelho), até 7 dias (âmbar), demais (neutro). */
export function EntregaBadge({ regra, compacto }: { regra: Pick<RegraResumo, 'data_entrega' | 'dias_para_entrega' | 'entrega_atrasada' | 'status'>; compacto?: boolean }) {
  if (!regra.data_entrega) return <span className="muted pequeno">—</span>;

  const dias = regra.dias_para_entrega ?? 0;
  const aprovada = regra.status === 'aprovada';
  const classe = regra.entrega_atrasada ? 'entrega-atrasada' : !aprovada && dias <= 7 ? 'entrega-proxima' : 'entrega-ok';
  const detalhe = aprovada
    ? 'aprovada'
    : regra.entrega_atrasada
      ? `atrasada ${-dias} dia(s)`
      : dias === 0 ? 'hoje' : `em ${dias} dia(s)`;

  return (
    <span className={`badge ${classe}`} title={`Entrega prevista: ${formatar(regra.data_entrega)}`}>
      <CalendarClock size={13} />
      {formatar(regra.data_entrega)}
      {!compacto && <small>· {detalhe}</small>}
    </span>
  );
}
