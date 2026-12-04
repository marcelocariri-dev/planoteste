import { useCallback, useEffect, useState } from 'react';
import { mensagemErro } from '../../api/client';
import { casoFlowApi, releaseApi } from '../../api/releaseApi';
import type { AnaliseCommit, PlanoDetalhe, ReleaseDetalhe } from '../../types';
import { Abas, type Aba } from '../Abas';
import { AbaAnaliseCommit } from './AbaAnaliseCommit';
import { AbaCasosFlow } from './AbaCasosFlow';
import { AbaCodigo } from './AbaCodigo';
import { AbaCriterios } from './AbaCriterios';
import { AbaSincronizacaoFlow } from './AbaSincronizacaoFlow';
import { AbaVisaoGeral } from './AbaVisaoGeral';
import { GoNoGoBadge, TipoReleaseBadge } from './BadgesRelease';

type Id = 'geral' | 'casos' | 'analise' | 'codigo' | 'sync' | 'criterios';

/** Painel de QA de um plano do tipo release/hotfix: parâmetros, casos do Flow, análise de commit, código e sincronização. */
export function PlanoReleaseDetalhe({ plano, onAlterado, onExecutar }: { plano: PlanoDetalhe; onAlterado: () => void; onExecutar: (casoId: number) => void }) {
  const [aba, setAba] = useState<Id>('geral');
  const [dados, setDados] = useState<ReleaseDetalhe | null>(null);
  const [analises, setAnalises] = useState<AnaliseCommit[]>([]);
  const [erro, setErro] = useState('');

  const carregar = useCallback(async () => {
    if (!plano.release_id) return;
    try {
      const [d, a] = await Promise.all([releaseApi.obter(plano.release_id), casoFlowApi.analisesDoPlano(plano.id)]);
      setDados(d); setAnalises(a); setErro('');
    } catch (e) {
      setErro(mensagemErro(e, 'Erro ao carregar os dados da release.'));
    }
  }, [plano]);
  useEffect(() => { carregar(); }, [carregar]);

  const alterado = () => { onAlterado(); };

  if (!dados) return erro ? <div className="alerta erro">{erro}</div> : <p className="muted">Carregando dados da release…</p>;

  const concluido = plano.status === 'concluido';
  const abas: Aba<Id>[] = [
    { id: 'geral', rotulo: 'Visão geral' },
    { id: 'casos', rotulo: `Casos do Flow (${dados.casos_flow.length})` },
    { id: 'analise', rotulo: 'Análise de commit' },
    { id: 'codigo', rotulo: 'Código' },
    { id: 'sync', rotulo: `Sincronização Flow${dados.casos_flow.some((c) => c.pendente_no_flow) ? ' •' : ''}` },
    { id: 'criterios', rotulo: 'Critérios' },
  ];

  return (
    <section style={{ marginBottom: 28 }}>
      <div className="linha-inline" style={{ marginBottom: 14 }}>
        <TipoReleaseBadge tipo={dados.release.tipo} />
        <span className="badge">{dados.release.status_rotulo}</span>
        <strong>{dados.release.produto} {dados.release.versao}</strong>
        {dados.release.branch && <span className="muted">{dados.release.branch}</span>}
        <GoNoGoBadge valor={dados.go_no_go.sugestao} prefixo="Sugerido: " />
        {plano.decisao_go_no_go && <GoNoGoBadge valor={plano.decisao_go_no_go} prefixo="Decisão: " />}
      </div>
      {erro && <div className="alerta erro">{erro}</div>}
      <Abas abas={abas} ativa={aba} onTrocar={setAba} />
      {aba === 'geral' && <AbaVisaoGeral key={plano.atualizado_em ?? 'p'} dados={dados} onAlterado={alterado} />}
      {aba === 'casos' && <AbaCasosFlow casosFlow={dados.casos_flow} casosTeste={dados.plano.casos} concluido={concluido} onAlterado={alterado} onExecutar={onExecutar} />}
      {aba === 'analise' && <AbaAnaliseCommit casosFlow={dados.casos_flow} analises={analises} />}
      {aba === 'codigo' && <AbaCodigo planoId={plano.id} casosFlow={dados.casos_flow} concluido={concluido} />}
      {aba === 'sync' && <AbaSincronizacaoFlow planoId={plano.id} onAlterado={alterado} />}
      {aba === 'criterios' && <AbaCriterios casosFlow={dados.casos_flow} casosTeste={dados.plano.casos} onAlterado={alterado} concluido={concluido} />}
    </section>
  );
}
