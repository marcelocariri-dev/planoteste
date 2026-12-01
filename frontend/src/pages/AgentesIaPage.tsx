import { Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { mensagemErro } from '../api/client';
import { iaApi, mcpApi, type ProvedorIaInput } from '../api/produtoApi';
import { PrioridadeBadge } from '../components/Badges';
import { Campo } from '../components/Campo';
import { DestinoPlano, type Destino } from '../components/DestinoPlano';
import { Modal } from '../components/Modal';
import { ResultadoImportacaoAviso } from '../components/ResultadoImportacaoAviso';
import { useFormulario } from '../components/useFormulario';
import type { ConexaoMcp, ProvedorIa, RespostaIa, ResultadoImportacao } from '../types';

const PADRAO = {
  anthropic: { modelo: 'claude-sonnet-5-5', base: 'https://api.anthropic.com', rotulo: 'Claude (Anthropic)' },
  openai: { modelo: 'gpt-5', base: 'https://api.openai.com', rotulo: 'GPT / compatível com OpenAI (Responses API)' },
} as const;

function ProvedorForm({ provedor, onSalvo }: { provedor?: ProvedorIa; onSalvo: () => void }) {
  const [d, setD] = useState({
    nome: provedor?.nome ?? '', tipo: provedor?.tipo ?? ('anthropic' as 'anthropic' | 'openai'),
    modelo: provedor?.modelo ?? PADRAO.anthropic.modelo, api_key: '', base_url: provedor?.base_url ?? '', ativo: provedor?.ativo ?? true,
  });
  const { salvando, erros, mensagem, enviar } = useFormulario();

  const salvar = () => enviar(async () => {
    const dados: ProvedorIaInput = { nome: d.nome, tipo: d.tipo, modelo: d.modelo, base_url: d.base_url || null, ativo: d.ativo };
    if (d.api_key) dados.api_key = d.api_key;
    await iaApi.salvar(provedor?.id ?? null, dados);
    onSalvo();
  });

  return (
    <div className="form">
      {mensagem && <div className="alerta erro">{mensagem}</div>}
      <div className="linha">
        <Campo rotulo="Nome" obrigatorio erro={erros.nome}><input value={d.nome} onChange={(e) => setD({ ...d, nome: e.target.value })} placeholder="Ex.: Meu Claude" /></Campo>
        <Campo rotulo="Tipo" erro={erros.tipo}>
          <select value={d.tipo} onChange={(e) => { const tipo = e.target.value as 'anthropic' | 'openai'; setD({ ...d, tipo, modelo: PADRAO[tipo].modelo }); }}>
            {(Object.keys(PADRAO) as (keyof typeof PADRAO)[]).map((t) => <option key={t} value={t}>{PADRAO[t].rotulo}</option>)}
          </select>
        </Campo>
      </div>
      <div className="linha">
        <Campo rotulo="Modelo" obrigatorio erro={erros.modelo}><input value={d.modelo} onChange={(e) => setD({ ...d, modelo: e.target.value })} /></Campo>
        <Campo rotulo="Endereço da API (opcional)" erro={erros.base_url}>
          <input value={d.base_url} onChange={(e) => setD({ ...d, base_url: e.target.value })} placeholder={PADRAO[d.tipo].base} />
        </Campo>
      </div>
      <Campo rotulo="Chave de API" obrigatorio={!provedor} erro={erros.api_key}>
        <input type="password" autoComplete="new-password" value={d.api_key} onChange={(e) => setD({ ...d, api_key: e.target.value })} placeholder={provedor ? 'Deixe vazio para manter a atual' : 'sk-...'} />
      </Campo>
      <label className="radio"><input type="checkbox" checked={d.ativo} onChange={(e) => setD({ ...d, ativo: e.target.checked })} /> Provedor ativo</label>
      <footer className="form-acoes">
        <button className="btn btn-primario" disabled={salvando} onClick={salvar}>{salvando ? 'Salvando…' : 'Salvar provedor'}</button>
      </footer>
    </div>
  );
}

export function AgentesIaPage() {
  const [provedores, setProvedores] = useState<ProvedorIa[]>([]);
  const [conexoes, setConexoes] = useState<ConexaoMcp[]>([]);
  const [modal, setModal] = useState<ProvedorIa | 'novo' | null>(null);
  const [provedorId, setProvedorId] = useState(0);
  const [selConexoes, setSelConexoes] = useState<number[]>([]);
  const [prompt, setPrompt] = useState('Busque no MCP os casos de teste e regras relacionados a ');
  const [extrair, setExtrair] = useState(true);
  const [resposta, setResposta] = useState<RespostaIa | null>(null);
  const [sel, setSel] = useState<number[]>([]);
  const [destino, setDestino] = useState<Destino>({ tipo: 'novo', nome: '' });
  const [importado, setImportado] = useState<ResultadoImportacao | null>(null);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState<'' | 'consultar' | 'importar'>('');

  const carregar = async () => {
    const [p, c] = await Promise.all([iaApi.listar(), mcpApi.listar()]);
    setProvedores(p);
    setConexoes(c);
    setProvedorId((id) => id || p.find((x) => x.ativo)?.id || 0);
  };
  useEffect(() => { carregar(); }, []);

  const ativas = conexoes.filter((c) => c.ativo);
  const alternarConexao = (id: number) => setSelConexoes((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));

  const perguntar = async () => {
    setOcupado('consultar'); setErro(''); setResposta(null); setImportado(null);
    try {
      const r = await iaApi.consultar({ provedor_id: provedorId, conexao_ids: selConexoes, prompt, extrair_casos: extrair });
      setResposta(r);
      setSel((r.casos ?? []).map((_, i) => i));
    } catch (e) { setErro(mensagemErro(e)); }
    setOcupado('');
  };

  const importar = async () => {
    if (!resposta?.casos) return;
    setOcupado('importar'); setErro('');
    try {
      setImportado(await mcpApi.importar(
        selConexoes[0], resposta.casos.filter((_, i) => sel.includes(i)),
        destino.tipo === 'existente' ? destino.planoId : null, destino.tipo === 'novo' ? { nome: destino.nome } : null,
      ));
    } catch (e) { setErro(mensagemErro(e)); }
    setOcupado('');
  };

  return (
    <>
      <div className="topo-pagina">
        <div>
          <h1>Agentes de IA</h1>
          <p className="muted">Use qualquer IA que tenha acesso a servidores MCP (Claude, GPT ou compatível) para buscar conhecimento e casos nas suas conexões MCP e levar o resultado para os planos.</p>
        </div>
        <button className="btn btn-primario" onClick={() => setModal('novo')}><Plus size={16} /> Novo provedor de IA</button>
      </div>

      <div className="painel">
        <h3>Provedores</h3>
        {provedores.length === 0 ? <p className="muted">Nenhum provedor cadastrado. A chave de API fica guardada criptografada e nunca volta para a tela.</p> : (
          <table className="tabela">
            <thead><tr><th>Nome</th><th>Tipo</th><th>Modelo</th><th /></tr></thead>
            <tbody>
              {provedores.map((p) => (
                <tr key={p.id} className={p.ativo ? '' : 'linha-apagada'}>
                  <td>{p.nome}</td><td>{PADRAO[p.tipo].rotulo}</td><td className="mono pequeno">{p.modelo}</td>
                  <td className="th-direita">
                    <button className="btn btn-pequeno" onClick={() => setModal(p)}>Editar</button>{' '}
                    <button className="btn btn-pequeno btn-perigo" onClick={() => window.confirm('Excluir o provedor?') && iaApi.excluir(p.id).then(carregar)}>Excluir</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>

      <h2 style={{ margin: '20px 0 10px' }}>Perguntar à IA usando o MCP</h2>
      <div className="painel">
        {provedores.length === 0 || ativas.length === 0 ? (
          <div className="alerta">É preciso ter um provedor de IA e ao menos uma <Link to="/integracao-mcp" className="link">conexão MCP ativa</Link>.</div>
        ) : (
          <div className="form">
            <Campo rotulo="IA">
              <select value={provedorId} onChange={(e) => setProvedorId(Number(e.target.value))}>
                {provedores.filter((p) => p.ativo).map((p) => <option key={p.id} value={p.id}>{p.nome} ({p.modelo})</option>)}
              </select>
            </Campo>
            <Campo rotulo="Conexões MCP que a IA pode usar">
              <div className="linha-inline" style={{ flexWrap: 'wrap' }}>
                {ativas.map((c) => (
                  <label key={c.id} className="radio"><input type="checkbox" checked={selConexoes.includes(c.id)} onChange={() => alternarConexao(c.id)} /> {c.nome}</label>
                ))}
              </div>
            </Campo>
            <Campo rotulo="Pedido"><textarea rows={4} value={prompt} onChange={(e) => setPrompt(e.target.value)} /></Campo>
            <label className="radio"><input type="checkbox" checked={extrair} onChange={(e) => setExtrair(e.target.checked)} /> Pedir que a IA devolva casos de teste estruturados (para importar nos planos)</label>
            <p className="pequeno muted">A IA acessa o MCP por conta própria, então só alcança servidores públicos em HTTPS (como o Brainiac). O token ou login OAuth da conexão é repassado a ela.</p>
            {erro && <div className="alerta erro">{erro}</div>}
            <footer className="form-acoes">
              <button className="btn btn-primario" disabled={ocupado !== '' || !provedorId || selConexoes.length === 0 || !prompt.trim()} onClick={perguntar}>
                {ocupado === 'consultar' ? 'Consultando…' : 'Perguntar'}
              </button>
            </footer>
          </div>
        )}
      </div>

      {resposta && (
        <div className="painel" style={{ marginTop: 12 }}>
          {resposta.ferramentas.length > 0 && <p className="pequeno muted">Ferramentas MCP usadas: {resposta.ferramentas.map((f) => <code key={f} style={{ marginRight: 6 }}>{f}</code>)}</p>}
          {resposta.casos ? (
            <>
              <h3>{resposta.casos.length} caso(s) encontrado(s)</h3>
              <table className="tabela">
                <thead><tr><th style={{ width: 36 }} /><th style={{ width: 110 }}>ID</th><th>Caso</th><th style={{ width: 100 }}>Prioridade</th></tr></thead>
                <tbody>
                  {resposta.casos.map((c, i) => (
                    <tr key={i} className={sel.includes(i) ? '' : 'linha-apagada'}>
                      <td><input type="checkbox" checked={sel.includes(i)} onChange={() => setSel((s) => (s.includes(i) ? s.filter((x) => x !== i) : [...s, i]))} /></td>
                      <td className="mono pequeno">{c.id_externo ?? '—'}</td>
                      <td><b>{c.titulo}</b><div className="pequeno muted pre">{c.passos}</div></td>
                      <td><PrioridadeBadge prioridade={c.prioridade} /></td>
                    </tr>
                  ))}
                </tbody>
              </table>
              <div className="importar-rodape">
                <DestinoPlano valor={destino} onChange={setDestino} nomeSugerido="Casos via IA + MCP" />
                {importado && <ResultadoImportacaoAviso r={importado} />}
                <button className="btn btn-primario" disabled={sel.length === 0 || ocupado !== ''} onClick={importar}>
                  {ocupado === 'importar' ? 'Importando…' : `Importar ${sel.length} caso(s) para o plano`}
                </button>
              </div>
            </>
          ) : (
            <div className="pre">{resposta.texto || 'A IA não devolveu texto.'}</div>
          )}
        </div>
      )}

      {modal && (
        <Modal titulo={modal === 'novo' ? 'Novo provedor de IA' : 'Editar provedor de IA'} onFechar={() => setModal(null)}>
          <ProvedorForm provedor={modal === 'novo' ? undefined : modal} onSalvo={() => { setModal(null); carregar(); }} />
        </Modal>
      )}
    </>
  );
}
