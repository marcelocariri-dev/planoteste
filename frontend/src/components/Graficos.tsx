import type { ReactNode } from 'react';
import type { Resumo } from '../types';

export const COR = {
  passou: 'var(--passou)',
  falhou: 'var(--falhou)',
  bloqueado: 'var(--bloqueado)',
  nao_executado: 'var(--nao-exec)',
  nao_executado_legenda: 'var(--nao-exec-legenda)',
};

export interface Segmento {
  chave: string;
  valor: number;
  cor: string;
}

/** Segmentos padrão de um resumo de execução. */
export const segmentosDoResumo = (r: Pick<Resumo, 'passou' | 'falhou' | 'bloqueado' | 'nao_executado'>): Segmento[] => [
  { chave: 'passou', valor: r.passou, cor: COR.passou },
  { chave: 'falhou', valor: r.falhou, cor: COR.falhou },
  { chave: 'bloqueado', valor: r.bloqueado, cor: COR.bloqueado },
  { chave: 'nao_executado', valor: r.nao_executado, cor: COR.nao_executado },
];

/** Gráfico de rosca em SVG (sem dependências). */
export function Rosca({ segmentos, tamanho = 210, espessura = 28, centro }: {
  segmentos: Segmento[]; tamanho?: number; espessura?: number; centro?: ReactNode;
}) {
  const r = (tamanho - espessura) / 2;
  const circ = 2 * Math.PI * r;
  const total = segmentos.reduce((s, x) => s + x.valor, 0);
  let acumulado = 0;

  return (
    <div className="rosca" style={{ width: tamanho, height: tamanho }}>
      <svg width={tamanho} height={tamanho} viewBox={`0 0 ${tamanho} ${tamanho}`} role="img">
        <circle cx={tamanho / 2} cy={tamanho / 2} r={r} fill="none" stroke={COR.nao_executado} strokeWidth={espessura} />
        {total > 0 &&
          segmentos.filter((s) => s.valor > 0 && s.chave !== 'nao_executado').map((s) => {
            const comprimento = (s.valor / total) * circ;
            const el = (
              <circle
                key={s.chave}
                cx={tamanho / 2}
                cy={tamanho / 2}
                r={r}
                fill="none"
                stroke={s.cor}
                strokeWidth={espessura}
                strokeDasharray={`${comprimento} ${circ - comprimento}`}
                strokeDashoffset={-acumulado}
              />
            );
            acumulado += comprimento;
            return el;
          })}
      </svg>
      {centro && <div className="rosca-centro">{centro}</div>}
    </div>
  );
}

/** Barra horizontal empilhada (passou / falhou / bloqueado / não executado). */
export function BarraEmpilhada({ segmentos, fina, total }: { segmentos: Segmento[]; fina?: boolean; total?: number }) {
  const soma = total ?? segmentos.reduce((s, x) => s + x.valor, 0);
  return (
    <div className={`barra-empilhada ${fina ? 'fina' : ''}`}>
      {soma > 0 &&
        segmentos.filter((s) => s.valor > 0).map((s) => (
          <span key={s.chave} style={{ width: `${(s.valor / soma) * 100}%`, background: s.cor }} title={`${s.chave}: ${s.valor}`} />
        ))}
    </div>
  );
}

export function LegendaResultados() {
  return (
    <div className="legenda">
      <span><i className="quadrado" style={{ background: COR.passou }} /> Passou</span>
      <span><i className="quadrado" style={{ background: COR.falhou }} /> Falhou</span>
      <span><i className="quadrado" style={{ background: COR.bloqueado }} /> Bloqueado</span>
      <span><i className="quadrado" style={{ background: COR.nao_executado, outline: `1px solid ${COR.nao_executado_legenda}` }} /> Não executado</span>
    </div>
  );
}

export const percentual = (parte: number, total: number) => (total ? Math.round((parte / total) * 100) : 0);
