import { request } from './client';
import type {
  AnaliseCommit, ArquivoCodigo, CasoFlow, ConsultaCodigo, DecisaoGoNoGo, Execucao, FatosCommitLocal, GoNoGo, MetricasRelease,
  ParametrosQa, PlanoDetalhe, ReferenciaCodigo, ReleaseDetalhe, ReleaseResumo, RepositorioCodigo, ResultadoAlterarStatus,
  ResultadoBuscaCodigo, SincronizacaoFlow, StatusQaCaso,
} from '../types';

const qs = (p: Record<string, string | number | boolean | null | undefined>) => {
  const s = new URLSearchParams();
  Object.entries(p).forEach(([k, v]) => v !== undefined && v !== null && v !== '' && v !== false && s.set(k, String(v)));
  const t = s.toString();
  return t ? `?${t}` : '';
};

export type ParametrosQaInput = Partial<Pick<ParametrosQa,
  'objetivo' | 'escopo' | 'fora_escopo' | 'abordagem' | 'ambiente' | 'criterios_entrada' | 'criterios_saida' | 'criterios_suspensao' |
  'meta_execucao' | 'meta_aprovacao' | 'limite_defeitos_criticos' | 'limite_defeitos_altos' | 'data_inicio_testes' | 'data_fim_testes'>>;

export const releaseApi = {
  listar: (f: { tipo?: string; status?: string } = {}) => request<ReleaseResumo[]>('GET', `/releases${qs(f)}`),
  obter: (id: number) => request<ReleaseDetalhe>('GET', `/releases/${id}`),
  importar: (payload: unknown) => request<unknown>('POST', '/releases/importar', payload),
  atualizarParametros: (planoId: number, d: ParametrosQaInput) => request<PlanoDetalhe>('PUT', `/planos/${planoId}/parametros-qa`, d),
  registrarDecisao: (planoId: number, decisao: DecisaoGoNoGo, justificativa: string | null, por: string | null) =>
    request<PlanoDetalhe>('POST', `/planos/${planoId}/decisao`, { decisao, justificativa, por }),
  metricas: (planoId: number) => request<{ metricas: MetricasRelease; go_no_go: GoNoGo }>('GET', `/planos/${planoId}/metricas`),
  marcarDefeitoResolvido: (execucaoId: number, resolvido: boolean) =>
    request<Execucao>('PUT', `/execucoes/${execucaoId}/defeito-resolvido`, { resolvido }),
};

export const casoFlowApi = {
  listar: (planoId: number) => request<CasoFlow[]>('GET', `/planos/${planoId}/casos-flow`),
  alterarStatus: (id: number, status_qa: Exclude<StatusQaCaso, 'pendente'>, comentario: string | null) =>
    request<ResultadoAlterarStatus>('PUT', `/casos-flow/${id}/status`, { status_qa, comentario, por: 'Painel web' }),
  avaliarCriterios: (id: number, avaliacoes: { codigo: string; atendido: boolean; evidencia?: string | null }[]) =>
    request<CasoFlow>('PUT', `/casos-flow/${id}/criterios`, { avaliacoes, avaliado_por: 'Painel web' }),
  analises: (id: number) => request<AnaliseCommit[]>('GET', `/casos-flow/${id}/analises`),
  analisesDoPlano: (planoId: number) => request<AnaliseCommit[]>('GET', `/planos/${planoId}/analises-commit`),
  commitLocal: (id: number) => request<FatosCommitLocal>('GET', `/casos-flow/${id}/commit-local`),
};

export interface ConsultaCodigoInput {
  pergunta: string;
  conclusao: string;
  plano_id?: number | null;
  caso_flow_id?: number | null;
  referencias: ReferenciaCodigo[];
  tags?: string[];
  confianca?: 'alta' | 'media' | 'baixa' | null;
  autor?: string | null;
}

export const codigoApi = {
  repositorios: () => request<RepositorioCodigo[]>('GET', '/codigo/repositorios'),
  buscar: (f: { termo: string; repositorio?: string; caminho?: string; regex?: boolean; ignorar_caixa?: boolean; limite?: number }) =>
    request<ResultadoBuscaCodigo>('GET', `/codigo/buscar${qs({ ...f, regex: f.regex ? 1 : undefined, ignorar_caixa: f.ignorar_caixa === false ? 0 : 1 })}`),
  arquivo: (f: { repositorio: string; caminho: string; inicio?: number; fim?: number; ref?: string | null }) =>
    request<ArquivoCodigo>('GET', `/codigo/arquivo${qs(f)}`),
  consultas: (planoId: number, f: { caso_flow_id?: number | ''; busca?: string } = {}) =>
    request<ConsultaCodigo[]>('GET', `/planos/${planoId}/consultas-codigo${qs(f)}`),
  registrarConsulta: (d: ConsultaCodigoInput) => request<ConsultaCodigo>('POST', '/consultas-codigo', d),
};

export interface ResultadoProcessamento { escrita_disponivel: boolean; processadas: number; sincronizadas: number; pendentes: number; erros: number }

export const sincronizacaoApi = {
  listar: (f: { situacao?: string; plano_id?: number; caso?: number } = {}) => request<SincronizacaoFlow[]>('GET', `/flow/sincronizacoes${qs(f)}`),
  processar: (planoId?: number) => request<ResultadoProcessamento>('POST', '/flow/sincronizacoes/processar', planoId ? { plano_id: planoId } : {}),
  marcar: (id: number, resultado: 'sincronizado' | 'manual' | 'erro' | 'descartado', detalhe?: string | null) =>
    request<SincronizacaoFlow>('POST', `/flow/sincronizacoes/${id}/marcar`, { resultado, detalhe: detalhe ?? null, por: 'Painel web' }),
};
