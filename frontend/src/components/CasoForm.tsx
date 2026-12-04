import { useRef, useState, type FormEvent } from 'react';
import { planoTesteApi } from '../api/planoTesteApi';
import { ROTULO_NIVEL_RISCO, ROTULO_PRIORIDADE, ROTULO_TECNICA, ROTULO_TIPO_TESTE, type Caso, type CasoInput, type Modulo, type NivelRisco, type Prioridade, type TecnicaTeste, type TipoTeste } from '../types';
import { Campo } from './Campo';
import { useFormulario } from './useFormulario';

interface Props {
  planoId: number;
  caso?: Caso;
  modulos?: Modulo[];
  /** continuar = true quando "Criar outro caso após salvar" está marcado */
  onSalvo: (continuar: boolean) => void;
  onCancelar: () => void;
}

const nivelRisco = (pi: number): NivelRisco => (pi >= 9 ? 'critico' : pi >= 6 ? 'alto' : pi >= 3 ? 'medio' : 'baixo');

export function CasoForm({ planoId, caso, modulos = [], onSalvo, onCancelar }: Props) {
  const inicial = (): CasoInput => ({
    titulo: caso?.titulo ?? '',
    pre_condicoes: caso?.pre_condicoes ?? '',
    passos: caso?.passos ?? '',
    resultado_esperado: caso?.resultado_esperado ?? '',
    prioridade: caso?.prioridade ?? 'alta',
    modulo_id: caso?.modulo_id ?? null,
    caso_flow_id: caso?.caso_flow_id ?? null,
    tipo_teste: caso?.tipo_teste ?? 'funcional',
    tecnica: caso?.tecnica ?? null,
    risco_probabilidade: caso?.risco_probabilidade ?? null,
    risco_impacto: caso?.risco_impacto ?? null,
    evidencia_obrigatoria: caso?.evidencia_obrigatoria ?? false,
    criterios: caso?.criterios ?? [],
    requisito_ref: caso?.requisito_ref ?? null,
    automatizado: caso?.automatizado ?? false,
  });
  const [criteriosTexto, setCriteriosTexto] = useState((caso?.criterios ?? []).join(', '));
  const [dados, setDados] = useState<CasoInput>(inicial);
  const [criarOutro, setCriarOutro] = useState(false);
  const [salvos, setSalvos] = useState(0);
  const [erroLocal, setErroLocal] = useState('');
  const titulo = useRef<HTMLInputElement>(null);
  const { salvando, erros, mensagem, enviar } = useFormulario();
  const nivel: NivelRisco | null = dados.risco_probabilidade && dados.risco_impacto ? nivelRisco(dados.risco_probabilidade * dados.risco_impacto) : null;
  const set = (campo: keyof CasoInput) => (e: { target: { value: string } }) => setDados({ ...dados, [campo]: e.target.value });

  const submeter = (e: FormEvent) => {
    e.preventDefault();
    if (!!dados.risco_probabilidade !== !!dados.risco_impacto) {
      setErroLocal('Informe probabilidade e impacto do risco (ou deixe os dois em branco).');
      return;
    }
    setErroLocal('');
    const payload: CasoInput = {
      ...dados,
      criterios: criteriosTexto.split(/[,;\s]+/).map((c) => c.trim().toUpperCase()).filter(Boolean),
      requisito_ref: dados.requisito_ref?.trim() || null,
    };
    enviar(async () => {
      if (caso) await planoTesteApi.atualizarCaso(caso.id, payload);
      else await planoTesteApi.adicionarCaso(planoId, payload);

      if (!caso && criarOutro) {
        // mantém prioridade, módulo e pré-condições para agilizar casos parecidos
        setDados((d) => ({ ...d, titulo: '', passos: '', resultado_esperado: '' }));
        setSalvos((n) => n + 1);
        titulo.current?.focus();
      }
      onSalvo(!caso && criarOutro);
    });
  };

  return (
    <form onSubmit={submeter} className="form">
      {(mensagem || erroLocal) && <div className="alerta erro">{mensagem || erroLocal}</div>}
      {salvos > 0 && <div className="alerta sucesso">{salvos} caso(s) salvo(s). Continue com o próximo.</div>}

      <Campo rotulo="Título" obrigatorio erro={erros.titulo} dica="Descreva o cenário em poucas palavras.">
        <input ref={titulo} value={dados.titulo} onChange={set('titulo')} maxLength={200} autoFocus placeholder="Ex.: Venda com PIX" />
      </Campo>

      <div className="linha">
        <Campo rotulo="Prioridade" obrigatorio erro={erros.prioridade}>
          <select value={dados.prioridade} onChange={set('prioridade')}>
            {(Object.keys(ROTULO_PRIORIDADE) as Prioridade[]).reverse().map((p) => (
              <option key={p} value={p}>{ROTULO_PRIORIDADE[p]}</option>
            ))}
          </select>
        </Campo>
        <Campo rotulo="Módulo" erro={erros.modulo_id}>
          <select value={dados.modulo_id ?? ''} onChange={(e) => setDados({ ...dados, modulo_id: Number(e.target.value) || null })}>
            <option value="">{modulos.length ? 'Ex.: PDV' : 'Nenhum módulo cadastrado'}</option>
            {modulos.map((m) => <option key={m.id} value={m.id}>{m.tag} · {m.nome}</option>)}
          </select>
        </Campo>
      </div>

      <Campo rotulo="Pré-condições" erro={erros.pre_condicoes}>
        <input value={dados.pre_condicoes ?? ''} onChange={set('pre_condicoes')} placeholder="Ex.: Caixa aberto e certificado válido" />
      </Campo>

      <Campo rotulo="Passos" obrigatorio erro={erros.passos} dica="Um passo por linha.">
        <textarea rows={5} value={dados.passos} onChange={set('passos')} placeholder={'1. Adicionar item ao carrinho\n2. Selecionar forma de pagamento\n3. Finalizar venda'} />
      </Campo>

      <Campo rotulo="Resultado esperado" obrigatorio erro={erros.resultado_esperado}>
        <textarea rows={3} value={dados.resultado_esperado} onChange={set('resultado_esperado')} placeholder="NFC-e autorizada e DANFE impresso" />
      </Campo>

      <details className="detalhes-expansivel" open={!!caso?.caso_flow_id || undefined}>
        <summary>Parâmetros de QA (opcional)</summary>
        <div className="form" style={{ marginTop: 12 }}>
          <div className="linha">
            <Campo rotulo="Tipo de teste" erro={erros.tipo_teste}>
              <select value={dados.tipo_teste ?? 'funcional'} onChange={(e) => setDados({ ...dados, tipo_teste: e.target.value as TipoTeste })}>
                {(Object.keys(ROTULO_TIPO_TESTE) as TipoTeste[]).map((t) => <option key={t} value={t}>{ROTULO_TIPO_TESTE[t]}</option>)}
              </select>
            </Campo>
            <Campo rotulo="Técnica de design" erro={erros.tecnica}>
              <select value={dados.tecnica ?? ''} onChange={(e) => setDados({ ...dados, tecnica: (e.target.value || null) as TecnicaTeste | null })}>
                <option value="">Não informada</option>
                {(Object.keys(ROTULO_TECNICA) as TecnicaTeste[]).map((t) => <option key={t} value={t}>{ROTULO_TECNICA[t]}</option>)}
              </select>
            </Campo>
          </div>
          <div className="linha">
            <Campo rotulo="Risco: probabilidade" erro={erros.risco_probabilidade}>
              <select value={dados.risco_probabilidade ?? ''} onChange={(e) => setDados({ ...dados, risco_probabilidade: Number(e.target.value) || null })}>
                <option value="">—</option><option value={1}>1 · Baixa</option><option value={2}>2 · Média</option><option value={3}>3 · Alta</option>
              </select>
            </Campo>
            <Campo rotulo="Risco: impacto" erro={erros.risco_impacto} dica={nivel ? `Nível de risco: ${ROTULO_NIVEL_RISCO[nivel]}` : undefined}>
              <select value={dados.risco_impacto ?? ''} onChange={(e) => setDados({ ...dados, risco_impacto: Number(e.target.value) || null })}>
                <option value="">—</option><option value={1}>1 · Baixo</option><option value={2}>2 · Médio</option><option value={3}>3 · Alto</option>
              </select>
            </Campo>
          </div>
          <div className="linha">
            <Campo rotulo="Critérios cobertos" erro={erros.criterios} dica="Códigos separados por vírgula. Ex.: CA-01, CA-02"><input value={criteriosTexto} onChange={(e) => setCriteriosTexto(e.target.value)} /></Campo>
            <Campo rotulo="Requisito de referência" erro={erros.requisito_ref}><input value={dados.requisito_ref ?? ''} onChange={(e) => setDados({ ...dados, requisito_ref: e.target.value })} maxLength={150} /></Campo>
          </div>
          <label className="radio"><input type="checkbox" checked={!!dados.evidencia_obrigatoria} onChange={(e) => setDados({ ...dados, evidencia_obrigatoria: e.target.checked })} /> Evidência obrigatória ao executar</label>
          <label className="radio"><input type="checkbox" checked={!!dados.automatizado} onChange={(e) => setDados({ ...dados, automatizado: e.target.checked })} /> Automatizado</label>
        </div>
      </details>

      {!caso && (
        <label className="radio">
          <input type="checkbox" checked={criarOutro} onChange={(e) => setCriarOutro(e.target.checked)} />
          Criar outro caso após salvar
        </label>
      )}

      <footer className="form-acoes form-rodape">
        <button type="button" className="btn" onClick={onCancelar}>{salvos > 0 ? 'Fechar' : 'Cancelar'}</button>
        <button type="submit" className="btn btn-primario" disabled={salvando}>
          {salvando ? 'Salvando…' : 'Salvar caso'}
        </button>
      </footer>
    </form>
  );
}
