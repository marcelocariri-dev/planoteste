import { Check, X } from 'lucide-react';
import { useState } from 'react';
import { casoFlowApi } from '../../api/releaseApi';
import { mensagemErro } from '../../api/client';
import type { CasoFlow, Caso, CriterioAceite } from '../../types';

const ROTULO: Record<CriterioAceite['status'], string> = { pendente: 'Pendente', atendido: 'Atendido', nao_atendido: 'Não atendido' };

export function CriteriosCasoFlow({ caso, casosTeste, onAlterado, somenteLeitura }: { caso: CasoFlow; casosTeste: Caso[]; onAlterado: () => void; somenteLeitura?: boolean }) {
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState('');

  const avaliar = async (c: CriterioAceite, atendido: boolean) => {
    const evidencia = window.prompt(`${atendido ? 'Atendido' : 'Não atendido'}: ${c.codigo}\nEvidência (opcional):`, c.evidencia ?? '');
    if (evidencia === null) return;
    setOcupado(true);
    try {
      await casoFlowApi.avaliarCriterios(caso.id, [{ codigo: c.codigo, atendido, evidencia: evidencia.trim() || null }]);
      setErro('');
      onAlterado();
    } catch (e) {
      setErro(mensagemErro(e, 'Erro ao avaliar o critério.'));
    } finally {
      setOcupado(false);
    }
  };

  if (caso.criterios_aceite.length === 0) return <p className="muted">Nenhum critério de aceite registrado para este caso.</p>;
  return (
    <>
      {erro && <div className="alerta erro">{erro}</div>}
      <ul className="criterios">
        {caso.criterios_aceite.map((c) => {
          const ligados = casosTeste.filter((t) => (t.criterios ?? []).includes(c.codigo));
          const semCaso = caso.criterios_sem_caso.includes(c.codigo);
          return (
            <li key={c.codigo} className={`criterio criterio-${c.status}`}>
              <div className="criterio-topo">
                <strong>{c.codigo}</strong>
                <span className={`badge criterio-badge-${c.status}`}>{ROTULO[c.status]}</span>
                <span className="criterio-desc">{c.descricao}</span>
                {!somenteLeitura && (
                  <div className="acoes-linha">
                    <button className="btn btn-pequeno" disabled={ocupado} onClick={() => avaliar(c, true)}><Check size={14} /> Atendido</button>
                    <button className="btn btn-pequeno btn-perigo" disabled={ocupado} onClick={() => avaliar(c, false)}><X size={14} /> Não atendido</button>
                  </div>
                )}
              </div>
              <small className="muted">
                {semCaso ? 'Sem caso de teste ligado' : `Coberto por: ${ligados.map((t) => `#${t.ordem} ${t.titulo}`).join('; ') || 'caso de teste'}`}
              </small>
              {c.evidencia && <p className="criterio-evidencia pre">Evidência: {c.evidencia}</p>}
              {c.avaliado_em && <small className="muted" style={{ display: 'block' }}>Avaliado por {c.avaliado_por ?? '—'} em {new Date(c.avaliado_em).toLocaleString('pt-BR')}</small>}
            </li>
          );
        })}
      </ul>
    </>
  );
}
