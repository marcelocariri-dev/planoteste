import { Search } from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { codigoApi } from '../../api/releaseApi';
import { mensagemErro } from '../../api/client';
import type { ArquivoCodigo, CasoFlow, ConsultaCodigo, ReferenciaCodigo, RepositorioCodigo, ResultadoBuscaCodigo } from '../../types';
import { Campo } from '../Campo';
import { Modal } from '../Modal';
import { dataHora } from './BadgesRelease';
import { VisualizadorArquivo } from './VisualizadorArquivo';

interface Aberto { arquivo: ArquivoCodigo; destaque: { inicio: number; fim: number } | null }

export function AbaCodigo({ planoId, casosFlow, concluido }: { planoId: number; casosFlow: CasoFlow[]; concluido: boolean }) {
  const [consultas, setConsultas] = useState<ConsultaCodigo[]>([]);
  const [filtroCaso, setFiltroCaso] = useState<number | ''>('');
  const [busca, setBusca] = useState('');
  const [erro, setErro] = useState('');
  const [repos, setRepos] = useState<RepositorioCodigo[]>([]);
  const [aberto, setAberto] = useState<Aberto | null>(null);
  const [registrando, setRegistrando] = useState(false);
  const [selecionadas, setSelecionadas] = useState<ReferenciaCodigo[]>([]);

  // busca ao vivo
  const [repo, setRepo] = useState('softcom-laravel');
  const [termo, setTermo] = useState('');
  const [caminho, setCaminho] = useState('');
  const [regex, setRegex] = useState(false);
  const [resultado, setResultado] = useState<ResultadoBuscaCodigo | null>(null);
  const [buscando, setBuscando] = useState(false);
  const [erroBusca, setErroBusca] = useState('');

  const carregar = useCallback(() => {
    const t = setTimeout(() => {
      codigoApi.consultas(planoId, { caso_flow_id: filtroCaso, busca }).then((c) => { setConsultas(c); setErro(''); }).catch((e) => setErro(mensagemErro(e, 'Erro ao carregar as consultas.')));
    }, 250);
    return () => clearTimeout(t);
  }, [planoId, filtroCaso, busca]);
  useEffect(() => carregar(), [carregar]);
  useEffect(() => {
    codigoApi.repositorios().then((r) => { setRepos(r); if (r.length && !r.some((x) => x.alias === 'softcom-laravel')) setRepo(r[0].alias); }).catch(() => {});
  }, []);

  const abrirArquivo = async (r: ReferenciaCodigo | { repositorio: string; caminho: string; linha: number }) => {
    const inicio = 'linha' in r ? r.linha : r.linha_inicio ?? 1;
    const fim = 'linha' in r ? r.linha : r.linha_fim ?? inicio;
    try {
      const arquivo = await codigoApi.arquivo({
        repositorio: r.repositorio, caminho: r.caminho, inicio: Math.max(1, inicio - 15), fim: fim + 40, ref: 'ref' in r ? r.ref : undefined,
      });
      setAberto({ arquivo, destaque: { inicio, fim } });
      setErro('');
    } catch (e) {
      setErro(mensagemErro(e, 'Erro ao abrir o arquivo.'));
    }
  };

  const pesquisar = async (e: FormEvent) => {
    e.preventDefault();
    setBuscando(true); setErroBusca('');
    try {
      setResultado(await codigoApi.buscar({ termo, repositorio: repo, caminho: caminho || undefined, regex, limite: 50 }));
    } catch (x) {
      setResultado(null);
      setErroBusca(mensagemErro(x, 'Erro na busca.'));
    } finally {
      setBuscando(false);
    }
  };

  const alternar = (r: { repositorio: string; caminho: string; linha: number; texto: string }) => {
    setSelecionadas((s) => s.some((x) => x.repositorio === r.repositorio && x.caminho === r.caminho && x.linha_inicio === r.linha)
      ? s.filter((x) => !(x.repositorio === r.repositorio && x.caminho === r.caminho && x.linha_inicio === r.linha))
      : [...s, { repositorio: r.repositorio, caminho: r.caminho, linha_inicio: r.linha, linha_fim: r.linha, trecho: r.texto.slice(0, 500) }]);
  };

  const casoDe = (id: number | null) => casosFlow.find((c) => c.id === id);

  return (
    <div className="grade-2" style={{ alignItems: 'start' }}>
      <section className="painel">
        <h2 className="painel-titulo">O que foi dito</h2>
        <p className="painel-sub">Consultas e conclusões sobre o código, registradas pela IA ou por pessoas.</p>
        {erro && <div className="alerta erro">{erro}</div>}
        <div className="form-inline" style={{ marginBottom: 16 }}>
          <label className="campo"><span>Caso do Flow</span>
            <select value={filtroCaso} onChange={(e) => setFiltroCaso(e.target.value ? Number(e.target.value) : '')}>
              <option value="">Todos</option>
              {casosFlow.map((c) => <option key={c.id} value={c.id}>#{c.numero} {c.resumo.slice(0, 40)}</option>)}
            </select>
          </label>
          <label className="campo"><span>Buscar</span><input value={busca} onChange={(e) => setBusca(e.target.value)} placeholder="Pergunta ou conclusão…" /></label>
          {!concluido && <button className="btn btn-primario" onClick={() => setRegistrando(true)}>Registrar conclusão</button>}
        </div>
        {consultas.length === 0 && <p className="muted">Nenhuma consulta registrada.</p>}
        {consultas.map((c) => (
          <div key={c.id} className={`consulta-item ${c.autor_tipo}`}>
            <div className="badges-linha">
              <span className={`badge ${c.autor_tipo === 'ia' ? 'badge-release' : 'qa-em_teste'}`}>{c.autor_tipo === 'ia' ? 'IA' : 'Humano'}{c.autor && ` · ${c.autor}`}</span>
              {c.confianca && <span className="badge">Confiança {c.confianca}</span>}
              {casoDe(c.caso_flow_id) && <span className="badge">Caso #{casoDe(c.caso_flow_id)!.numero}</span>}
              {c.tags.map((t) => <span key={t} className="chip">{t}</span>)}
              <span className="muted">{dataHora(c.criado_em)}</span>
            </div>
            <p style={{ margin: '8px 0 4px', fontWeight: 600 }}>{c.pergunta}</p>
            <p className="pre" style={{ margin: 0 }}>{c.conclusao}</p>
            {c.referencias.map((r, i) => (
              <div key={i} className="referencia-codigo">
                <button className="link" onClick={() => abrirArquivo(r)}><code>{r.repositorio}:{r.caminho}{r.linha_inicio ? `:${r.linha_inicio}${r.linha_fim && r.linha_fim !== r.linha_inicio ? `-${r.linha_fim}` : ''}` : ''}</code></button>
                {r.trecho && <details><summary className="muted" style={{ cursor: 'pointer', fontSize: 12 }}>trecho</summary><pre>{r.trecho}</pre></details>}
              </div>
            ))}
          </div>
        ))}
      </section>

      <section className="painel">
        <h2 className="painel-titulo">Buscar no código</h2>
        <p className="painel-sub">Leitura do SoftcomShop (somente leitura; HEAD de cada repositório).</p>
        <form className="form" onSubmit={pesquisar}>
          <div className="linha">
            <Campo rotulo="Repositório">
              <select value={repo} onChange={(e) => setRepo(e.target.value)}>
                {repos.length === 0 && <option value={repo}>{repo}</option>}
                {repos.filter((r) => r.existe).map((r) => <option key={r.alias} value={r.alias}>{r.alias}{r.branch ? ` (${r.branch})` : ''}</option>)}
              </select>
            </Campo>
            <Campo rotulo="Pasta / pathspec" dica="Ex.: src/Fiscal"><input value={caminho} onChange={(e) => setCaminho(e.target.value)} /></Campo>
          </div>
          <Campo rotulo="Termo" obrigatorio><input value={termo} onChange={(e) => setTermo(e.target.value)} minLength={2} required placeholder="Ex.: SoftcomDanfe" /></Campo>
          <label className="radio"><input type="checkbox" checked={regex} onChange={(e) => setRegex(e.target.checked)} /> Expressão regular</label>
          <div className="form-acoes"><button className="btn btn-primario" disabled={buscando || termo.trim().length < 2}><Search size={15} /> {buscando ? 'Buscando…' : 'Buscar'}</button></div>
        </form>
        {erroBusca && <div className="alerta erro" style={{ marginTop: 12 }}>{erroBusca}</div>}
        {resultado && (
          <div style={{ marginTop: 14 }}>
            <p className="muted">{resultado.total} resultado(s){resultado.aviso && ` · ${resultado.aviso}`}</p>
            {selecionadas.length > 0 && !concluido && <button className="btn btn-pequeno" onClick={() => setRegistrando(true)}>Registrar conclusão com {selecionadas.length} referência(s)</button>}
            {resultado.resultados.map((r, i) => {
              const marcado = selecionadas.some((x) => x.repositorio === r.repositorio && x.caminho === r.caminho && x.linha_inicio === r.linha);
              return (
                <div key={i} className="resultado-busca">
                  <div>
                    <label style={{ display: 'flex', gap: 8, alignItems: 'baseline' }}>
                      <input type="checkbox" checked={marcado} onChange={() => alternar(r)} />
                      <button type="button" className="link" onClick={() => abrirArquivo(r)}><code>{r.caminho}</code></button>
                    </label>
                    <pre>{r.texto.slice(0, 300)}</pre>
                  </div>
                  <span className="muted">:{r.linha}</span>
                </div>
              );
            })}
          </div>
        )}
      </section>

      {aberto && (
        <Modal titulo="Arquivo" subtitulo={aberto.arquivo.caminho} onFechar={() => setAberto(null)} largo>
          <VisualizadorArquivo arquivo={aberto.arquivo} destaque={aberto.destaque} />
        </Modal>
      )}
      {registrando && (
        <Modal titulo="Registrar conclusão" subtitulo="Fica gravada como consulta humana." onFechar={() => setRegistrando(false)} largo>
          <FormConsulta planoId={planoId} casosFlow={casosFlow} referencias={selecionadas} onCancelar={() => setRegistrando(false)}
            onSalvo={() => { setRegistrando(false); setSelecionadas([]); codigoApi.consultas(planoId, { caso_flow_id: filtroCaso, busca }).then(setConsultas); }} />
        </Modal>
      )}
    </div>
  );
}

function FormConsulta({ planoId, casosFlow, referencias, onCancelar, onSalvo }: { planoId: number; casosFlow: CasoFlow[]; referencias: ReferenciaCodigo[]; onCancelar: () => void; onSalvo: () => void }) {
  const [pergunta, setPergunta] = useState('');
  const [conclusao, setConclusao] = useState('');
  const [casoFlowId, setCasoFlowId] = useState<number | ''>('');
  const [confianca, setConfianca] = useState<'alta' | 'media' | 'baixa'>('media');
  const [tags, setTags] = useState('');
  const [autor, setAutor] = useState(() => { try { return localStorage.getItem('plano-teste:executor') ?? ''; } catch { return ''; } });
  const [refs, setRefs] = useState(referencias);
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);

  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    setSalvando(true); setErro('');
    try {
      await codigoApi.registrarConsulta({
        pergunta, conclusao, plano_id: planoId, caso_flow_id: casoFlowId || null, referencias: refs, confianca,
        tags: tags.split(',').map((t) => t.trim()).filter(Boolean), autor: autor.trim() || null,
      });
      onSalvo();
    } catch (x) {
      setErro(mensagemErro(x, 'Erro ao registrar.'));
      setSalvando(false);
    }
  };

  return (
    <form className="form" onSubmit={enviar}>
      {erro && <div className="alerta erro">{erro}</div>}
      <Campo rotulo="Pergunta" obrigatorio><input value={pergunta} onChange={(e) => setPergunta(e.target.value)} maxLength={1000} required autoFocus /></Campo>
      <Campo rotulo="Conclusão" obrigatorio><textarea rows={4} value={conclusao} onChange={(e) => setConclusao(e.target.value)} required /></Campo>
      <div className="linha">
        <Campo rotulo="Caso do Flow">
          <select value={casoFlowId} onChange={(e) => setCasoFlowId(e.target.value ? Number(e.target.value) : '')}>
            <option value="">Nenhum</option>
            {casosFlow.map((c) => <option key={c.id} value={c.id}>#{c.numero} {c.resumo.slice(0, 50)}</option>)}
          </select>
        </Campo>
        <Campo rotulo="Confiança">
          <select value={confianca} onChange={(e) => setConfianca(e.target.value as 'alta' | 'media' | 'baixa')}>
            <option value="alta">Alta</option><option value="media">Média</option><option value="baixa">Baixa</option>
          </select>
        </Campo>
      </div>
      <div className="linha">
        <Campo rotulo="Tags" dica="Separadas por vírgula"><input value={tags} onChange={(e) => setTags(e.target.value)} /></Campo>
        <Campo rotulo="Autor"><input value={autor} onChange={(e) => setAutor(e.target.value)} /></Campo>
      </div>
      <h4>Referências ({refs.length})</h4>
      {refs.length === 0 && <p className="muted">Selecione resultados na busca de código para anexar referências.</p>}
      <ul className="criterios">
        {refs.map((r, i) => (
          <li key={i}><code>{r.repositorio}:{r.caminho}:{r.linha_inicio}</code> <button type="button" className="link" onClick={() => setRefs(refs.filter((_, j) => j !== i))}>remover</button></li>
        ))}
      </ul>
      <footer className="form-acoes form-rodape">
        <button type="button" className="btn" onClick={onCancelar}>Cancelar</button>
        <button className="btn btn-primario" disabled={salvando}>{salvando ? 'Salvando…' : 'Registrar'}</button>
      </footer>
    </form>
  );
}
