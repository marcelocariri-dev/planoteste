import { ExternalLink, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { casoFlowApi } from '../../api/releaseApi';
import { mensagemErro } from '../../api/client';
import { PrioridadeBadge, ResultadoBadge } from '../Badges';
import { Modal } from '../Modal';
import { ROTULO_STATUS_QA, type Caso, type CasoFlow, type ResultadoAlterarStatus, type StatusQaCaso } from '../../types';
import { BadgesAnalise, BotaoCopiarTexto, RiscoBadge, StatusQaBadge } from './BadgesRelease';
import { CriteriosCasoFlow } from './CriteriosCasoFlow';

type Destino = Exclude<StatusQaCaso, 'pendente'>;
const DESTINOS: Destino[] = ['em_teste', 'aprovado', 'reprovado', 'bloqueado'];

export function AbaCasosFlow({ casosFlow, casosTeste, concluido, onAlterado, onExecutar }: {
  casosFlow: CasoFlow[]; casosTeste: Caso[]; concluido: boolean; onAlterado: () => void; onExecutar: (casoId: number) => void;
}) {
  const [alvo, setAlvo] = useState<{ caso: CasoFlow; status: Destino } | null>(null);
  const [filtro, setFiltro] = useState<StatusQaCaso | ''>('');
  const lista = filtro ? casosFlow.filter((c) => c.status_qa === filtro) : casosFlow;

  return (
    <>
      <div className="acoes" style={{ marginBottom: 14 }}>
        <span className="muted">Status de QA</span>
        <select value={filtro} onChange={(e) => setFiltro(e.target.value as StatusQaCaso | '')} style={{ width: 200 }}>
          <option value="">Todos</option>
          {(Object.keys(ROTULO_STATUS_QA) as StatusQaCaso[]).map((s) => <option key={s} value={s}>{ROTULO_STATUS_QA[s]}</option>)}
        </select>
        <span className="muted">{lista.length} de {casosFlow.length} caso(s)</span>
      </div>

      {casosFlow.length === 0 && <div className="vazio"><p>Nenhum caso do Flow importado. Peça ao Claude: <code>/planejar_release 3.07.02</code></p></div>}

      {lista.map((c) => {
        const meus = casosTeste.filter((t) => t.caso_flow_id === c.id);
        return (
          <article key={c.id} className="caso-flow-card">
            <header>
              <div style={{ minWidth: 0 }}>
                <h3>
                  {c.url ? <a className="link" href={c.url} target="_blank" rel="noreferrer">#{c.numero} <ExternalLink size={13} /></a> : <>#{c.numero}</>} · {c.resumo}
                </h3>
                <p className="muted" style={{ margin: '0 0 8px', fontSize: 13 }}>
                  {[c.modulo_flow, c.dev && `Dev: ${c.dev}`, c.importancia && `Importância: ${c.importancia}`].filter(Boolean).join(' · ')}
                </p>
                <div className="badges-linha">
                  <span className="badge" title="Status no Flow">Flow: {c.status_flow ?? '—'}</span>
                  <StatusQaBadge status={c.status_qa} />
                  {c.veredito && <span className="badge">{c.veredito.rotulo}</span>}
                  {c.pendente_no_flow && <span className="badge badge-aviso" title="Alteração aguardando aplicação manual no Flow"><RefreshCw size={12} /> Pendente no Flow</span>}
                  {c.defeitos_abertos > 0 && <span className="badge resultado-falhou">{c.defeitos_abertos} defeito(s) aberto(s)</span>}
                </div>
                <div style={{ marginTop: 8 }}><BadgesAnalise analises={c.analises} /></div>
              </div>
              {!concluido && (
                <select value="" onChange={(e) => e.target.value && setAlvo({ caso: c, status: e.target.value as Destino })} style={{ width: 170 }} aria-label="Mudar status de QA">
                  <option value="">Mudar status QA…</option>
                  {DESTINOS.filter((d) => d !== c.status_qa).map((d) => <option key={d} value={d}>{ROTULO_STATUS_QA[d]}</option>)}
                </select>
              )}
            </header>
            <details className="detalhes-expansivel">
              <summary>Critérios de aceite ({c.criterios_aceite.length}) e casos de teste ({meus.length})</summary>
              <h4>Critérios de aceite</h4>
              <CriteriosCasoFlow caso={c} casosTeste={meus} onAlterado={onAlterado} somenteLeitura={concluido} />
              <h4>Casos de teste</h4>
              {meus.length === 0 ? <p className="muted">Nenhum caso de teste ligado a este caso do Flow.</p> : (
                <table className="tabela">
                  <thead><tr><th>#</th><th>Título</th><th>Tipo</th><th>Risco</th><th>Prioridade</th><th>Resultado</th><th /></tr></thead>
                  <tbody>
                    {meus.map((t) => (
                      <tr key={t.id}>
                        <td className="muted">{t.ordem}</td>
                        <td>{t.titulo}</td>
                        <td>{t.tipo_teste_rotulo ?? '—'}</td>
                        <td><RiscoBadge nivel={t.risco_nivel} /></td>
                        <td><PrioridadeBadge prioridade={t.prioridade} /></td>
                        <td><ResultadoBadge resultado={t.resultado_atual} /></td>
                        <td className="th-direita"><button className="btn btn-pequeno" onClick={() => onExecutar(t.id)}>{concluido ? 'Ver' : 'Executar'}</button></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </details>
          </article>
        );
      })}

      {alvo && <ModalStatus caso={alvo.caso} status={alvo.status} onFechar={() => setAlvo(null)} onAlterado={onAlterado} />}
    </>
  );
}

function ModalStatus({ caso, status, onFechar, onAlterado }: { caso: CasoFlow; status: Destino; onFechar: () => void; onAlterado: () => void }) {
  const [comentario, setComentario] = useState('');
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);
  const [res, setRes] = useState<ResultadoAlterarStatus | null>(null);

  const confirmar = async () => {
    setSalvando(true); setErro('');
    try {
      setRes(await casoFlowApi.alterarStatus(caso.id, status, comentario.trim() || null));
      onAlterado();
    } catch (e) {
      setErro(mensagemErro(e, 'Erro ao alterar o status.'));
    } finally {
      setSalvando(false);
    }
  };

  return (
    <Modal titulo={`Caso #${caso.numero}: ${ROTULO_STATUS_QA[status]}`} subtitulo={caso.resumo} onFechar={onFechar} largo>
      {!res ? (
        <div className="form">
          {erro && <div className="alerta erro">{erro}</div>}
          <p className="muted">O status de QA muda aqui no plano de teste e a alteração do Flow fica pendente com uma anotação pronta para copiar.</p>
          <label className="campo"><span>Comentário (opcional)</span><textarea rows={3} value={comentario} onChange={(e) => setComentario(e.target.value)} autoFocus /></label>
          <footer className="form-acoes form-rodape">
            <button className="btn" onClick={onFechar}>Cancelar</button>
            <button className="btn btn-primario" disabled={salvando} onClick={confirmar}>{salvando ? 'Alterando…' : `Marcar como ${ROTULO_STATUS_QA[status].toLowerCase()}`}</button>
          </footer>
        </div>
      ) : (
        <div>
          <div className="alerta sucesso">Status de QA alterado para <strong>{ROTULO_STATUS_QA[status]}</strong>.{res.reaproveitada && ' (a mesma alteração já estava pendente)'}</div>
          {res.sincronizacao.ultimo_erro && <div className="alerta aviso">{res.sincronizacao.ultimo_erro}</div>}
          <p>Aplique no Flow{res.sincronizacao.status_flow_destino ? <> (status destino: <strong>{res.sincronizacao.status_flow_destino}</strong>)</> : ''} com esta anotação:</p>
          <div className="anotacao-bloco">{res.anotacao}</div>
          <div className="acoes">
            <BotaoCopiarTexto texto={res.anotacao} rotulo="Copiar anotação" className="btn btn-primario" />
            <a className="btn" href={res.sincronizacao.url} target="_blank" rel="noreferrer"><ExternalLink size={14} /> Abrir caso no Flow</a>
            <button className="btn" onClick={onFechar}>Fechar</button>
          </div>
        </div>
      )}
    </Modal>
  );
}
