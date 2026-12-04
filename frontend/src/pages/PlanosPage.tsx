import { Plus, Search } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { planoTesteApi } from '../api/planoTesteApi';
import { StatusBadge } from '../components/Badges';
import { BarraEmpilhada, COR, LegendaResultados, Rosca, percentual, segmentosDoResumo } from '../components/Graficos';
import { TipoReleaseBadge } from '../components/release/BadgesRelease';
import { Modal } from '../components/Modal';
import { PlanoForm } from '../components/PlanoForm';
import type { Plano, Resumo } from '../types';

const RESUMO_VAZIO: Resumo = { total: 0, passou: 0, falhou: 0, bloqueado: 0, nao_executado: 0, percentual_executado: 0, percentual_sucesso: 0 };

function somar(planos: Plano[]): Resumo {
  const r = planos.reduce((acc, p) => {
    const x = p.resumo ?? RESUMO_VAZIO;
    return { ...acc, total: acc.total + x.total, passou: acc.passou + x.passou, falhou: acc.falhou + x.falhou, bloqueado: acc.bloqueado + x.bloqueado, nao_executado: acc.nao_executado + x.nao_executado };
  }, { ...RESUMO_VAZIO });
  const executados = r.total - r.nao_executado;
  return { ...r, percentual_executado: percentual(executados, r.total), percentual_sucesso: percentual(r.passou, executados) };
}

function Indicador({ rotulo, valor, detalhe }: { rotulo: string; valor: string | number; detalhe: string }) {
  return (
    <div className="indicador">
      <div className="indicador-rotulo">{rotulo}</div>
      <div className="indicador-valor">{valor}</div>
      <div className="indicador-detalhe">{detalhe}</div>
    </div>
  );
}

function CardPlano({ p }: { p: Plano }) {
  const r = p.resumo ?? RESUMO_VAZIO;
  const executados = r.total - r.nao_executado;
  return (
    <Link to={`/planos/${p.id}`} className="card">
      <div className="card-topo">
        <StatusBadge status={p.status} />
        {p.tipo === 'release' && <TipoReleaseBadge tipo={/^hotfix/i.test(p.nome) ? 'hotfix' : 'release'} />}
        {p.tipo === 'correcao' && <span className="badge badge-correcao">Correção · {p.referencia_externa}</span>}
        {p.versao && <span className="muted">v{p.versao.replace(/^v/i, '')}</span>}
      </div>
      <h3>{p.nome}</h3>
      <p className="muted">{[p.projeto, p.responsavel].filter(Boolean).join(' · ') || 'Sem projeto'}</p>
      <BarraEmpilhada fina segmentos={segmentosDoResumo(r)} />
      <div className="card-metricas">
        <div><small>Executados</small><strong>{executados}/{r.total}</strong></div>
        <div><small>Sucesso</small><strong>{r.percentual_sucesso}%</strong></div>
        <div><small>Falhas</small><strong>{r.falhou}</strong></div>
      </div>
    </Link>
  );
}

export function PlanosPage() {
  const [todos, setTodos] = useState<Plano[]>([]);
  const [planos, setPlanos] = useState<Plano[]>([]);
  const [busca, setBusca] = useState('');
  const [status, setStatus] = useState('');
  const [tipo, setTipo] = useState('');
  const [carregando, setCarregando] = useState(true);
  const [erro, setErro] = useState('');
  const [novo, setNovo] = useState(false);
  const navigate = useNavigate();

  useEffect(() => {
    planoTesteApi.listarPlanos().then(setTodos).catch(() => setErro('Não foi possível carregar os planos. A API está rodando?'));
  }, []);

  useEffect(() => {
    const t = setTimeout(() => {
      setCarregando(true);
      planoTesteApi
        .listarPlanos(busca, status, tipo)
        .then((p) => { setPlanos(p); setErro(''); })
        .catch(() => setErro('Não foi possível carregar os planos. A API está rodando?'))
        .finally(() => setCarregando(false));
    }, 250);
    return () => clearTimeout(t);
  }, [busca, status, tipo]);

  const geral = useMemo(() => somar(todos), [todos]);
  const executados = geral.total - geral.nao_executado;
  const emExecucao = todos.filter((p) => p.status === 'em_execucao').length;

  const linhasLegenda = [
    { rotulo: 'Passou', valor: geral.passou, cor: COR.passou },
    { rotulo: 'Falhou', valor: geral.falhou, cor: COR.falhou },
    { rotulo: 'Bloqueado', valor: geral.bloqueado, cor: COR.bloqueado },
    { rotulo: 'Não executado', valor: geral.nao_executado, cor: COR.nao_executado_legenda },
  ];

  return (
    <>
      <div className="topo-pagina">
        <div>
          <h1>Planos de teste</h1>
          <p className="muted">Visão geral de todos os planos e do andamento das execuções.</p>
        </div>
        <button className="btn btn-primario" onClick={() => setNovo(true)}><Plus size={18} /> Novo plano</button>
      </div>

      {erro && <div className="alerta erro">{erro}</div>}

      <div className="grade-indicadores">
        <Indicador rotulo="Planos" valor={todos.length} detalhe={`${emExecucao} em execução`} />
        <Indicador rotulo="Casos de teste" valor={geral.total} detalhe={`${geral.nao_executado} aguardando execução`} />
        <Indicador rotulo="Executado" valor={`${geral.percentual_executado}%`} detalhe={`${executados} de ${geral.total} casos`} />
        <Indicador rotulo="Taxa de sucesso" valor={`${geral.percentual_sucesso}%`} detalhe={`${geral.falhou} falha(s) registrada(s)`} />
      </div>

      <div className="grade-graficos">
        <section className="painel">
          <h2 className="painel-titulo">Resultados gerais</h2>
          <p className="painel-sub">Todos os casos de todos os planos</p>
          <div className="grafico-rosca">
            <Rosca segmentos={segmentosDoResumo(geral)} centro={<><strong>{geral.total}</strong><span>casos</span></>} />
            <div className="legenda-tabela">
              {linhasLegenda.map((l) => (
                <div key={l.rotulo}>
                  <i className="quadrado" style={{ background: l.cor }} />
                  <span>{l.rotulo}</span>
                  <strong>{l.valor}</strong>
                  <small>{percentual(l.valor, geral.total)}%</small>
                </div>
              ))}
            </div>
          </div>
        </section>

        <section className="painel">
          <h2 className="painel-titulo">Progresso por plano</h2>
          <p className="painel-sub">Casos por resultado em cada plano</p>
          {todos.length === 0 && <p className="muted">Nenhum plano ainda.</p>}
          {todos.slice(0, 6).map((p) => {
            const r = p.resumo ?? RESUMO_VAZIO;
            return (
              <div key={p.id} className="progresso-plano">
                <div className="linha-entre">
                  <Link to={`/planos/${p.id}`} className="link">{p.nome}</Link>
                  <span>{r.total - r.nao_executado}/{r.total} executados</span>
                </div>
                <BarraEmpilhada segmentos={segmentosDoResumo(r)} />
                {r.total === 0 && <small>Nenhum caso cadastrado ainda</small>}
              </div>
            );
          })}
          {todos.length > 0 && <LegendaResultados />}
        </section>
      </div>

      <div className="filtros">
        <label className="campo">
          <span>Buscar</span>
          <div className="campo-busca">
            <Search size={18} />
            <input placeholder="Nome, projeto ou versão…" value={busca} onChange={(e) => setBusca(e.target.value)} />
          </div>
        </label>
        <label className="campo">
          <span>Status</span>
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Todos os status</option>
            <option value="rascunho">Rascunho</option>
            <option value="em_execucao">Em execução</option>
            <option value="concluido">Concluído</option>
          </select>
        </label>
        <label className="campo">
          <span>Tipo</span>
          <select value={tipo} onChange={(e) => setTipo(e.target.value)}>
            <option value="">Todos os tipos</option>
            <option value="geral">Geral</option>
            <option value="correcao">Correção</option>
            <option value="release">Release / hotfix</option>
          </select>
        </label>
      </div>

      {!carregando && !erro && planos.length === 0 && (
        <div className="vazio">
          <p>Nenhum plano encontrado.</p>
          <button className="btn btn-primario" onClick={() => setNovo(true)}><Plus size={16} /> Criar plano</button>
        </div>
      )}

      <div className="grade">
        {planos.map((p) => <CardPlano key={p.id} p={p} />)}
      </div>

      {novo && (
        <Modal titulo="Novo plano de teste" subtitulo="Um plano por projeto e versão. Ele começa como rascunho." onFechar={() => setNovo(false)}>
          <PlanoForm onCancelar={() => setNovo(false)} onSalvo={(p) => navigate(`/planos/${p.id}`)} />
        </Modal>
      )}
    </>
  );
}
