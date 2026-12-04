import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import {
  ROTULO_GO_NO_GO, ROTULO_NIVEL_RISCO, ROTULO_STATUS_QA, type NivelRisco, type ResumoAnaliseCasoFlow, type StatusQaCaso, type SugestaoGoNoGo, type TipoRelease,
} from '../../types';

export const TipoReleaseBadge = ({ tipo }: { tipo: TipoRelease | string }) => (
  <span className={`badge badge-${tipo}`}>{tipo === 'hotfix' ? 'Hotfix' : tipo === 'release' ? 'Release' : 'Outro'}</span>
);

export const GoNoGoBadge = ({ valor, prefixo }: { valor: SugestaoGoNoGo | null | undefined; prefixo?: string }) =>
  valor ? <span className={`badge badge-gonogo-${valor}`}>{prefixo}{ROTULO_GO_NO_GO[valor]}</span> : null;

export const StatusQaBadge = ({ status }: { status: StatusQaCaso }) => <span className={`badge qa-${status}`}>{ROTULO_STATUS_QA[status]}</span>;

export const RiscoBadge = ({ nivel }: { nivel: NivelRisco | null | undefined }) =>
  nivel ? <span className={`badge badge-risco-${nivel}`}>Risco {ROTULO_NIVEL_RISCO[nivel].toLowerCase()}</span> : null;

/** Badges de análise de commit de um caso do Flow. */
export function BadgesAnalise({ analises, arquivos }: { analises: ResumoAnaliseCasoFlow | null; arquivos?: number }) {
  if (!analises || analises.sem_commit) return <span className="badge badge-aviso" title="Nenhuma análise de commit registrada">Sem análise de commit</span>;
  return (
    <div className="badges-linha">
      {analises.tem_migration && (
        <span className={`badge badge-migration ${analises.migration_destrutiva ? 'destrutiva' : ''}`}>
          {analises.migration_destrutiva ? 'Migration destrutiva' : 'Migration'}
        </span>
      )}
      {analises.altera_regra_critica && <span className="badge badge-critico">Regra crítica</span>}
      {arquivos !== undefined && arquivos > 0 && <span className="badge">{arquivos} arquivo(s)</span>}
      <RiscoBadge nivel={analises.risco_nivel} />
      {!analises.fatos_verificados && <span className="badge badge-aviso" title="O commit não foi encontrado no git local; sha e contagens vieram da IA">Fatos não verificados no git</span>}
    </div>
  );
}

export function BotaoCopiarTexto({ texto, rotulo = 'Copiar anotação', className = 'btn btn-pequeno' }: { texto: string; rotulo?: string; className?: string }) {
  const [estado, setEstado] = useState<'ocioso' | 'ok' | 'erro'>('ocioso');
  const copiar = async () => {
    let ok = false;
    try {
      await navigator.clipboard.writeText(texto);
      ok = true;
    } catch {
      const ta = document.createElement('textarea');
      ta.value = texto;
      document.body.appendChild(ta);
      ta.select();
      try { ok = document.execCommand('copy'); } catch { ok = false; }
      ta.remove();
    }
    setEstado(ok ? 'ok' : 'erro');
    setTimeout(() => setEstado('ocioso'), 1800);
  };
  const Icone = estado === 'ok' ? Check : Copy;
  return (
    <button type="button" className={className} onClick={copiar}>
      <Icone size={14} /> {estado === 'ok' ? 'Copiado!' : estado === 'erro' ? 'Falhou' : rotulo}
    </button>
  );
}

export const pct = (v: number | null | undefined) => (v === null || v === undefined ? '—' : `${v}%`);
export const dataHora = (v: string | null | undefined) => (v ? new Date(v).toLocaleString('pt-BR') : '—');
