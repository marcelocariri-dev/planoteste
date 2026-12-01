import type { ReactNode } from 'react';

interface Props {
  rotulo: string;
  erro?: string[];
  obrigatorio?: boolean;
  dica?: string;
  children: ReactNode;
}

export function Campo({ rotulo, erro, obrigatorio, dica, children }: Props) {
  return (
    <label className="campo">
      <span>
        {rotulo}
        {obrigatorio && <em> *</em>}
      </span>
      {children}
      {dica && !erro?.length && <small className="dica">{dica}</small>}
      {erro?.map((e) => <small key={e} className="erro">{e}</small>)}
    </label>
  );
}
