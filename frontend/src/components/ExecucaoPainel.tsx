import { BotaoCopiarCaso } from './BotaoCopiarCaso';
import { Ban, Check, X } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { planoTesteApi } from '../api/planoTesteApi';
import { releaseApi } from '../api/releaseApi';
import { ROTULO_SEVERIDADE, type Caso, type Execucao, type Resultado, type Severidade } from '../types';
import { ResultadoBadge } from './Badges';
import { Campo } from './Campo';
import { useFormulario } from './useFormulario';

interface Props {
  caso: Caso;
  podeExecutar: boolean;
  /** plano do tipo release: severidade passa a ser obrigatória em falhas */
  planoRelease?: boolean;
  onRegistrado: () => void;
}

const OPCOES: { valor: Resultado; rotulo: string; icone: typeof Check }[] = [
  { valor: 'passou', rotulo: 'Passou', icone: Check },
  { valor: 'falhou', rotulo: 'Falhou', icone: X },
  { valor: 'bloqueado', rotulo: 'Bloqueado', icone: Ban },
];

const NOME_EXECUTOR = 'plano-teste:executor';

export function ExecucaoPainel({ caso, podeExecutar, planoRelease = false, onRegistrado }: Props) {
  const [historico, setHistorico] = useState<Execucao[]>([]);
  const [resultado, setResultado] = useState<Resultado>('passou');
  const [observacao, setObservacao] = useState('');
  const [executadoPor, setExecutadoPor] = useState(() => {
    try { return localStorage.getItem(NOME_EXECUTOR) ?? ''; } catch { return ''; }
  });
  const [severidade, setSeveridade] = useState<Severidade | ''>('');
  const [defeitoRef, setDefeitoRef] = useState('');
  const [evidencia, setEvidencia] = useState('');
  const [ambiente, setAmbiente] = useState('');
  const [erroLocal, setErroLocal] = useState('');
  const { salvando, erros, mensagem, enviar } = useFormulario();
  const severidadeObrigatoria = resultado === 'falhou' && (planoRelease || !!caso.caso_flow_id);
  const evidenciaObrigatoria = !!caso.evidencia_obrigatoria && resultado !== 'bloqueado';

  const carregar = () => planoTesteApi.listarExecucoes(caso.id).then(setHistorico);
  useEffect(() => { carregar(); }, [caso.id]); // eslint-disable-line react-hooks/exhaustive-deps

  const submeter = (e: FormEvent) => {
    e.preventDefault();
    if (severidadeObrigatoria && !severidade) { setErroLocal('Informe a severidade do defeito.'); return; }
    if (evidenciaObrigatoria && !evidencia.trim()) { setErroLocal('Este caso exige evidência (link, print ou log) para passou/falhou.'); return; }
    setErroLocal('');
    enviar(async () => {
      await planoTesteApi.registrarExecucao(caso.id, {
        resultado,
        observacao: observacao || null,
        executado_por: executadoPor || null,
        severidade: resultado === 'falhou' ? severidade || null : null,
        defeito_ref: resultado === 'falhou' ? defeitoRef.trim() || null : null,
        evidencia: evidencia.trim() || null,
        ambiente: ambiente.trim() || null,
      });
      try { localStorage.setItem(NOME_EXECUTOR, executadoPor); } catch { /* ignore */ }
      setObservacao(''); setSeveridade(''); setDefeitoRef(''); setEvidencia('');
      await carregar();
      onRegistrado();
    });
  };

  return (
    <div className="execucao">
      <section className="caso-detalhe">
        <div className="acoes-linha" style={{ justifyContent: 'flex-end' }}><BotaoCopiarCaso casos={[caso]} rotulo="Copiar caso" /></div>
        {caso.pre_condicoes && (<><h4>Pré-condições</h4><p className="pre">{caso.pre_condicoes}</p></>)}
        <h4>Passos</h4>
        <p className="pre">{caso.passos}</p>
        <h4>Resultado esperado</h4>
        <p className="pre">{caso.resultado_esperado}</p>
        {(caso.tipo_teste_rotulo || caso.risco_nivel || caso.evidencia_obrigatoria || (caso.criterios ?? []).length > 0) && (
          <div className="badges-linha" style={{ marginTop: 10 }}>
            {caso.tipo_teste_rotulo && <span className="badge">{caso.tipo_teste_rotulo}</span>}
            {caso.tecnica_rotulo && <span className="badge">{caso.tecnica_rotulo}</span>}
            {caso.risco_nivel && <span className={`badge badge-risco-${caso.risco_nivel}`}>Risco {caso.risco_nivel}</span>}
            {caso.evidencia_obrigatoria && <span className="badge badge-aviso">Evidência obrigatória</span>}
            {(caso.criterios ?? []).map((c) => <span key={c} className="chip">{c}</span>)}
          </div>
        )}
      </section>

      {podeExecutar ? (
        <form onSubmit={submeter} className="form">
          {(mensagem || erroLocal) && <div className="alerta erro">{mensagem || erroLocal}</div>}
          <div className="opcoes-resultado">
            {OPCOES.map((o) => (
              <button
                type="button"
                key={o.valor}
                className={`btn opcao-${o.valor} ${resultado === o.valor ? 'ativo' : ''}`}
                onClick={() => setResultado(o.valor)}
              >
                <o.icone size={16} /> {o.rotulo}
              </button>
            ))}
          </div>
          <Campo rotulo="Observação / resultado obtido" obrigatorio={resultado !== 'passou'} erro={erros.observacao}>
            <textarea rows={3} value={observacao} onChange={(e) => setObservacao(e.target.value)} />
          </Campo>
          {resultado === 'falhou' && (
            <div className="linha">
              <Campo rotulo="Severidade do defeito" obrigatorio={severidadeObrigatoria} erro={erros.severidade}>
                <select value={severidade} onChange={(e) => setSeveridade(e.target.value as Severidade | '')}>
                  <option value="">Selecione…</option>
                  {(Object.keys(ROTULO_SEVERIDADE) as Severidade[]).map((x) => <option key={x} value={x}>{ROTULO_SEVERIDADE[x]}</option>)}
                </select>
              </Campo>
              <Campo rotulo="Referência do defeito" erro={erros.defeito_ref} dica="Nº do caso/bug no Flow ou link"><input value={defeitoRef} onChange={(e) => setDefeitoRef(e.target.value)} maxLength={150} /></Campo>
            </div>
          )}
          <Campo rotulo="Evidência" obrigatorio={evidenciaObrigatoria} erro={erros.evidencia} dica="Link, print ou trecho de log">
            <textarea rows={2} value={evidencia} onChange={(e) => setEvidencia(e.target.value)} maxLength={5000} />
          </Campo>
          <Campo rotulo="Ambiente" erro={erros.ambiente}><input value={ambiente} onChange={(e) => setAmbiente(e.target.value)} maxLength={150} placeholder="Ex.: Homologação 3.07" /></Campo>
          <Campo rotulo="Executado por" erro={erros.executado_por}>
            <input value={executadoPor} onChange={(e) => setExecutadoPor(e.target.value)} />
          </Campo>
          <footer className="form-acoes">
            <button type="submit" className="btn btn-primario" disabled={salvando}>
              {salvando ? 'Registrando…' : 'Registrar execução'}
            </button>
          </footer>
        </form>
      ) : (
        <div className="alerta">Plano concluído. Reabra o plano para registrar novas execuções.</div>
      )}

      <h4>Histórico</h4>
      {historico.length === 0 ? (
        <p className="muted">Nenhuma execução registrada.</p>
      ) : (
        <ul className="historico">
          {historico.map((h) => (
            <li key={h.id}>
              <ResultadoBadge resultado={h.resultado} />
              <span className="muted">
                {new Date(h.executado_em).toLocaleString('pt-BR')}
                {h.executado_por && ` · ${h.executado_por}`}
              </span>
              {h.severidade && <span className={`badge badge-risco-${h.severidade === 'critica' ? 'critico' : h.severidade === 'alta' ? 'alto' : h.severidade === 'media' ? 'medio' : 'baixo'}`} style={{ marginLeft: 8 }}>Severidade {h.severidade_rotulo ?? h.severidade}</span>}
              {h.defeito_ref && <span className="muted"> · {h.defeito_ref}</span>}
              {h.ambiente && <span className="muted"> · {h.ambiente}</span>}
              {h.observacao && <p className="pre">{h.observacao}</p>}
              {h.evidencia && <p className="pre muted">Evidência: {h.evidencia}</p>}
              {h.resultado === 'falhou' && podeExecutar && (
                <label className="radio">
                  <input type="checkbox" checked={!!h.defeito_resolvido} onChange={(e) => releaseApi.marcarDefeitoResolvido(h.id, e.target.checked).then(() => { carregar(); onRegistrado(); }).catch(() => {})} /> Defeito resolvido
                </label>
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
