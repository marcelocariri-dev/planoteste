import { useRef, useState, type FormEvent } from 'react';
import { planoTesteApi } from '../api/planoTesteApi';
import { ROTULO_PRIORIDADE, type Caso, type CasoInput, type Modulo, type Prioridade } from '../types';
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

export function CasoForm({ planoId, caso, modulos = [], onSalvo, onCancelar }: Props) {
  const inicial = (): CasoInput => ({
    titulo: caso?.titulo ?? '',
    pre_condicoes: caso?.pre_condicoes ?? '',
    passos: caso?.passos ?? '',
    resultado_esperado: caso?.resultado_esperado ?? '',
    prioridade: caso?.prioridade ?? 'alta',
    modulo_id: caso?.modulo_id ?? null,
  });
  const [dados, setDados] = useState<CasoInput>(inicial);
  const [criarOutro, setCriarOutro] = useState(false);
  const [salvos, setSalvos] = useState(0);
  const titulo = useRef<HTMLInputElement>(null);
  const { salvando, erros, mensagem, enviar } = useFormulario();
  const set = (campo: keyof CasoInput) => (e: { target: { value: string } }) => setDados({ ...dados, [campo]: e.target.value });

  const submeter = (e: FormEvent) => {
    e.preventDefault();
    enviar(async () => {
      if (caso) await planoTesteApi.atualizarCaso(caso.id, dados);
      else await planoTesteApi.adicionarCaso(planoId, dados);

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
      {mensagem && <div className="alerta erro">{mensagem}</div>}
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
