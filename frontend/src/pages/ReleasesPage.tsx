import { GitBranch } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { mensagemErro } from '../api/client';
import { releaseApi } from '../api/releaseApi';
import { Modal } from '../components/Modal';
import { GoNoGoBadge, TipoReleaseBadge, pct } from '../components/release/BadgesRelease';
import { ROTULO_STATUS_QA, type ReleaseResumo, type StatusQaCaso } from '../types';

const STATUS: Record<string, string> = { planejada: 'Planejada', em_teste: 'Em teste', aprovada: 'Aprovada', reprovada: 'Reprovada', liberada: 'Liberada', cancelada: 'Cancelada' };
const GRUPOS: { tipo: string; titulo: string }[] = [
  { tipo: 'release', titulo: 'Releases' },
  { tipo: 'hotfix', titulo: 'Hotfixes' },
  { tipo: 'outro', titulo: 'Outros (pseudo-versões: BUG, MELHORIA…)' },
];

function CardRelease({ r }: { r: ReleaseResumo }) {
  const m = r.metricas;
  const para = r.plano_id ? `/planos/${r.plano_id}` : '#';
  return (
    <Link to={para} className="card">
      <div className="card-topo">
        <div className="badges-linha"><TipoReleaseBadge tipo={r.tipo} /><span className="badge">{r.status_rotulo}</span></div>
        <GoNoGoBadge valor={m?.decisao_go_no_go ?? m?.go_no_go_sugerido} prefixo={m?.decisao_go_no_go ? 'Decisão: ' : 'Sugerido: '} />
      </div>
      <h3>{r.versao}</h3>
      <p className="muted">{[r.produto, r.branch, r.data_prevista && `previsto ${r.data_prevista}`].filter(Boolean).join(' · ') || 'Sem detalhes'}</p>
      {m ? (
        <>
          <div className="card-metricas" style={{ gridTemplateColumns: 'repeat(4, 1fr)' }}>
            <div><small>Casos Flow</small><strong>{m.casos_flow}</strong></div>
            <div><small>Execução</small><strong>{pct(m.taxa_execucao)}</strong></div>
            <div><small>Aprovação</small><strong>{pct(m.taxa_aprovacao)}</strong></div>
            <div><small>Cobertura CA</small><strong>{pct(m.cobertura_criterios)}</strong></div>
          </div>
          <div className="badges-linha" style={{ marginTop: 12 }}>
            <span className={`badge ${m.defeitos_abertos > 0 ? 'resultado-falhou' : ''}`}>{m.defeitos_abertos} defeito(s) aberto(s)</span>
            {(Object.keys(m.casos_flow_por_status_qa) as StatusQaCaso[]).filter((s) => m.casos_flow_por_status_qa[s] > 0).map((s) => (
              <span key={s} className={`badge qa-${s}`}>{ROTULO_STATUS_QA[s]}: {m.casos_flow_por_status_qa[s]}</span>
            ))}
          </div>
        </>
      ) : <p className="muted">Sem plano de teste.</p>}
    </Link>
  );
}

export function ReleasesPage() {
  const [itens, setItens] = useState<ReleaseResumo[]>([]);
  const [tipo, setTipo] = useState('');
  const [status, setStatus] = useState('');
  const [mostrarOutros, setMostrarOutros] = useState(false);
  const [carregando, setCarregando] = useState(true);
  const [erro, setErro] = useState('');
  const [importar, setImportar] = useState(false);
  const [recarga, setRecarga] = useState(0);

  useEffect(() => {
    setCarregando(true);
    releaseApi.listar({ tipo, status })
      .then((l) => { setItens(l); setErro(''); })
      .catch((e) => setErro(mensagemErro(e, 'Não foi possível carregar as releases. A API está rodando?')))
      .finally(() => setCarregando(false));
  }, [tipo, status, recarga]);

  const grupos = useMemo(() => GRUPOS
    .filter((g) => (g.tipo !== 'outro' || mostrarOutros || tipo === 'outro') && (!tipo || tipo === g.tipo))
    .map((g) => ({ ...g, lista: itens.filter((r) => r.tipo === g.tipo) }))
    .filter((g) => g.lista.length > 0), [itens, tipo, mostrarOutros]);
  const ocultos = itens.filter((r) => r.tipo === 'outro').length;

  return (
    <>
      <div className="topo-pagina">
        <div>
          <h1>Releases e hotfixes</h1>
          <p className="muted">Planos de teste das versões do Flow, com métricas de qualidade e Go/No-Go. Peça ao Claude: <code>/planejar_release 3.07.02</code></p>
        </div>
        <button className="btn" onClick={() => setImportar(true)}><GitBranch size={16} /> Importar JSON</button>
      </div>

      {erro && <div className="alerta erro">{erro}</div>}

      <div className="filtros filtros-4" style={{ gridTemplateColumns: '200px 200px 1fr' }}>
        <label className="campo"><span>Tipo</span>
          <select value={tipo} onChange={(e) => setTipo(e.target.value)}>
            <option value="">Release e hotfix</option><option value="release">Release</option><option value="hotfix">Hotfix</option><option value="outro">Outro</option>
          </select>
        </label>
        <label className="campo"><span>Status</span>
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Todos os status</option>
            {Object.entries(STATUS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </select>
        </label>
        <label className="radio"><input type="checkbox" checked={mostrarOutros} onChange={(e) => setMostrarOutros(e.target.checked)} /> Mostrar “outro” ({ocultos})</label>
      </div>

      {!carregando && !erro && grupos.length === 0 && (
        <div className="vazio"><p>Nenhuma release encontrada.</p><p>Importe os casos do Flow pelo Claude (<code>/planejar_release 3.07.02</code>) ou cole o JSON em “Importar JSON”.</p></div>
      )}

      {grupos.map((g) => (
        <section key={g.tipo} className="release-grupo">
          <h2>{g.titulo} ({g.lista.length})</h2>
          <div className="grade">{g.lista.map((r) => <CardRelease key={r.id} r={r} />)}</div>
        </section>
      ))}

      {importar && <ModalImportar onFechar={() => setImportar(false)} onImportado={() => setRecarga((n) => n + 1)} />}
    </>
  );
}

function ModalImportar({ onFechar, onImportado }: { onFechar: () => void; onImportado: () => void }) {
  const [texto, setTexto] = useState('');
  const [erro, setErro] = useState('');
  const [ok, setOk] = useState('');
  const [enviando, setEnviando] = useState(false);

  const enviar = async () => {
    let payload: unknown;
    try { payload = JSON.parse(texto); } catch { setErro('JSON inválido.'); return; }
    setEnviando(true); setErro(''); setOk('');
    try {
      await releaseApi.importar(payload);
      setOk('Importação concluída.');
      onImportado();
    } catch (e) {
      setErro(mensagemErro(e, 'Erro ao importar.'));
    } finally {
      setEnviando(false);
    }
  };

  return (
    <Modal titulo="Importar casos do Flow" subtitulo="Cole o payload de importar_casos_flow: versao, casos[{numero, resumo, status_flow, …}]." onFechar={onFechar} largo>
      <div className="form">
        {erro && <div className="alerta erro">{erro}</div>}
        {ok && <div className="alerta sucesso">{ok}</div>}
        <textarea rows={14} value={texto} onChange={(e) => setTexto(e.target.value)} placeholder={'{\n  "versao": "3.07.02",\n  "casos": [{ "numero": 104916, "resumo": "…", "status_flow": "Aguardando Teste" }]\n}'} style={{ fontFamily: 'ui-monospace, monospace' }} />
        <footer className="form-acoes form-rodape">
          <button className="btn" onClick={onFechar}>Fechar</button>
          <button className="btn btn-primario" disabled={enviando || !texto.trim()} onClick={enviar}>{enviando ? 'Importando…' : 'Importar'}</button>
        </footer>
      </div>
    </Modal>
  );
}
