/** Formata um caso de teste para colar em e-mail, Jira, Confluence, Word etc. */
export interface CasoCopiavel {
  numero?: string | null;
  titulo: string;
  prioridade_rotulo?: string;
  prioridade?: string;
  pre_condicoes?: string | null;
  passos: string;
  resultado_esperado: string;
  duvidas?: string[];
  resultado_atual_rotulo?: string;
}

const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const ROTULO: Record<string, string> = { alta: 'Alta', media: 'Média', baixa: 'Baixa' };

const prioridade = (c: CasoCopiavel) => c.prioridade_rotulo ?? (c.prioridade ? ROTULO[c.prioridade] ?? c.prioridade : '');
const titulo = (c: CasoCopiavel) => (c.numero && !c.titulo.startsWith(c.numero) ? `${c.numero} - ${c.titulo}` : c.titulo);

export function casoParaTexto(c: CasoCopiavel): string {
  const p = prioridade(c);
  const partes = [titulo(c) + (p ? `  [Prioridade: ${p}]` : '')];
  if (c.pre_condicoes) partes.push(`\nPré-condições:\n${c.pre_condicoes}`);
  partes.push(`\nPassos:\n${c.passos}`);
  partes.push(`\nResultado esperado:\n${c.resultado_esperado}`);
  if (c.duvidas?.length) partes.push(`\nDúvidas em aberto:\n${c.duvidas.map((d) => `- ${d}`).join('\n')}`);
  return partes.join('\n');
}

export function casoParaHtml(c: CasoCopiavel): string {
  const bloco = (rotulo: string, texto: string) =>
    `<p><b>${rotulo}</b></p><p>${esc(texto).replace(/\n/g, '<br>')}</p>`;
  const p = prioridade(c);
  return [
    `<h3>${esc(titulo(c))}</h3>`,
    p ? `<p><b>Prioridade:</b> ${esc(p)}</p>` : '',
    c.pre_condicoes ? bloco('Pré-condições', c.pre_condicoes) : '',
    bloco('Passos', c.passos),
    bloco('Resultado esperado', c.resultado_esperado),
    c.duvidas?.length ? `<p><b>Dúvidas em aberto</b></p><ul>${c.duvidas.map((d) => `<li>${esc(d)}</li>`).join('')}</ul>` : '',
  ].join('');
}

/** Copia como texto e HTML (colar no Word/Confluence mantém negrito e títulos; em campos simples vai texto puro). */
export async function copiarCasos(casos: CasoCopiavel[]): Promise<boolean> {
  const texto = casos.map(casoParaTexto).join('\n\n' + '-'.repeat(40) + '\n\n');
  const html = casos.map(casoParaHtml).join('<hr>');
  return escreverNaAreaDeTransferencia(texto, html);
}

async function escreverNaAreaDeTransferencia(texto: string, html: string): Promise<boolean> {
  try {
    if (typeof ClipboardItem !== 'undefined' && navigator.clipboard?.write) {
      await navigator.clipboard.write([
        new ClipboardItem({
          'text/plain': new Blob([texto], { type: 'text/plain' }),
          'text/html': new Blob([html], { type: 'text/html' }),
        }),
      ]);
      return true;
    }
    await navigator.clipboard.writeText(texto);
    return true;
  } catch {
    // fallback para contextos sem permissão da Clipboard API (http não-localhost)
    const ta = Object.assign(document.createElement('textarea'), { value: texto });
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    const ok = document.execCommand('copy');
    ta.remove();
    return ok;
  }
}

// ---------------------------------------------------------------- copiar direto do preview

const BLOCOS = new Set(['DIV', 'P', 'LI', 'UL', 'OL', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'PRE', 'TR', 'BLOCKQUOTE']);

function paraTexto(no: Node, saida: string[]) {
  if (no.nodeType === Node.TEXT_NODE) { saida.push(no.textContent ?? ''); return; }
  if (no.nodeType !== Node.ELEMENT_NODE) return;
  const el = no as HTMLElement;
  if (el.tagName === 'BR') { saida.push('\n'); return; }
  if (el.tagName === 'TD' || el.tagName === 'TH') { el.childNodes.forEach((c) => paraTexto(c, saida)); saida.push('\t'); return; }
  const bloco = BLOCOS.has(el.tagName);
  if (bloco) saida.push('\n');
  if (el.tagName === 'LI') {
    const pai = el.parentElement;
    const n = pai?.tagName === 'OL' ? Array.prototype.indexOf.call(pai.children, el) + 1 : 0;
    saida.push(n ? `${n}. ` : '- ');
  }
  el.childNodes.forEach((c) => paraTexto(c, saida));
  if (bloco) saida.push('\n');
}

/** Copia a caixa de um caso renderizada no preview (com regras/critérios/exceções/dúvidas aninhadas), sem o botão. */
export async function copiarMarcador(caixa: HTMLElement): Promise<boolean> {
  const clone = caixa.cloneNode(true) as HTMLElement;
  clone.querySelectorAll('[data-copiar], [data-copiar-codigo]').forEach((b) => b.remove());
  clone.querySelectorAll<HTMLElement>('.marcador-tag, .marcador-titulo').forEach((e) => { e.style.fontWeight = '700'; });
  clone.querySelectorAll<HTMLElement>('.marcador-titulo').forEach((e) => { e.style.fontSize = '1.1em'; });

  const partes: string[] = [];
  paraTexto(clone, partes);
  const texto = partes.join('').replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
  const html = clone.innerHTML;

  return escreverNaAreaDeTransferencia(texto, html);
}
