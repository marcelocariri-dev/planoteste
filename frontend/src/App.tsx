import { Archive, Boxes, Bot, BrainCircuit, ClipboardList, FileCheck2, GitBranch, Plug, SquareCheck, SquareKanban, type LucideIcon } from 'lucide-react';
import { BrowserRouter, Link, NavLink, Route, Routes } from 'react-router-dom';
import { BacklogDetalhePage } from './pages/BacklogDetalhePage';
import { BacklogNovoPage } from './pages/BacklogNovoPage';
import { BacklogsPage } from './pages/BacklogsPage';
import { CofrePage } from './pages/CofrePage';
import { AgentesIaPage } from './pages/AgentesIaPage';
import { ConectarClaudePage } from './pages/ConectarClaudePage';
import { IntegracaoMcpPage } from './pages/IntegracaoMcpPage';
import { ModulosPage } from './pages/ModulosPage';
import { PlanoDetalhePage } from './pages/PlanoDetalhePage';
import { PlanosPage } from './pages/PlanosPage';
import { ReleaseRedirect } from './pages/ReleaseRedirect';
import { ReleasesPage } from './pages/ReleasesPage';
import { RegraPage } from './pages/RegraPage';
import { RegrasPage } from './pages/RegrasPage';

const MENU: { secao: string; itens: { to: string; rotulo: string; icone: LucideIcon; fim?: boolean }[] }[] = [
  { secao: 'Qualidade', itens: [{ to: '/', rotulo: 'Planos de teste', icone: ClipboardList, fim: true }, { to: '/releases', rotulo: 'Releases', icone: GitBranch }] },
  {
    secao: 'Produto (PM | PO)',
    itens: [
      { to: '/regras', rotulo: 'Validação de regras', icone: FileCheck2 },
      { to: '/backlog', rotulo: 'Product backlog', icone: SquareKanban },
    ],
  },
  { secao: 'Documentos', itens: [{ to: '/cofre', rotulo: 'Cofre de documentos', icone: Archive }] },
  { secao: 'Integrações', itens: [{ to: '/integracao-mcp', rotulo: 'Integração MCP', icone: Plug }, { to: '/agentes-ia', rotulo: 'Agentes de IA', icone: BrainCircuit }, { to: '/conectar-claude', rotulo: 'Conectar Claude', icone: Bot }] },
  { secao: 'Configuração', itens: [{ to: '/modulos', rotulo: 'Módulos', icone: Boxes }] },
];

export function App() {
  return (
    <BrowserRouter>
      <div className="layout">
        <aside className="sidebar">
          <Link to="/" className="marca">
            <span className="marca-icone"><SquareCheck size={18} strokeWidth={2.4} /></span>
            Plano de Teste
          </Link>
          {MENU.map((g) => (
            <nav key={g.secao} className="menu-grupo">
              <span className="menu-secao">{g.secao}</span>
              {g.itens.map((i) => (
                <NavLink key={i.to} to={i.to} end={i.fim} className={({ isActive }) => `menu-item ${isActive ? 'ativo' : ''}`}>
                  <span className="menu-icone"><i.icone size={18} /></span>
                  {i.rotulo}
                </NavLink>
              ))}
            </nav>
          ))}
        </aside>
        <main className="conteudo">
          <Routes>
            <Route path="/" element={<PlanosPage />} />
            <Route path="/planos/:id" element={<PlanoDetalhePage />} />
            <Route path="/releases" element={<ReleasesPage />} />
            <Route path="/releases/:id" element={<ReleaseRedirect />} />
            <Route path="/regras" element={<RegrasPage />} />
            <Route path="/regras/:id" element={<RegraPage />} />
            <Route path="/cofre" element={<CofrePage />} />
            <Route path="/backlog" element={<BacklogsPage />} />
            <Route path="/backlog/novo" element={<BacklogNovoPage />} />
            <Route path="/backlog/:id" element={<BacklogDetalhePage />} />
            <Route path="/integracao-mcp" element={<IntegracaoMcpPage />} />
            <Route path="/agentes-ia" element={<AgentesIaPage />} />
            <Route path="/conectar-claude" element={<ConectarClaudePage />} />
            <Route path="/modulos" element={<ModulosPage />} />
            <Route path="*" element={<p>Página não encontrada. <Link to="/" className="link">Voltar</Link></p>} />
          </Routes>
        </main>
      </div>
    </BrowserRouter>
  );
}
