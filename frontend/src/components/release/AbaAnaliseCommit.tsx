import { useMemo, useState } from 'react';
import { casoFlowApi } from '../../api/releaseApi';
import { mensagemErro } from '../../api/client';
import { renderizarMarkdown } from '../../lib/markdown';
import type { AnaliseCommit, CasoFlow, FatosCommitLocal } from '../../types';
import { RiscoBadge, dataHora } from './BadgesRelease';

function CardAnalise({ a }: { a: AnaliseCommit }) {
  const html = useMemo(() => (a.resumo_brainiac ? renderizarMarkdown(a.resumo_brainiac) : ''), [a.resumo_brainiac]);
  return (
    <div className="painel" style={{ padding: 18, background: 'var(--superficie-2)' }}>
      <div className="badges-linha" style={{ marginBottom: 8 }}>
        <span className="badge">{a.repositorio}</span>
        {a.sha_curto && <code>{a.sha_curto}</code>}
        {a.branch && <span className="badge">{a.branch}</span>}
        {a.tem_migration && <span className={`badge badge-migration ${a.migration_destrutiva ? 'destrutiva' : ''}`}>{a.migration_destrutiva ? 'Migration destrutiva' : 'Migration'}</span>}
        {a.altera_regra_critica && <span className="badge badge-critico">Regra crítica</span>}
        <span className="badge">{a.arquivos_qtde} arquivo(s) +{a.linhas_adicionadas}/−{a.linhas_removidas}</span>
        <RiscoBadge nivel={a.risco_nivel} />
        {!a.fatos_verificados && <span className="badge badge-aviso">Fatos não verificados no git</span>}
      </div>
      {a.mensagem && <p className="pre" style={{ margin: '0 0 6px' }}>{a.mensagem}</p>}
      <p className="muted" style={{ margin: 0, fontSize: 13 }}>{[a.autor, a.data_commit && dataHora(a.data_commit), a.modulos_afetados.length > 0 && `Módulos: ${a.modulos_afetados.join(', ')}`].filter(Boolean).join(' · ')}</p>
      {a.risco_justificativa && <p className="muted" style={{ fontSize: 13 }}>Risco {a.risco_probabilidade}×{a.risco_impacto}: {a.risco_justificativa}</p>}

      {a.arquivos.length > 0 && (
        <details className="detalhes-expansivel">
          <summary>Arquivos ({a.arquivos.length})</summary>
          <div className="tabela-rolavel">
            <table className="tabela">
              <tbody>
                {a.arquivos.map((f) => (
                  <tr key={f.caminho}>
                    <td><code>{f.caminho}</code></td>
                    <td>
                      {f.migration && <span className="badge badge-migration">migration</span>}{' '}
                      {f.critico && <span className="badge badge-critico" title={f.motivo_critico ?? undefined}>crítico</span>}
                    </td>
                    <td className="muted">{f.adicionadas !== undefined ? `+${f.adicionadas}/−${f.removidas ?? 0}` : ''}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </details>
      )}
      {a.migrations.length > 0 && (
        <details className="detalhes-expansivel" open>
          <summary>Migrations ({a.migrations.length})</summary>
          <ul className="criterios">
            {a.migrations.map((m) => (
              <li key={m.caminho}><code>{m.caminho}</code>: {m.operacoes.join(', ') || '—'} {m.destrutiva && <span className="badge badge-migration destrutiva">destrutiva</span>}</li>
            ))}
          </ul>
        </details>
      )}
      {a.regras_criticas.length > 0 && (
        <details className="detalhes-expansivel" open>
          <summary>Regras críticas ({a.regras_criticas.length})</summary>
          <ul className="criterios">
            {a.regras_criticas.map((r, i) => (
              <li key={i}>{r.descricao}{r.arquivo && <> <code>{r.arquivo}</code></>}{r.motivo && <span className="muted"> · {r.motivo}</span>}{r.fonte && <span className="muted"> · fonte: {r.fonte}</span>}</li>
            ))}
          </ul>
        </details>
      )}
      {(html || a.brainiac_documentos.length > 0) && (
        <details className="detalhes-expansivel">
          <summary>Resumo do Brainiac</summary>
          {html && <div className="markdown" dangerouslySetInnerHTML={{ __html: html }} />}
          {a.brainiac_documentos.length > 0 && (
            <ul className="criterios">
              {a.brainiac_documentos.map((d, i) => (
                <li key={i}>{d.titulo ?? d.path ?? d.document_id} <span className="muted">{d.revision_id && `revisão ${d.revision_id}`}{d.document_id && ` · doc ${d.document_id}`}</span></li>
              ))}
            </ul>
          )}
        </details>
      )}
      {a.criterios_sugeridos.length > 0 && (
        <details className="detalhes-expansivel">
          <summary>Critérios sugeridos ({a.criterios_sugeridos.length})</summary>
          <ul className="criterios">{a.criterios_sugeridos.map((c, i) => <li key={i}>{typeof c === 'string' ? c : `${c.codigo ? `${c.codigo}: ` : ''}${c.descricao}`}</li>)}</ul>
        </details>
      )}
      {a.areas_regressao.length > 0 && (
        <details className="detalhes-expansivel">
          <summary>Áreas de regressão ({a.areas_regressao.length})</summary>
          <ul className="criterios">{a.areas_regressao.map((r, i) => <li key={i}>{r}</li>)}</ul>
        </details>
      )}
    </div>
  );
}

export function AbaAnaliseCommit({ casosFlow, analises }: { casosFlow: CasoFlow[]; analises: AnaliseCommit[] }) {
  const [local, setLocal] = useState<Record<number, FatosCommitLocal | 'carregando'>>({});
  const [erro, setErro] = useState('');

  const verLocal = async (id: number) => {
    setLocal((l) => ({ ...l, [id]: 'carregando' }));
    try {
      const r = await casoFlowApi.commitLocal(id);
      setLocal((l) => ({ ...l, [id]: r }));
      setErro('');
    } catch (e) {
      setLocal((l) => { const n = { ...l }; delete n[id]; return n; });
      setErro(mensagemErro(e, 'Erro ao consultar o git local.'));
    }
  };

  if (casosFlow.length === 0) return <div className="vazio"><p>Nenhum caso do Flow nesta release.</p></div>;
  return (
    <>
      {erro && <div className="alerta erro">{erro}</div>}
      {casosFlow.map((c) => {
        const minhas = analises.filter((a) => a.caso_flow_id === c.id);
        const l = local[c.id];
        return (
          <section key={c.id} className="painel">
            <div className="linha-entre">
              <h2 className="painel-titulo">#{c.numero} · {c.resumo}</h2>
              <button className="btn btn-pequeno" disabled={l === 'carregando'} onClick={() => verLocal(c.id)}>{l === 'carregando' ? 'Consultando…' : 'Ver commit local'}</button>
            </div>
            <p className="painel-sub" />
            {minhas.length === 0 && <div className="alerta aviso">Nenhuma análise de commit registrada para este caso. Peça ao Claude para analisar o commit (ferramenta registrar_analise_commit).</div>}
            {minhas.map((a, i) => <CardAnalise key={a.id ?? i} a={a} />)}
            {l && l !== 'carregando' && (
              <>
                <h4>Git local (ao vivo)</h4>
                {l.avisos.map((x, i) => <div key={i} className="alerta aviso">{x}</div>)}
                {l.commits.length === 0 && l.avisos.length === 0 && <p className="muted">Nenhum commit encontrado.</p>}
                {l.commits.map((a, i) => <CardAnalise key={i} a={a} />)}
              </>
            )}
          </section>
        );
      })}
    </>
  );
}
