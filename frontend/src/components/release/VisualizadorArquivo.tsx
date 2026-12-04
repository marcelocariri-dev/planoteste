import { useEffect, useRef } from 'react';
import type { ArquivoCodigo } from '../../types';

export function VisualizadorArquivo({ arquivo, destaque }: { arquivo: ArquivoCodigo; destaque?: { inicio: number; fim: number } | null }) {
  const alvo = useRef<HTMLDivElement>(null);
  useEffect(() => { alvo.current?.scrollIntoView({ block: 'center' }); }, [arquivo, destaque]);
  const primeiro = destaque ? destaque.inicio : null;
  return (
    <>
      <p className="muted" style={{ margin: '0 0 6px', fontSize: 13 }}>
        <code>{arquivo.repositorio}:{arquivo.caminho}</code> · linhas {arquivo.linha_inicio}-{arquivo.linha_fim} de {arquivo.total_linhas}{arquivo.ref ? ` · ${arquivo.ref}` : ''}{arquivo.truncado ? ' · truncado' : ''}
      </p>
      <div className="codigo-visualizador">
        {arquivo.linhas.map((l) => {
          const dest = destaque ? l.numero >= destaque.inicio && l.numero <= destaque.fim : false;
          return (
            <div key={l.numero} ref={l.numero === primeiro ? alvo : undefined} className={`ln ${dest ? 'destaque' : ''}`}>
              <span>{l.numero}</span><span>{l.texto}</span>
            </div>
          );
        })}
      </div>
    </>
  );
}
