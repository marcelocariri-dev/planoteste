import DOMPurify from 'dompurify';
import { marked } from 'marked';
import type { TipoMarcador } from '../types';

export const ROTULO_MARCADOR: Record<TipoMarcador, string> = {
  caso: 'Caso de teste',
  regra: 'Regra',
  criterio: 'Critério de aceite',
  excecao: 'Exceção',
  duvida: 'Dúvida',
};

const escapar = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!);

const ABERTURA = /^\s*:::\s*(caso|regra|criterio|excecao|duvida)\b\s*(?:#([\w.\-/]+))?\s*(?:\[([^\]]+)\])?\s*(?:#([\w.\-/]+))?\s*(.*)$/;

/**
 * Converte os blocos ::: tipo #numero [prioridade] Título ... ::: em caixas coloridas e renderiza o markdown.
 * Regra, critério, exceção e dúvida podem ficar dentro de um caso (caixas aninhadas).
 */
export function renderizarRegra(conteudo: string): string {
  const saida: string[] = [];
  const pilha: string[] = []; // tipos dos blocos abertos

  const fechar = () => { pilha.pop(); saida.push('\n</div>\n'); };

  for (const linha of conteudo.split('\n')) {
    const m = linha.match(ABERTURA);
    if (m) {
      const [, tipo, num1, prio, num2, titulo] = m;
      if (tipo === 'caso') while (pilha.length) fechar(); // caso não fica dentro de caso
      else if (pilha.length && pilha[pilha.length - 1] !== 'caso') fechar(); // tag anterior não fechada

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
  while (pilha.length) fechar();

  return DOMPurify.sanitize(marked.parse(saida.join('\n'), { async: false, gfm: true, breaks: true }) as string);
}
