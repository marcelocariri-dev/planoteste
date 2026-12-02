import { Check, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ApiError } from '../api/client';
import { planoTesteApi } from '../api/planoTesteApi';
import { renderizarMarkdown } from '../lib/markdown';
import { ROTULO_RASTREABILIDADE, type CriterioAceite, type PlanoDetalhe } from '../types';

const ROTULO_STATUS: Record<CriterioAceite['status'], string> = { pendente: 'Pendente', atendido: 'Atendido', nao_atendido: 'Não atendido' };

export function CorrecaoCard({ plano, onAlterado }: { plano: PlanoDetalhe; onAlterado: () => void }) {
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const analiseHtml = useMemo(() => (plano.analise ? renderizarMarkdown(plano.analise) : ''), [plano.analise]);
  const v = plano.veredito;
  const rastreio = Object.entries(plano.rastreabilidade ?? {}).filter(([, valor]) => valor);

  const avaliar = async (c: CriterioAceite, atendido: boolean) => {
    const evidencia = window.prompt(
      `${atendido ? 'Atendido' : 'Não atendido'}: ${c.codigo}\nEvidência (opcional):`,
      c.evidencia ?? '',
    );
    if (evidencia === null) return;
    setOcupado(true);
    try {
      await planoTesteApi.avaliarCriterios(plano.id, [{ codigo: c.codigo, atendido, evidencia: evidencia.trim() || null }]);
      setErro('');
      onAlterado();
    } catch (e) {
      setErro(e instanceof ApiError ? e.message : 'Erro ao avaliar o critério.');
    } finally {
      setOcupado(false);
    }
  };

  return (
    <>
      <section className="painel correcao-card">
        <div className="linha-entre">
          <div>
            <h2 className="painel-titulo">Validação de correção</h2>
            <p className="painel-sub" style={{ marginBottom: 14 }}>
              <span className="badge">{plano.referencia_externa}</span>{' '}
              {plano.origem_externa_rotulo && <span className="badge">{plano.origem_externa_rotulo}</span>}{' '}
              {plano.etapa_rotulo && <span className="chip">{plano.etapa_rotulo}</span>}
            </p>
          </div>
          {v && (
            <div className={`veredito veredito-${v.valor}`}>
              <small>Veredito</small>
              <strong>{v.rotulo}</strong>
            </div>
          )}
        </div>
        {v && (
          <p className="muted" style={{ margin: '0 0 12px' }}>
            Critérios: {v.resumo.atendidos} atendido(s), {v.resumo.nao_atendidos} não atendido(s), {v.resumo.pendentes} pendente(s) de {v.resumo.criterios_total}
            {' · '}Casos: {v.resumo.casos_passou} passou, {v.resumo.casos_falhou} falhou, {v.resumo.casos_bloqueado} bloqueado, {v.resumo.casos_nao_executado} não executado
          </p>
        )}
        {plano.parecer && <p><strong>Parecer da IA:</strong> {plano.parecer}</p>}
        {rastreio.length > 0 && (
          <dl className="rastreio">
            {rastreio.map(([k, valor]) => (
              <div key={k}><dt>{ROTULO_RASTREABILIDADE[k] ?? k}</dt><dd>{valor}</dd></div>
            ))}
          </dl>
        )}
      </section>

      {analiseHtml && (
        <section className="painel" style={{ marginTop: 16 }}>
          <h2 className="painel-titulo">Análise da IA</h2>
          <div className="markdown" dangerouslySetInnerHTML={{ __html: analiseHtml }} />
        </section>
      )}

      <section className="painel" style={{ margin: '16px 0' }}>
        <h2 className="painel-titulo">Critérios de aceite</h2>
        <p className="painel-sub">A correção só é aprovada quando todos os critérios forem atendidos e todos os casos passarem.</p>
        {erro && <div className="alerta erro">{erro}</div>}
        {plano.criterios_aceite.length === 0 && <p className="muted">Nenhum critério registrado.</p>}
        <ul className="criterios">
          {plano.criterios_aceite.map((c) => (
            <li key={c.codigo} className={`criterio criterio-${c.status}`}>
              <div className="criterio-topo">
                <strong>{c.codigo}</strong>
                <span className={`badge criterio-badge-${c.status}`}>{ROTULO_STATUS[c.status]}</span>
                <span className="criterio-desc">{c.descricao}</span>
                <div className="acoes-linha">
                  <button className="btn btn-pequeno" disabled={ocupado} onClick={() => avaliar(c, true)}><Check size={14} /> Atendido</button>
                  <button className="btn btn-pequeno btn-perigo" disabled={ocupado} onClick={() => avaliar(c, false)}><X size={14} /> Não atendido</button>
                </div>
              </div>
              {c.evidencia && <p className="criterio-evidencia pre">Evidência: {c.evidencia}</p>}
              {c.avaliado_em && (
                <small className="muted">Avaliado por {c.avaliado_por ?? '—'} em {new Date(c.avaliado_em).toLocaleString('pt-BR')}</small>
              )}
            </li>
          ))}
        </ul>
      </section>
    </>
  );
}
