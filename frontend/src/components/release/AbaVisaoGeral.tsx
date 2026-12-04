import { Plus, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { releaseApi } from '../../api/releaseApi';
import { mensagemErro } from '../../api/client';
import { ROTULO_STATUS_QA, type CriterioQa, type DecisaoGoNoGo, type ReleaseDetalhe, type StatusQaCaso } from '../../types';
import { Campo } from '../Campo';
import { BarraEmpilhada, COR, Rosca } from '../Graficos';
import { Modal } from '../Modal';
import { GoNoGoBadge, dataHora, pct } from './BadgesRelease';

interface Form {
  objetivo: string; escopo: string; fora_escopo: string; abordagem: string; ambiente: string; criterios_suspensao: string;
  meta_execucao: string; meta_aprovacao: string; limite_defeitos_criticos: string; limite_defeitos_altos: string;
  data_inicio_testes: string; data_fim_testes: string;
  criterios_entrada: CriterioQa[]; criterios_saida: CriterioQa[];
}

const formDoPlano = (d: ReleaseDetalhe): Form => {
  const p = d.plano;
  return {
    objetivo: p.objetivo ?? '', escopo: p.escopo ?? '', fora_escopo: p.fora_escopo ?? '', abordagem: p.abordagem ?? '', ambiente: p.ambiente ?? '',
    criterios_suspensao: p.criterios_suspensao ?? '',
    meta_execucao: p.meta_execucao?.toString() ?? '', meta_aprovacao: p.meta_aprovacao?.toString() ?? '',
    limite_defeitos_criticos: p.limite_defeitos_criticos?.toString() ?? '', limite_defeitos_altos: p.limite_defeitos_altos?.toString() ?? '',
    data_inicio_testes: p.data_inicio_testes ?? '', data_fim_testes: p.data_fim_testes ?? '',
    criterios_entrada: (p.criterios_entrada ?? []).map((c) => ({ ...c })), criterios_saida: (p.criterios_saida ?? []).map((c) => ({ ...c })),
  };
};

function ListaCriterios({ itens, onChange, desabilitado }: { itens: CriterioQa[]; onChange: (v: CriterioQa[]) => void; desabilitado: boolean }) {
  const [novo, setNovo] = useState('');
  return (
    <ul className="lista-check">
      {itens.map((c, i) => (
        <li key={i}>
          <label>
            <input type="checkbox" checked={c.atendido} disabled={desabilitado} onChange={(e) => onChange(itens.map((x, j) => (j === i ? { ...x, atendido: e.target.checked } : x)))} />
            <span>{c.descricao}</span>
          </label>
          {!desabilitado && <button type="button" className="btn-icone" title="Remover" onClick={() => onChange(itens.filter((_, j) => j !== i))}><X size={16} /></button>}
        </li>
      ))}
      {!desabilitado && (
        <li className="nova">
          <input value={novo} onChange={(e) => setNovo(e.target.value)} placeholder="Novo critério" maxLength={500}
            onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); if (novo.trim()) { onChange([...itens, { descricao: novo.trim(), atendido: false }]); setNovo(''); } } }} />
          <button type="button" className="btn btn-pequeno" onClick={() => { if (novo.trim()) { onChange([...itens, { descricao: novo.trim(), atendido: false }]); setNovo(''); } }}><Plus size={14} /> Adicionar</button>
        </li>
      )}
    </ul>
  );
}

export function AbaVisaoGeral({ dados, onAlterado }: { dados: ReleaseDetalhe; onAlterado: () => void }) {
  const { plano, metricas: m, go_no_go: g } = dados;
  const concluido = plano.status === 'concluido';
  const [f, setF] = useState<Form>(() => formDoPlano(dados));
  const [erro, setErro] = useState('');
  const [ok, setOk] = useState('');
  const [salvando, setSalvando] = useState(false);
  const [decidindo, setDecidindo] = useState<DecisaoGoNoGo | null>(null);
  const set = (k: keyof Form) => (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value });
  const num = (v: string) => (v.trim() === '' ? null : Number(v));

  const salvar = async (e: FormEvent) => {
    e.preventDefault();
    setSalvando(true); setErro(''); setOk('');
    try {
      await releaseApi.atualizarParametros(plano.id, {
        objetivo: f.objetivo || null, escopo: f.escopo || null, fora_escopo: f.fora_escopo || null, abordagem: f.abordagem || null,
        ambiente: f.ambiente || null, criterios_suspensao: f.criterios_suspensao || null,
        meta_execucao: num(f.meta_execucao), meta_aprovacao: num(f.meta_aprovacao),
        limite_defeitos_criticos: num(f.limite_defeitos_criticos), limite_defeitos_altos: num(f.limite_defeitos_altos),
        data_inicio_testes: f.data_inicio_testes || null, data_fim_testes: f.data_fim_testes || null,
        criterios_entrada: f.criterios_entrada, criterios_saida: f.criterios_saida,
      });
      setOk('Parâmetros de QA salvos.');
      onAlterado();
    } catch (x) {
      setErro(mensagemErro(x, 'Erro ao salvar os parâmetros.'));
    } finally {
      setSalvando(false);
    }
  };

  const ct = m.casos_teste;
  const cf = m.casos_flow;
  const da = m.defeitos_abertos;
  const seg = [
    { chave: 'Passou', valor: ct.passou, cor: COR.passou },
    { chave: 'Falhou', valor: ct.falhou, cor: COR.falhou },
    { chave: 'Bloqueado', valor: ct.bloqueado, cor: COR.bloqueado },
    { chave: 'Não executado', valor: ct.nao_executado, cor: COR.nao_executado },
  ];

  return (
    <>
      <div className="grade-indicadores">
        <div className="indicador"><div className="indicador-rotulo">Taxa de execução</div><div className="indicador-valor">{pct(m.taxa_execucao)}</div><div className="indicador-detalhe">{ct.executados} de {ct.total} casos de teste</div></div>
        <div className="indicador"><div className="indicador-rotulo">Taxa de aprovação</div><div className="indicador-valor">{pct(m.taxa_aprovacao)}</div><div className="indicador-detalhe">{ct.passou} passaram</div></div>
        <div className="indicador"><div className="indicador-rotulo">Cobertura de critérios</div><div className="indicador-valor">{pct(m.cobertura_criterios.percentual)}</div><div className="indicador-detalhe">{m.cobertura_criterios.cobertos} de {m.cobertura_criterios.total} CA</div></div>
        <div className="indicador"><div className="indicador-rotulo">Defeitos abertos</div><div className="indicador-valor">{da.total}</div><div className="indicador-detalhe">{da.critica} crít. · {da.alta} altos · {da.media} méd. · {da.baixa} baixos</div></div>
      </div>

      <div className="grade-graficos">
        <section className="painel">
          <h2 className="painel-titulo">Casos do Flow por status de QA</h2>
          <p className="painel-sub">{cf.total} caso(s) · {cf.avaliados} avaliado(s) · {cf.reprovados} reprovado(s) · {cf.sem_commit} sem análise de commit</p>
          {(Object.keys(cf.por_status_qa) as StatusQaCaso[]).map((s) => (
            <div key={s} className="progresso-plano">
              <div className="linha-entre"><span>{ROTULO_STATUS_QA[s]}</span><span>{cf.por_status_qa[s]}</span></div>
              <BarraEmpilhada fina total={Math.max(cf.total, 1)} segmentos={[{ chave: ROTULO_STATUS_QA[s], valor: cf.por_status_qa[s], cor: s === 'aprovado' ? COR.passou : s === 'reprovado' ? COR.falhou : s === 'bloqueado' ? COR.bloqueado : COR.nao_executado }]} />
            </div>
          ))}
        </section>
        <section className="painel">
          <h2 className="painel-titulo">Casos de teste</h2>
          <p className="painel-sub">Cobertura de risco alto/crítico: {pct(m.cobertura_risco.percentual)} · casos do Flow cobertos: {pct(m.cobertura_casos_flow.percentual)}</p>
          <div className="grafico-rosca">
            <Rosca segmentos={seg} tamanho={170} centro={<><strong>{pct(m.taxa_execucao)}</strong><span>executado</span></>} />
            <div className="legenda-tabela">
              {seg.map((l) => (<div key={l.chave}><i className="quadrado" style={{ background: l.cor }} /><span>{l.chave}</span><strong>{l.valor}</strong></div>))}
            </div>
          </div>
        </section>
      </div>

      <section className="painel">
        <div className="linha-entre">
          <div>
            <h2 className="painel-titulo">Go / No-Go</h2>
            <p className="painel-sub" style={{ marginBottom: 8 }}>Sugestão calculada pelas métricas; a decisão final é humana.</p>
          </div>
          <div className="linha-inline">
            <span className="muted">Sugerido:</span> <GoNoGoBadge valor={g.sugestao} />
          </div>
        </div>
        {g.motivos.length > 0 && <ul className="gonogo-motivos">{g.motivos.map((x, i) => <li key={i}>{x}</li>)}</ul>}
        <h4>Critérios de saída</h4>
        <ul className="lista-check">
          {g.criterios_saida.map((c, i) => (<li key={i}><label><input type="checkbox" checked={c.atendido} readOnly disabled /><span>{c.descricao}</span></label></li>))}
        </ul>
        <h4>Decisão registrada</h4>
        {plano.decisao_go_no_go ? (
          <p>
            <GoNoGoBadge valor={plano.decisao_go_no_go} />{' '}
            <span className="muted">por {plano.decisao_por ?? '—'} em {dataHora(plano.decisao_em)}</span>
            {plano.decisao_justificativa && <span className="pre" style={{ display: 'block', marginTop: 6 }}>{plano.decisao_justificativa}</span>}
          </p>
        ) : <p className="muted">Nenhuma decisão registrada.</p>}
        <div className="acoes">
          <button className="btn btn-primario" onClick={() => setDecidindo('go')}>Registrar Go</button>
          <button className="btn" onClick={() => setDecidindo('go_com_ressalvas')}>Go com ressalvas</button>
          <button className="btn btn-perigo" onClick={() => setDecidindo('no_go')}>No-Go</button>
        </div>
      </section>

      <form className="painel form" onSubmit={salvar}>
        <h2 className="painel-titulo">Parâmetros de QA</h2>
        <p className="painel-sub">Plano de teste da release (ISTQB / IEEE 829).{concluido && ' Plano concluído: reabra para editar.'}</p>
        {erro && <div className="alerta erro">{erro}</div>}
        {ok && <div className="alerta sucesso">{ok}</div>}
        <fieldset disabled={concluido} style={{ border: 0, padding: 0, margin: 0, display: 'contents' }}>
          <Campo rotulo="Objetivo"><textarea rows={2} value={f.objetivo} onChange={set('objetivo')} /></Campo>
          <div className="linha">
            <Campo rotulo="Escopo"><textarea rows={3} value={f.escopo} onChange={set('escopo')} /></Campo>
            <Campo rotulo="Fora de escopo"><textarea rows={3} value={f.fora_escopo} onChange={set('fora_escopo')} /></Campo>
          </div>
          <Campo rotulo="Abordagem / estratégia"><textarea rows={3} value={f.abordagem} onChange={set('abordagem')} /></Campo>
          <div className="linha">
            <Campo rotulo="Ambiente"><input value={f.ambiente} onChange={set('ambiente')} maxLength={150} placeholder="Ex.: Homologação 3.07" /></Campo>
            <div className="linha">
              <Campo rotulo="Início dos testes"><input type="date" value={f.data_inicio_testes} onChange={set('data_inicio_testes')} /></Campo>
              <Campo rotulo="Fim dos testes"><input type="date" value={f.data_fim_testes} onChange={set('data_fim_testes')} /></Campo>
            </div>
          </div>
          <div className="linha">
            <div className="linha">
              <Campo rotulo="Meta de execução (%)"><input type="number" min={0} max={100} value={f.meta_execucao} onChange={set('meta_execucao')} /></Campo>
              <Campo rotulo="Meta de aprovação (%)"><input type="number" min={0} max={100} value={f.meta_aprovacao} onChange={set('meta_aprovacao')} /></Campo>
            </div>
            <div className="linha">
              <Campo rotulo="Máx. defeitos críticos abertos"><input type="number" min={0} max={255} value={f.limite_defeitos_criticos} onChange={set('limite_defeitos_criticos')} /></Campo>
              <Campo rotulo="Máx. defeitos altos abertos"><input type="number" min={0} max={255} value={f.limite_defeitos_altos} onChange={set('limite_defeitos_altos')} /></Campo>
            </div>
          </div>
          <div className="linha">
            <div><h4>Critérios de entrada</h4><ListaCriterios itens={f.criterios_entrada} onChange={(v) => setF({ ...f, criterios_entrada: v })} desabilitado={concluido} /></div>
            <div><h4>Critérios de saída</h4><ListaCriterios itens={f.criterios_saida} onChange={(v) => setF({ ...f, criterios_saida: v })} desabilitado={concluido} /></div>
          </div>
          <Campo rotulo="Critérios de suspensão e retomada"><textarea rows={2} value={f.criterios_suspensao} onChange={set('criterios_suspensao')} /></Campo>
        </fieldset>
        {!concluido && <footer className="form-acoes"><button className="btn btn-primario" disabled={salvando}>{salvando ? 'Salvando…' : 'Salvar parâmetros'}</button></footer>}
      </form>

      {decidindo && <ModalDecisao planoId={plano.id} decisao={decidindo} onFechar={() => setDecidindo(null)} onSalvo={() => { setDecidindo(null); onAlterado(); }} />}
    </>
  );
}

function ModalDecisao({ planoId, decisao, onFechar, onSalvo }: { planoId: number; decisao: DecisaoGoNoGo; onFechar: () => void; onSalvo: () => void }) {
  const [justificativa, setJustificativa] = useState('');
  const [por, setPor] = useState(() => { try { return localStorage.getItem('plano-teste:executor') ?? ''; } catch { return ''; } });
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);
  const obrigatoria = decisao !== 'go';
  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    if (obrigatoria && !justificativa.trim()) { setErro('A justificativa é obrigatória para No-Go e Go com ressalvas.'); return; }
    setSalvando(true);
    try {
      await releaseApi.registrarDecisao(planoId, decisao, justificativa.trim() || null, por.trim() || null);
      onSalvo();
    } catch (x) {
      setErro(mensagemErro(x, 'Erro ao registrar a decisão.'));
      setSalvando(false);
    }
  };
  return (
    <Modal titulo="Registrar decisão" subtitulo={<GoNoGoBadge valor={decisao} />} onFechar={onFechar}>
      <form className="form" onSubmit={enviar}>
        {erro && <div className="alerta erro">{erro}</div>}
        <Campo rotulo="Justificativa" obrigatorio={obrigatoria}><textarea rows={4} value={justificativa} onChange={(e) => setJustificativa(e.target.value)} autoFocus /></Campo>
        <Campo rotulo="Responsável"><input value={por} onChange={(e) => setPor(e.target.value)} /></Campo>
        <footer className="form-acoes form-rodape">
          <button type="button" className="btn" onClick={onFechar}>Cancelar</button>
          <button className="btn btn-primario" disabled={salvando}>{salvando ? 'Registrando…' : 'Registrar'}</button>
        </footer>
      </form>
    </Modal>
  );
}
