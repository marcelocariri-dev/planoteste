import { Hash } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { copiar } from '../../lib/util';
import { copiarMarcador } from '../../lib/casoTexto';
import { renderizarRegra } from '../../lib/markdown';
import type { AnaliseRegra, TipoMarcador } from '../../types';
import { IconeMarcador } from '../RegraBadges';

interface Props {
  valor: string;
  onChange: (v: string) => void;
  somenteLeitura: boolean;
  analise: AnaliseRegra | null;
}

type Modo = 'dividir' | 'editar' | 'visualizar';

const MODELO = `## Contexto
Descreva o cenário atual e o problema.

## Objetivo
O que a melhoria/novo módulo deve resolver.

## Escopo
**Dentro do escopo:**
-

**Fora do escopo:**
-

## Regras de negócio
::: regra RN01 - Nome da regra
Descrição da regra.
:::

## Critérios de aceite
::: criterio
Dado ... Quando ... Então ...
:::

## Casos de teste
::: caso #CT-01 [alta] Título do caso
Pré-condições:
Passos:
1.
Resultado esperado:

::: criterio
Critério de aceite específico deste caso.
:::
:::

## Exceções
::: excecao
Comportamento em situações de exceção.
:::

## Dúvidas em aberto
::: duvida
Pergunta para PM/PO.
:::
`;

const TAGS: { tipo: TipoMarcador; rotulo: string; dica: string }[] = [
  { tipo: 'caso', rotulo: 'Caso', dica: 'Marca o trecho como caso de teste (vira caso no plano)' },
  { tipo: 'regra', rotulo: 'Regra', dica: 'Regra de negócio (RN)' },
  { tipo: 'criterio', rotulo: 'Critério', dica: 'Critério de aceite' },
  { tipo: 'excecao', rotulo: 'Exceção', dica: 'Fluxo de exceção' },
  { tipo: 'duvida', rotulo: 'Dúvida', dica: 'Dúvida para PM/PO responder' },
  { tipo: 'xml', rotulo: 'XML', dica: 'Bloco para colar estrutura XML (mantém o texto exatamente como colado)' },
  { tipo: 'json', rotulo: 'JSON', dica: 'Bloco para colar estrutura JSON (mantém o texto exatamente como colado)' },
];

const CASO_SEM_NUMERO = /^(\s*:::\s*caso)\b(?!\s*(?:\[[^\]]*\]\s*)?#)/;

/** Próximo número "CT-nn" com base nos números já usados no texto. */
function proximoNumero(texto: string, deslocamento = 0): string {
  const usados = [...texto.matchAll(/:::\s*caso\b[^\n]*?#CT-(\d+)/g)].map((m) => Number(m[1]));
  const n = (usados.length ? Math.max(...usados) : 0) + 1 + deslocamento;
  return `CT-${String(n).padStart(2, '0')}`;
}

/** Coloca número nos casos que ainda não têm, na ordem do documento. */
export function numerarCasos(texto: string): string {
  let deslocamento = 0;
  const base = texto;
  return texto
    .split('\n')
    .map((linha) => (CASO_SEM_NUMERO.test(linha) ? linha.replace(CASO_SEM_NUMERO, `$1 #${proximoNumero(base, deslocamento++)}`) : linha))
    .join('\n');
}

/** A posição está dentro de um bloco "caso" ainda aberto? */
function dentroDeCaso(texto: string, pos: number): boolean {
  const pilha: string[] = [];
  const codigo = () => pilha.length > 0 && ['xml', 'json'].includes(pilha[pilha.length - 1]);
  for (const linha of texto.slice(0, pos).split('\n').slice(0, -1)) {
    if (codigo()) { // dentro de XML/JSON só o ":::" sozinho fecha
      if (/^\s*:::\s*$/.test(linha)) pilha.pop();
      continue;
    }
    const m = linha.match(/^\s*:::\s*(caso|regra|criterio|excecao|duvida|xml|json)\b/);
    if (m) {
      if (m[1] === 'caso') pilha.length = 0, pilha.push('caso');
      else {
        if (m[1] !== 'xml' && m[1] !== 'json') while (pilha.length && pilha[pilha.length - 1] !== 'caso') pilha.pop();
        pilha.push(m[1]);
      }
    } else if (/^\s*:::\s*$/.test(linha)) pilha.pop();
  }
  return pilha.length > 0 && pilha[pilha.length - 1] === 'caso';
}

/** Verificações rápidas de completude do documento. */
function checklist(texto: string, a: AnaliseRegra | null) {
  const c = a?.contagem_marcadores;
  return [
    { ok: /^#+\s*contexto/im.test(texto), rotulo: 'Seção "Contexto"' },
    { ok: /^#+\s*objetivo/im.test(texto), rotulo: 'Seção "Objetivo"' },
    { ok: (c?.regra ?? 0) > 0, rotulo: 'Pelo menos 1 regra marcada' },
    { ok: (c?.criterio ?? 0) > 0, rotulo: 'Critérios de aceite' },
    { ok: (c?.caso ?? 0) > 0, rotulo: 'Casos de teste marcados' },
    { ok: (c?.duvida ?? 0) === 0, rotulo: c?.duvida ? `${c.duvida} dúvida(s) em aberto` : 'Sem dúvidas em aberto' },
  ];
}

export function EditorRegra({ valor, onChange, somenteLeitura, analise }: Props) {
  const ref = useRef<HTMLTextAreaElement>(null);
  const [modo, setModo] = useState<Modo>(somenteLeitura ? 'visualizar' : 'dividir');
  const html = useMemo(() => renderizarRegra(valor), [valor]);

  const aoClicarPreview = async (e: React.MouseEvent<HTMLDivElement>) => {
    const alvo = e.target as HTMLElement;
    const botaoCodigo = alvo.closest<HTMLButtonElement>('[data-copiar-codigo]');
    const botao = botaoCodigo ?? alvo.closest<HTMLButtonElement>('[data-copiar]');
    const caixa = botao?.closest<HTMLElement>('.marcador');
    if (!botao || !caixa) return;
    const rotulo = botaoCodigo ? 'Copiar' : 'Copiar caso';
    const ok = botaoCodigo ? await copiar(caixa.querySelector('pre')?.textContent ?? '') : await copiarMarcador(caixa);
    botao.textContent = ok ? 'Copiado!' : 'Falhou';
    setTimeout(() => { botao.textContent = rotulo; }, 1800);
  };

  /** Substitui a seleção e depois seleciona [selIni, selFim] relativos ao texto inserido. */
  function inserir(texto: string, selIni = texto.length, selFim = selIni) {
    const ta = ref.current;
    if (!ta) return;
    const { selectionStart: s, selectionEnd: e } = ta;
    onChange(valor.slice(0, s) + texto + valor.slice(e));
    requestAnimationFrame(() => {
      ta.focus();
      ta.setSelectionRange(s + selIni, s + selFim);
    });
  }

  function envolver(antes: string, depois: string, exemplo: string) {
    const ta = ref.current!;
    const sel = valor.slice(ta.selectionStart, ta.selectionEnd) || exemplo;
    inserir(antes + sel + depois, antes.length, antes.length + sel.length);
  }

  function prefixarLinhas(prefixo: (i: number) => string) {
    const ta = ref.current!;
    const ini = valor.lastIndexOf('\n', ta.selectionStart - 1) + 1;
    ta.setSelectionRange(ini, ta.selectionEnd);
    const sel = valor.slice(ini, ta.selectionEnd) || 'item';
    inserir(sel.split('\n').map((l, i) => prefixo(i) + l).join('\n'));
  }

  function marcar(tipo: TipoMarcador) {
    const ta = ref.current!;
    const { selectionStart: s, selectionEnd: e } = ta;
    const sel = valor.slice(s, e).trim();
    const quebraAntes = s > 0 && valor[s - 1] !== '\n' ? '\n' : '';
    if (tipo === 'xml' || tipo === 'json') {
      // o texto selecionado (ou um exemplo) entra literalmente no bloco
      const exemplo = tipo === 'xml' ? '<raiz>\n  <campo>valor</campo>\n</raiz>' : '{\n  "campo": "valor"\n}';
      const corpo = valor.slice(s, e).replace(/^\n+|\n+$/g, '') || exemplo;
      const cab = `${quebraAntes}::: ${tipo} `;
      inserir(`${cab}\n${corpo}\n:::\n`, cab.length - 1, cab.length - 1);
      return;
    }
    const abre = `${quebraAntes}::: ${tipo}${tipo === 'caso' ? ` #${proximoNumero(valor)} [media]` : ''} `;

    if (sel) {
      // primeira linha selecionada vira o título; o resto vira o corpo do bloco
      const [primeira, ...resto] = sel.split('\n');
      const titulo = primeira.replace(/^[#>*\-\d.\s]+/, '').trim().slice(0, 120);
      const corpo = resto.join('\n').trim();
      inserir(`${abre}${titulo}\n${corpo ? corpo + '\n' : ''}:::\n`, abre.length, abre.length + titulo.length);
      return;
    }

    const titulo = tipo === 'caso' ? 'Título do caso' : 'Título';
    const corpo = tipo === 'caso' ? 'Pré-condições: \nPassos:\n1. \nResultado esperado: ' : 'Descreva aqui.';
    inserir(`${abre}${titulo}\n${corpo}\n:::\n`, abre.length, abre.length + titulo.length);
  }

  function irParaLinha(linha: number) {
    if (modo === 'visualizar') setModo('dividir');
    const pos = valor.split('\n').slice(0, linha - 1).join('\n').length + (linha > 1 ? 1 : 0);
    requestAnimationFrame(() => {
      const ta = ref.current;
      if (!ta) return;
      ta.focus();
      ta.setSelectionRange(pos, pos);
      const alturaLinha = parseFloat(getComputedStyle(ta).lineHeight) || 20;
      ta.scrollTop = Math.max(0, (linha - 3) * alturaLinha);
    });
  }

  const itens = checklist(valor, analise);
  const semNumero = valor.split('\n').filter((l) => CASO_SEM_NUMERO.test(l)).length;
  const [cursorNoCaso, setCursorNoCaso] = useState(false);
  const atualizarCursor = () => setCursorNoCaso(!!ref.current && dentroDeCaso(valor, ref.current.selectionStart));

  return (
    <div className="editor-regra">
      <div className="editor-barra">
        {!somenteLeitura && modo !== 'visualizar' && (
          <>
            <div className="grupo-ferramentas">
              <button type="button" title="Título" onClick={() => prefixarLinhas(() => '## ')}>H</button>
              <button type="button" title="Negrito" onClick={() => envolver('**', '**', 'texto')}><b>B</b></button>
              <button type="button" title="Itálico" onClick={() => envolver('_', '_', 'texto')}><i>I</i></button>
              <button type="button" title="Lista" onClick={() => prefixarLinhas(() => '- ')}>•</button>
              <button type="button" title="Lista numerada" onClick={() => prefixarLinhas((i) => `${i + 1}. `)}>1.</button>
              <button type="button" title="Checklist" onClick={() => prefixarLinhas(() => '- [ ] ')}>☐</button>
              <button type="button" title="Tabela" onClick={() => inserir('\n| Campo | Regra |\n|---|---|\n|  |  |\n')}>▦</button>
            </div>
            <div className="grupo-ferramentas grupo-tags">
              <span className="muted pequeno">Marcar como:</span>
              {TAGS.map((t) => (
                <button type="button" key={t.tipo} className={`tag-${t.tipo}`} title={t.dica} onClick={() => marcar(t.tipo)}>
                  <IconeMarcador tipo={t.tipo} /> {t.rotulo}
                </button>
              ))}
            </div>
            <button type="button" className="btn btn-pequeno" title="Inserir a estrutura padrão do documento" onClick={() => inserir(MODELO)}>
              Modelo
            </button>
            {semNumero > 0 && (
              <button type="button" className="btn btn-pequeno" title="Coloca #CT-nn nos casos que ainda não têm número" onClick={() => onChange(numerarCasos(valor))}>
                <Hash size={14} /> Numerar {semNumero} caso(s)
              </button>
            )}
          </>
        )}
        <div className="grupo-modo">
          {(['editar', 'dividir', 'visualizar'] as Modo[]).filter((m) => !somenteLeitura || m === 'visualizar').map((m) => (
            <button type="button" key={m} className={modo === m ? 'ativo' : ''} onClick={() => setModo(m)}>
              {m === 'editar' ? 'Editor' : m === 'dividir' ? 'Lado a lado' : 'Visualizar'}
            </button>
          ))}
        </div>
      </div>

      <div className="editor-corpo">
        <div className={`editor-areas modo-${modo}`}>
          {modo !== 'visualizar' && (
            <textarea
              ref={ref}
              className="editor-texto"
              value={valor}
              readOnly={somenteLeitura}
              spellCheck
              onChange={(e) => onChange(e.target.value)}
              onSelect={atualizarCursor}
              onKeyUp={atualizarCursor}
              onClick={atualizarCursor}
              placeholder={'Escreva a regra em markdown.\nSelecione um trecho e use "Marcar como" para separar casos, regras, critérios, exceções e dúvidas.\nOu clique em "Modelo" para começar com a estrutura padrão.'}
            />
          )}
          {modo !== 'editar' && (
            <div className="editor-preview markdown" onClick={aoClicarPreview} dangerouslySetInnerHTML={{ __html: html || '<p class="muted">Nada escrito ainda.</p>' }} />
          )}
        </div>

        <aside className="editor-lateral">
          <h4>Marcadores</h4>
          {!analise || analise.marcadores.length === 0 ? (
            <p className="muted pequeno">Nenhum trecho marcado.</p>
          ) : (
            <ul className="lista-marcadores">
              {analise.marcadores.map((m, i) => (
                <li
                  key={i}
                  className={`tag-${m.tipo} ${m.linha_pai ? 'filho' : ''}`}
                  onClick={() => irParaLinha(m.linha)}
                  title={`${m.tipo_rotulo}${m.linha_pai ? ' (dentro do caso)' : ''} · linha ${m.linha}`}
                >
                  <span style={{ color: 'var(--tag)' }}><IconeMarcador tipo={m.tipo} /></span>
                  <span className="titulo-marcador">
                    {m.numero && <span className="numero-caso">{m.numero}</span>} {m.titulo || m.tipo_rotulo}
                  </span>
                </li>
              ))}
            </ul>
          )}
          <h4>Qualidade do documento</h4>
          <ul className="checklist">
            {itens.map((i) => (
              <li key={i.rotulo} className={i.ok ? 'ok' : 'pendente'}>{i.ok ? '✓' : '○'} {i.rotulo}</li>
            ))}
          </ul>
        </aside>
      </div>
      {!somenteLeitura && modo !== 'visualizar' && (
        <div className="dica-editor">
          {cursorNoCaso
            ? <>O cursor está <b>dentro de um caso</b>: Regra, Critério, Exceção e Dúvida marcadas aqui passam a fazer parte desse caso.</>
            : <>Para colocar Regra, Critério, Exceção ou Dúvida <b>dentro de um caso</b>, marque o trecho antes do <code>:::</code> que fecha o caso. O número do caso fica em <code>#CT-01</code>.</>}
        </div>
      )}
    </div>
  );
}
