import { Check, Copy } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Abas } from '../components/Abas';
import { Campo } from '../components/Campo';
import { copiar } from '../lib/util';

type Alvo = 'code' | 'desktop' | 'web' | 'api' | 'outros';

function Codigo({ texto }: { texto: string }) {
  const [ok, setOk] = useState(false);
  return (
    <div className="bloco-codigo">
      <button type="button" className="btn btn-pequeno" onClick={async () => { setOk(await copiar(texto)); setTimeout(() => setOk(false), 1600); }}>
        {ok ? <Check size={13} /> : <Copy size={13} />} {ok ? 'Copiado!' : 'Copiar'}
      </button>
      <pre className="marcador codigo-pre"><code>{texto}</code></pre>
    </div>
  );
}

const ehLocal = (u: string) => /^(https?:\/\/)?(localhost|127\.|\[::1\]|host\.docker)/i.test(u.trim());

export function ConectarClaudePage() {
  const [base, setBase] = useState('http://localhost:8090');
  const [token, setToken] = useState('');
  const [alvo, setAlvo] = useState<Alvo>('code');
  const [teste, setTeste] = useState<{ ok: boolean; texto: string } | null>(null);

  const raiz = base.trim().replace(/\/+$/, '');
  const url = `${raiz}/api/mcp`;
  const urlComToken = token ? `${raiz}/api/mcp/t/${encodeURIComponent(token)}` : url;
  const auth = token ? `Authorization: Bearer ${token}` : '';

  const textos = useMemo(() => {
    const code = token
      ? `claude mcp add --transport http plano-teste ${url} --header "${auth}"`
      : `claude mcp add --transport http plano-teste ${url}`;
    const mcpJson = JSON.stringify({ mcpServers: { 'plano-teste': { type: 'http', url, ...(token ? { headers: { Authorization: `Bearer ${token}` } } : {}) } } }, null, 2);
    const desktop = JSON.stringify({
      mcpServers: {
        'plano-teste': {
          command: 'npx',
          args: ['-y', 'mcp-remote', url, ...(url.startsWith('http://') ? ['--allow-http'] : []), ...(token ? ['--header', 'Authorization:${MCP_AUTH}'] : [])],
          ...(token ? { env: { MCP_AUTH: `Bearer ${token}` } } : {}),
        },
      },
    }, null, 2);
    const api = JSON.stringify({
      model: 'claude-sonnet-5-5', max_tokens: 1024,
      messages: [{ role: 'user', content: 'Mostre o resumo de qualidade dos planos de teste.' }],
      mcp_servers: [{ type: 'url', url, name: 'plano-teste', ...(token ? { authorization_token: token } : {}) }],
      tools: [{ type: 'mcp_toolset', mcp_server_name: 'plano-teste' }],
    }, null, 2);
    return { code, mcpJson, desktop, api };
  }, [url, token, auth]);

  async function testar() {
    setTeste(null);
    try {
      const r = await fetch('/api/mcp', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
        body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'teste-ui', version: '1' } } }),
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) setTeste({ ok: false, texto: r.status === 401 ? 'O servidor exige token (MCP_TOKEN) e ele não confere.' : `HTTP ${r.status}` });
      else setTeste({ ok: true, texto: `Servidor MCP "${j.result?.serverInfo?.name}" respondeu (protocolo ${j.result?.protocolVersion}).` });
    } catch {
      setTeste({ ok: false, texto: 'Não consegui falar com o servidor.' });
    }
  }

  return (
    <>
      <div className="topo-pagina">
        <div>
          <h1>Conectar Claude</h1>
          <p className="muted">Configuração pronta para cada tipo de Claude usar este sistema (planos, regras, cofre e backlog) por MCP.</p>
        </div>
      </div>

      <div className="painel">
        <div className="linha">
          <Campo rotulo="Endereço do sistema (onde o Claude alcança a API)">
            <input value={base} onChange={(e) => setBase(e.target.value)} placeholder="http://localhost:8090" />
          </Campo>
          <Campo rotulo="Token (MCP_TOKEN do .env)">
            <input type="password" value={token} onChange={(e) => setToken(e.target.value)} placeholder="Opcional no uso local" autoComplete="off" />
          </Campo>
        </div>
        <div className="linha-inline">
          <span className="muted pequeno">Endpoint MCP:</span> <code>{url}</code>
          <button type="button" className="btn btn-pequeno" onClick={testar}>Testar servidor</button>
          {teste && <span className={teste.ok ? 'txt-passou' : 'erro'}>● {teste.texto}</span>}
        </div>
        <p className="pequeno muted" style={{ marginTop: 8 }}>O que você digita aqui só é usado para montar os textos abaixo; nada é salvo.</p>
      </div>

      <Abas<Alvo>
        ativa={alvo}
        onTrocar={setAlvo}
        abas={[
          { id: 'code', rotulo: 'Claude Code' },
          { id: 'desktop', rotulo: 'Claude Desktop' },
          { id: 'web', rotulo: 'claude.ai (web e celular)' },
          { id: 'api', rotulo: 'API da Anthropic' },
          { id: 'outros', rotulo: 'Outros clientes' },
        ]}
      />

      <div className="painel">
        {alvo === 'code' && (
          <>
            <p>Rode no terminal (ou salve o <code>.mcp.json</code> na raiz do projeto). Confira com <code>/mcp</code> dentro do Claude Code.</p>
            <Codigo texto={textos.code} />
            <p className="muted pequeno">Alternativa, arquivo <code>.mcp.json</code>:</p>
            <Codigo texto={textos.mcpJson} />
          </>
        )}

        {alvo === 'desktop' && (
          <>
            <p>Settings → Desenvolvedor → <b>Editar configuração</b>, cole o bloco abaixo em <code>claude_desktop_config.json</code> e reinicie o app. Precisa de Node.js instalado (usa <code>mcp-remote</code>).</p>
            <Codigo texto={textos.desktop} />
          </>
        )}

        {alvo === 'web' && (
          <>
            {ehLocal(raiz) && (
              <div className="alerta">
                O claude.ai é acessado pelos servidores da Anthropic: <b>localhost não funciona</b>. Exponha a porta 8090 com um túnel HTTPS
                (ex.: <code>cloudflared tunnel --url http://localhost:8090</code>) e coloque a URL pública acima.
              </div>
            )}
            <ol>
              <li>Defina <code>MCP_TOKEN</code> no <code>.env</code> e reinicie a API (sem token qualquer pessoa com a URL controla o sistema).</li>
              <li>No claude.ai: Settings → Connectors → <b>Add custom connector</b>.</li>
              <li>Cole a URL abaixo. O token vai na própria URL porque o formulário não envia cabeçalhos.</li>
            </ol>
            <Codigo texto={urlComToken} />
            {token ? <p className="pequeno erro">Esta URL contém o token: trate-a como senha e não compartilhe.</p> : <p className="pequeno muted">Digite o token acima para gerar a URL protegida.</p>}
          </>
        )}

        {alvo === 'api' && (
          <>
            <p>Na API de mensagens, o servidor é informado em <code>mcp_servers</code> (precisa de URL pública HTTPS) junto com um <code>mcp_toolset</code> em <code>tools</code>. Envie o cabeçalho <code>anthropic-beta: mcp-client-2025-11-20</code>.</p>
            <Codigo texto={textos.api} />
          </>
        )}

        {alvo === 'outros' && (
          <>
            <p>Cursor, VS Code, Windsurf, MCP Inspector e qualquer cliente que fale MCP por <b>Streamable HTTP</b>:</p>
            <ul>
              <li>URL: <code>{url}</code></li>
              <li>Transporte: HTTP / Streamable HTTP (sem estado, respostas JSON)</li>
              {token ? <li>Cabeçalho: <code>{auth}</code> (ou use a URL <code>{urlComToken}</code>)</li> : <li>Sem autenticação (defina <code>MCP_TOKEN</code> para proteger)</li>}
            </ul>
          </>
        )}
      </div>
    </>
  );
}
