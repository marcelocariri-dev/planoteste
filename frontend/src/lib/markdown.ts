import DOMPurify from 'dompurify';
import { marked } from 'marked';
import type { TipoMarcador } from '../types';

export const ROTULO_MARCADOR: Record<TipoMarcador, string> = {
  caso: 'Caso de teste',
  regra: 'Regra',
  criterio: 'Critério de aceite',
  excecao: 'Exceção',
  duvida: 'Dúvida',
  xml: 'XML',
  json: 'JSON',
};

const LITERAL = (t: string) => t === 'xml' || t === 'json';

const escapar = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!);

const ABERTURA = /^\s*:::\s*(caso|regra|criterio|excecao|duvida|xml|json)\b\s*(?:#([\w.\-/]+))?\s*(?:\[([^\]]+)\])?\s*(?:#([\w.\-/]+))?\s*(.*)$/;

/**
 * Converte os blocos ::: tipo #numero [prioridade] Título ... ::: em caixas coloridas e renderiza o markdown.
 * Regra, critério, exceção e dúvida podem ficar dentro de um caso (caixas aninhadas).
 */
export function renderizarRegra(conteudo: string): string {
  const saida: string[] = [];
  const pilha: string[] = []; // tipos dos blocos abertos
  const codigos: string[] = []; // HTML dos blocos XML/JSON (fora do markdown, para não perder < >)
  let codigo: { tipo: string; titulo: string; linhas: string[] } | null = null;

  const fechar = () => { pilha.pop(); saida.push('\n</div>\n'); };
  const fecharCodigo = () => {
    if (!codigo) return;
    pilha.pop();
    const texto = codigo.linhas.join('\n').replace(/^\n+|\n+$/g, '');
    codigos.push(
      `<div class="marcador marcador-${codigo.tipo}"><div class="marcador-tag">${ROTULO_MARCADOR[codigo.tipo as TipoMarcador]}` +
        (codigo.titulo ? ` · ${escapar(codigo.titulo)}` : '') +
        '<button type="button" class="marcador-copiar" data-copiar-codigo="1">Copiar</button></div>' +
        `<pre class="codigo"><code>${escapar(texto)}</code></pre></div>`,
    );
    saida.push(`\n@@CODIGO${codigos.length - 1}@@\n`);
    codigo = null;
  };

  for (const linha of conteudo.split('\n')) {
    if (codigo) { // dentro de XML/JSON tudo é literal; só ":::" sozinho fecha
      if (/^\s*:::\s*$/.test(linha)) fecharCodigo();
      else codigo.linhas.push(linha);
      continue;
    }

    const m = linha.match(ABERTURA);
    if (m) {
      const [, tipo, num1, prio, num2, titulo] = m;
      if (LITERAL(tipo)) {
        pilha.push(tipo);
        codigo = { tipo, titulo: (titulo ?? '').trim(), linhas: [] };
        continue;
      }
      if (tipo === 'caso') while (pilha.length) fechar(); // caso não fica dentro de caso
      else while (pilha.length && pilha[pilha.length - 1] !== 'caso') fechar(); // tag anterior não fechada

      const numero = num1 || num2;
      saida.push(
        `\n<div class="marcador marcador-${tipo}"><div class="marcador-tag">${ROTULO_MARCADOR[tipo as TipoMarcador]}` +
          (numero ? ` · <span class="marcador-numero">${escapar(numero)}</span>` : '') +
          (prio ? ` · ${escapar(prio)}` : '') +
          (tipo === 'caso' ? '<button type="button" class="marcador-copiar" data-copiar="1">Copiar caso</button>' : '') +
          '</div>' +
          (titulo ? `<div class="marcador-titulo">${escapar(titulo)}</div>` : '') +
          '\n',
      );
      pilha.push(tipo);
    } else if (pilha.length && /^\s*:::\s*$/.test(linha)) {
      fechar();
    } else {
      saida.push(linha);
    }
  }
  if (codigo) fecharCodigo();
  while (pilha.length) fechar();

  let html = marked.parse(saida.join('\n'), { async: false, gfm: true, breaks: true }) as string;
  html = html.replace(/(?:<p>)?@@CODIGO(\d+)@@(?:<\/p>)?/g, (_, n) => codigos[Number(n)] ?? '');
  return DOMPurify.sanitize(html);
}

/** Markdown comum (sem marcadores ":::") renderizado e sanitizado. */
export function renderizarMarkdown(texto: string): string {
  return DOMPurify.sanitize(marked.parse(texto, { async: false, gfm: true, breaks: true }) as string);
}
