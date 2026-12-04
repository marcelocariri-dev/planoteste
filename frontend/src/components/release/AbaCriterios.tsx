import type { Caso, CasoFlow } from '../../types';
import { StatusQaBadge } from './BadgesRelease';
import { CriteriosCasoFlow } from './CriteriosCasoFlow';

export function AbaCriterios({ casosFlow, casosTeste, onAlterado, concluido }: { casosFlow: CasoFlow[]; casosTeste: Caso[]; onAlterado: () => void; concluido: boolean }) {
  if (casosFlow.length === 0) return <div className="vazio"><p>Nenhum caso do Flow nesta release.</p></div>;
  return (
    <>
      {casosFlow.map((c) => (
        <section key={c.id} className="painel">
          <div className="linha-entre">
            <h2 className="painel-titulo">#{c.numero} · {c.resumo}</h2>
            <StatusQaBadge status={c.status_qa} />
          </div>
          <p className="painel-sub">
            {c.criterios_cobertos} de {c.criterios_aceite.length} critério(s) coberto(s) por casos de teste
            {c.veredito && <> · Veredito: <strong>{c.veredito.rotulo}</strong></>}
          </p>
          <CriteriosCasoFlow caso={c} casosTeste={casosTeste.filter((t) => t.caso_flow_id === c.id)} onAlterado={onAlterado} somenteLeitura={concluido} />
        </section>
      ))}
    </>
  );
}
