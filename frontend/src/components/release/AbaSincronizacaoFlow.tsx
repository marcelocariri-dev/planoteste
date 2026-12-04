import { ExternalLink, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { sincronizacaoApi } from '../../api/releaseApi';
import { mensagemErro } from '../../api/client';
import { ROTULO_STATUS_QA, type SincronizacaoFlow } from '../../types';
import { BotaoCopiarTexto, StatusQaBadge, dataHora } from './BadgesRelease';

const ABERTAS = ['pendente', 'processando', 'erro'];

/** O writer manual devolve um aviso "aplique manualmente" em ultimo_erro: mostrar como aviso, não como erro. */
const ehAviso = (s: SincronizacaoFlow) => !!s.ultimo_erro && (/manual/i.test(s.ultimo_erro) || s.situacao === 'pendente');

export function AbaSincronizacaoFlow({ planoId, onAlterado }: { planoId: number; onAlterado: () => void }) {
  const [itens, setItens] = useState<SincronizacaoFlow[]>([]);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);

  const carregar = useCallback(
    () => sincronizacaoApi.listar({ plano_id: planoId }).then((l) => { setItens(l); setErro(''); }).catch((e) => setErro(mensagemErro(e, 'Erro ao carregar a sincronização.'))),
    [planoId],
  );
  useEffect(() => { carregar(); }, [carregar]);

  const agir = async (fn: () => Promise<unknown>) => {
    setOcupado(true);
    try { await fn(); await carregar(); onAlterado(); } catch (e) { setErro(mensagemErro(e)); } finally { setOcupado(false); }
  };

  const abertas = itens.filter((s) => ABERTAS.includes(s.situacao));
  const historico = itens.filter((s) => !ABERTAS.includes(s.situacao));

  return (
    <>
      <div className="alerta aviso">
        O SoftFlow ainda não permite alterar status nem anotar via integração. Aplique a alteração manualmente no Flow (copie a anotação, abra o caso)
        e depois marque aqui como aplicado.
      </div>
      {erro && <div className="alerta erro">{erro}</div>}

      <section className="painel">
        <div className="linha-entre">
          <h2 className="painel-titulo">Pendentes ({abertas.length})</h2>
          <button className="btn btn-pequeno" disabled={ocupado} onClick={() => agir(() => sincronizacaoApi.processar(planoId))}><RefreshCw size={14} /> Processar agora</button>
        </div>
        {abertas.length === 0 && <p className="muted">Nada pendente no Flow.</p>}
        {abertas.map((s) => (
          <div key={s.id} className="caso-flow-card" style={{ marginTop: 12 }}>
            <div className="linha-entre">
              <div className="badges-linha">
                <strong>Caso #{s.numero_caso}</strong>
                <StatusQaBadge status={s.status_qa} />
                {s.status_flow_destino && <span className="badge">Flow → {s.status_flow_destino}</span>}
                <span className={`badge ${s.situacao === 'erro' ? 'resultado-falhou' : 'badge-aviso'}`}>{s.situacao_rotulo}</span>
                <span className="muted">{dataHora(s.criado_em)}{s.solicitado_por && ` · ${s.solicitado_por}`}</span>
              </div>
            </div>
            {s.ultimo_erro && <div className={`alerta ${ehAviso(s) ? 'aviso' : 'erro'}`} style={{ margin: '10px 0 0' }}>{s.ultimo_erro}</div>}
            <div className="anotacao-bloco">{s.anotacao}</div>
            <div className="acoes">
              <BotaoCopiarTexto texto={s.anotacao} />
              <a className="btn btn-pequeno" href={s.url} target="_blank" rel="noreferrer"><ExternalLink size={14} /> Abrir caso no Flow</a>
              <button className="btn btn-pequeno btn-primario" disabled={ocupado} onClick={() => agir(() => sincronizacaoApi.marcar(s.id, 'manual', 'Aplicado manualmente no Flow'))}>Marcar como aplicado no Flow</button>
              <button className="btn btn-pequeno btn-perigo" disabled={ocupado} onClick={() => { if (window.confirm('Descartar esta alteração pendente?')) agir(() => sincronizacaoApi.marcar(s.id, 'descartado')); }}>Descartar</button>
            </div>
          </div>
        ))}
      </section>

      <section className="painel">
        <h2 className="painel-titulo">Histórico</h2>
        {historico.length === 0 ? <p className="muted">Sem histórico ainda.</p> : (
          <table className="tabela">
            <thead><tr><th>Caso</th><th>Status QA</th><th>Situação</th><th>Por</th><th>Quando</th></tr></thead>
            <tbody>
              {historico.map((s) => (
                <tr key={s.id}>
                  <td><a className="link" href={s.url} target="_blank" rel="noreferrer">#{s.numero_caso}</a></td>
                  <td>{ROTULO_STATUS_QA[s.status_qa]}</td>
                  <td>{s.situacao_rotulo}</td>
                  <td className="muted">{s.sincronizado_por ?? s.solicitado_por ?? '—'}</td>
                  <td className="muted">{dataHora(s.sincronizado_em ?? s.criado_em)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </section>
    </>
  );
}
