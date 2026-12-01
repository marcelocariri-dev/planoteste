import { X } from 'lucide-react';
import { useEffect, type ReactNode } from 'react';

interface Props {
  titulo: string;
  subtitulo?: ReactNode;
  onFechar: () => void;
  children: ReactNode;
  largo?: boolean;
}

export function Modal({ titulo, subtitulo, onFechar, children, largo }: Props) {
  useEffect(() => {
    const esc = (e: KeyboardEvent) => e.key === 'Escape' && onFechar();
    window.addEventListener('keydown', esc);
    return () => window.removeEventListener('keydown', esc);
  }, [onFechar]);

  return (
    <div className="modal-fundo" onMouseDown={onFechar}>
      <div className={`modal ${largo ? 'modal-largo' : ''}`} onMouseDown={(e) => e.stopPropagation()} role="dialog" aria-label={titulo}>
        <header className="modal-cabecalho">
          <div>
            <h2>{titulo}</h2>
            {subtitulo && <p>{subtitulo}</p>}
          </div>
          <button className="btn-icone" onClick={onFechar} aria-label="Fechar"><X size={22} /></button>
        </header>
        <div className="modal-corpo">{children}</div>
      </div>
    </div>
  );
}
