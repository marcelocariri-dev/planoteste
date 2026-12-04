import { ArrowLeft, Download, Pencil, Play, Plus, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { ApiError } from '../api/client';
import { planoTesteApi } from '../api/planoTesteApi';
import { mcpApi, moduloApi } from '../api/produtoApi';
import { PrioridadeBadge, ResultadoBadge, StatusBadge } from '../components/Badges';
import { CorrecaoCard } from '../components/CorrecaoCard';
import { CasoForm } from '../components/CasoForm';
import { ExecucaoPainel } from '../components/ExecucaoPainel';
import { BotaoCopiarCaso } from '../components/BotaoCopiarCaso';
import { BarraEmpilhada, COR, LegendaResultados, Rosca, segmentosDoResumo } from '../components/Graficos';
import { ImportadorMcp } from '../components/ImportadorMcp';
import { Modal } from '../components/Modal';
import { ModuloBadge } from '../components/ModuloBadge';
import { PlanoReleaseDetalhe } from '../components/release/PlanoReleaseDetalhe';
import { PlanoForm } from '../components/PlanoForm';
import { ROTULO_PRIORIDADE, ROTULO_RESULTADO, type Caso, type ConexaoMcp, type Modulo, type PlanoDetalhe, type Prioridade, type ResultadoAtual } from '../types';

type ModalAberto =
  | { tipo: 'editarPlano' }
  | { tipo: 'novoCaso' }
  | { tipo: 'editarCaso'; caso: Caso }
  | { tipo: 'executar'; casoId: number }
  | { tipo: 'mcp' }
  | null;

const PRIORIDADES: Prioridade[] = ['critica', 'alta', 'media', 'baixa'];

function CartaoContagem({ rotulo, valor, cor }: { rotulo: string; valor: number; cor: string }) {
  return (
    <div className="indicador">
      <div className="indicador-rotulo"><i className="ponto" style={{ background: cor }} />{rotulo}</div>
      <div className="indicador-valor">{valor}</div>
    </div>
  );
}

export function PlanoDetalhePage() {
  const id = Number(useParams().id);
  const navigate = useNavigate();
  const [plano, setPlano] = useState<PlanoDetalhe | null>(null);
  const [erro, setErro] = useState('');
  const [modal, setModal] = useState<ModalAberto>(null);
  const [filtro, setFiltro] = useState<ResultadoAtual | ''>('');
  const [conexoesMcp, setConexoesMcp] = useState<ConexaoMcp[]>([]);
  const [modulos, setModulos] = useState<Modulo[]>([]);

  useEffect(() => {
    mcpApi.listar().then(setConexoesMcp).catch(() => {});
    moduloApi.listar().then(setModulos).catch(() => {});
  }, []);

  const carregar = useCallback(
    () =>
      planoTesteApi
        .obterPlano(id)
        .then((p) => { setPlano(p); setErro(''); })
        .catch((e) => setErro(e instanceof ApiError ? e.message : 'Erro ao carregar o plano.')),
    [id],
  );

  useEffect(() => { carregar(); }, [carregar]);

  // casos por prioridade x resultado (para o gráfico de barras)
  const porPrioridade = useMemo(() => {
    const casos = plano?.casos ?? [];
    return PRIORIDADES.map((p) => {
      const lista = casos.filter((c) => c.prioridade === p);
      const contar = (r: ResultadoAtual) => lista.filter((c) => c.resultado_atual === r).length;
      return { prioridade: p, total: lista.length, passou: contar('passou'), falhou: contar('falhou'), bloqueado: contar('bloqueado'), nao_executado: contar('nao_executado') };
    });
  }, [plano]);

  const acao = async (fn: () => Promise<unknown>, confirmar?: string) => {
    if (confirmar && !window.confirm(confirmar)) return;
    try {
      await fn();
      await carregar();
    } catch (e) {
      setErro(e instanceof ApiError ? e.message : 'Erro inesperado.');
    }
  };

  if (!plano) {
    return erro ? <div className="alerta erro">{erro} <Link to="/">Voltar</Link></div> : <p className="muted">Carregando…</p>;
  }

  const r = plano.resumo;
  const executados = r.total - r.nao_executado;
  const maiorPrioridade = Math.max(1, ...porPrioridade.map((p) => p.total));
  const concluido = plano.status === 'concluido';
  const casos = filtro ? plano.casos.filter((c) => c.resultado_atual === filtro) : plano.casos;
  const casoExecutando = modal?.tipo === 'executar' ? plano.casos.find((c) => c.id === modal.casoId) : undefined;
  const subtituloPlano = `${plano.nome}${plano.versao ? ` · v${plano.versao.replace(/^v/i, '')}` : ''}`;

  return (
    <>
      <Link to="/" className="voltar"><ArrowLeft size={16} /> Planos</Link>

      <div className="topo-pagina">
        <div>
          <div className="linha-inline">
            <h1>{plano.nome}</h1>
            <StatusBadge status={plano.status} />
          </div>
          <p className="muted" style={{ margin: '10px 0 0', fontSize: 15 }}>
            {[plano.projeto, plano.versao && `v${plano.versao.replace(/^v/i, '')}`, plano.responsavel].filter(Boolean).join('  ·  ') || 'Sem detalhes'}
          </p>
        </div>
        <div className="acoes">
          {!concluido && <button className="btn" onClick={() => setModal({ tipo: 'editarPlano' })}>Editar</button>}
          {concluido ? (
            <button className="btn btn-primario" onClick={() => acao(() => planoTesteApi.reabrirPlano(id))}>Reabrir plano</button>
          ) : (
            <button
              className="btn btn-primario"
              onClick={() => acao(() => planoTesteApi.concluirPlano(id), 'Concluir o plano? Ele ficará bloqueado para edição.')}
            >
              Concluir plano
            </button>
          )}
          <button
            className="btn btn-perigo"
            onClick={() => {
              if (window.confirm('Excluir o plano e todos os casos e execuções?')) {
                planoTesteApi.excluirPlano(id).then(() => navigate('/'));
              }
            }}
          >
            Excluir
          </button>
        </div>
      </div>

      {plano.tipo === 'release' && plano.release_id && (
        <PlanoReleaseDetalhe plano={plano} onAlterado={carregar} onExecutar={(casoId) => setModal({ tipo: 'executar', casoId })} />
      )}

      {plano.tipo === 'correcao' && <CorrecaoCard plano={plano} onAlterado={carregar} />}

      {plano.descricao && <p className="descricao pre">{plano.descricao}</p>}
      {erro && <div className="alerta erro">{erro}</div>}

      <div className="grade-indicadores cinco">
        <CartaoContagem rotulo="Casos" valor={r.total} cor="#a78bfa" />
        <CartaoContagem rotulo="Passou" valor={r.passou} cor={COR.passou} />
        <CartaoContagem rotulo="Falhou" valor={r.falhou} cor={COR.falhou} />
        <CartaoContagem rotulo="Bloqueado" valor={r.bloqueado} cor={COR.bloqueado} />
        <CartaoContagem rotulo="Não executado" valor={r.nao_executado} cor={COR.nao_executado_legenda} />
      </div>

      <div className="grade-graficos">
        <section className="painel">
          <h2 className="painel-titulo">Resultado da execução</h2>
          <p className="painel-sub">{executados} de {r.total} casos executados</p>
          <div className="grafico-rosca">
            <Rosca
              segmentos={segmentosDoResumo(r)}
              tamanho={200}
              centro={<><strong>{r.percentual_executado}%</strong><span>executado</span></>}
            />
            <div className="taxa">
              <span className="muted">Taxa de sucesso</span>
              <span className="taxa-valor">{r.percentual_sucesso}%</span>
              <span className="muted">dos casos executados</span>
              <div className="barra-simples"><span style={{ width: `${r.percentual_sucesso}%` }} /></div>
            </div>
          </div>
        </section>

        <section className="painel">
          <h2 className="painel-titulo">Resultados por prioridade</h2>
          <p className="painel-sub">Onde estão as falhas mais graves</p>
          <div className="barras-prioridade">
            {porPrioridade.map((p) => (
              <div key={p.prioridade}>
                <span>{ROTULO_PRIORIDADE[p.prioridade]}</span>
                <div className="trilho">
                  <div style={{ width: `${(p.total / maiorPrioridade) * 100}%`, height: '100%' }}>
                    <BarraEmpilhada segmentos={segmentosDoResumo(p)} />
                  </div>
                </div>
                <strong>{p.total}</strong>
              </div>
            ))}
          </div>
          <LegendaResultados />
        </section>
      </div>

      <section className="tabela-card">
        <div className="tabela-card-topo">
          <h2>Casos de teste</h2>
          <div className="acoes">
            <span className="muted">Resultado</span>
            <select value={filtro} onChange={(e) => setFiltro(e.target.value as ResultadoAtual | '')} style={{ width: 200 }}>
              <option value="">Todos</option>
              {(Object.keys(ROTULO_RESULTADO) as ResultadoAtual[]).map((x) => (
                <option key={x} value={x}>{ROTULO_RESULTADO[x]}</option>
              ))}
            </select>
            <BotaoCopiarCaso className="btn" casos={casos} rotulo={`Copiar ${filtro ? 'filtrados' : 'todos'}`} />
            {!concluido && conexoesMcp.some((c) => c.ativo) && (
              <button className="btn" onClick={() => setModal({ tipo: 'mcp' })}><Download size={16} /> Importar oficiais (MCP)</button>
            )}
            {!concluido && (
              <button className="btn btn-primario" onClick={() => setModal({ tipo: 'novoCaso' })}><Plus size={18} /> Caso de teste</button>
            )}
          </div>
        </div>

        {plano.casos.length === 0 ? (
          <div className="vazio" style={{ border: 0, borderRadius: 0 }}>
            <p>Este plano ainda não tem casos de teste.</p>
            {!concluido && <button className="btn btn-primario" onClick={() => setModal({ tipo: 'novoCaso' })}><Plus size={16} /> Adicionar o primeiro caso</button>}
          </div>
        ) : (
          <table className="tabela">
            <thead>
              <tr>
                <th style={{ width: 64 }}>#</th>
                <th>Título</th>
                <th style={{ width: 150 }}>Prioridade</th>
                <th style={{ width: 190 }}>Resultado</th>
                <th className="th-direita" style={{ width: 230 }}>Ações</th>
              </tr>
            </thead>
            <tbody>
              {casos.map((c) => (
                <tr key={c.id}>
                  <td className="muted">{c.ordem}</td>
                  <td className="titulo-caso">
                    <button className="link" onClick={() => setModal({ tipo: 'executar', casoId: c.id })}>{c.titulo}</button>
                    {c.modulo_id && <span className="chip-modulo"><ModuloBadge modulo={modulos.find((m) => m.id === c.modulo_id)} /></span>}
                    {c.origem !== 'manual' && (
                      <span className={`chip origem-${c.origem}`} title={c.referencia ?? undefined}>{c.origem_rotulo}</span>
                    )}
                  </td>
                  <td><PrioridadeBadge prioridade={c.prioridade} /></td>
                  <td><ResultadoBadge resultado={c.resultado_atual} /></td>
                  <td>
                    <div className="acoes-linha">
                      <button className="btn btn-pequeno" onClick={() => setModal({ tipo: 'executar', casoId: c.id })}>
                        <Play size={13} fill="currentColor" /> {concluido ? 'Ver' : 'Executar'}
                      </button>
                      <BotaoCopiarCaso icone casos={[c]} />
                      {!concluido && (
                        <>
                          <button className="btn-icone" title="Editar" onClick={() => setModal({ tipo: 'editarCaso', caso: c })}><Pencil size={18} /></button>
                          <button
                            className="btn-icone perigo"
                            title="Remover"
                            onClick={() => acao(() => planoTesteApi.removerCaso(c.id), `Remover o caso "${c.titulo}"?`)}
                          >
                            <Trash2 size={18} />
                          </button>
                        </>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
              {casos.length === 0 && <tr><td colSpan={5} className="muted centro">Nenhum caso com esse resultado.</td></tr>}
            </tbody>
          </table>
        )}
      </section>

      {modal?.tipo === 'editarPlano' && (
        <Modal titulo="Editar plano" subtitulo={subtituloPlano} onFechar={() => setModal(null)}>
          <PlanoForm plano={plano} onCancelar={() => setModal(null)} onSalvo={() => { setModal(null); carregar(); }} />
        </Modal>
      )}
      {(modal?.tipo === 'novoCaso' || modal?.tipo === 'editarCaso') && (
        <Modal titulo={modal.tipo === 'novoCaso' ? 'Novo caso de teste' : 'Editar caso de teste'} subtitulo={subtituloPlano} onFechar={() => setModal(null)}>
          <CasoForm
            planoId={id}
            caso={modal.tipo === 'editarCaso' ? modal.caso : undefined}
            modulos={modulos}
            onCancelar={() => setModal(null)}
            onSalvo={(continuar) => { if (!continuar) setModal(null); carregar(); }}
          />
        </Modal>
      )}
      {modal?.tipo === 'mcp' && (
        <Modal titulo="Importar casos oficiais via MCP" subtitulo={subtituloPlano} onFechar={() => setModal(null)} largo>
          <ImportadorMcp conexoes={conexoesMcp} planoIdFixo={id} onImportado={() => carregar()} />
        </Modal>
      )}
      {casoExecutando && (
        <Modal titulo={casoExecutando.titulo} subtitulo={subtituloPlano} onFechar={() => setModal(null)} largo>
          <ExecucaoPainel caso={casoExecutando} podeExecutar={!concluido} planoRelease={plano.tipo === 'release'} onRegistrado={carregar} />
        </Modal>
      )}
    </>
  );
}
