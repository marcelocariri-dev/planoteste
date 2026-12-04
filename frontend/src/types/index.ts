export type StatusPlano = 'rascunho' | 'em_execucao' | 'concluido';
export type Prioridade = 'baixa' | 'media' | 'alta' | 'critica';
export type Resultado = 'passou' | 'falhou' | 'bloqueado';
export type ResultadoAtual = Resultado | 'nao_executado';
export type OrigemCaso = 'manual' | 'regra' | 'mcp' | 'backlog' | 'correcao';

export interface Resumo {
  total: number;
  passou: number;
  falhou: number;
  bloqueado: number;
  nao_executado: number;
  percentual_executado: number;
  percentual_sucesso: number;
}

export interface Plano extends Partial<ParametrosQa> {
  id: number;
  nome: string;
  descricao: string | null;
  projeto: string | null;
  versao: string | null;
  responsavel: string | null;
  status: StatusPlano;
  status_rotulo: string;
  criado_em: string | null;
  atualizado_em: string | null;
  resumo?: Resumo;
  tipo: TipoPlano;
  tipo_rotulo: string;
  referencia_externa: string | null;
  origem_externa: string | null;
  origem_externa_rotulo: string | null;
  analise: string | null;
  criterios_aceite: CriterioAceite[];
  etapa: 'report' | 'correcao' | null;
  etapa_rotulo: string | null;
  parecer: string | null;
  rastreabilidade: Record<string, string>;
  veredito: Veredito | null;
  release_id?: number | null;
}

export type TipoPlano = 'geral' | 'correcao' | 'release';
export type StatusCriterio = 'pendente' | 'atendido' | 'nao_atendido';

export interface CriterioAceite {
  codigo: string;
  descricao: string;
  status: StatusCriterio;
  evidencia: string | null;
  avaliado_em: string | null;
  avaliado_por: string | null;
}

export interface Veredito {
  valor: 'aprovada' | 'reprovada' | 'pendente';
  rotulo: string;
  resumo: {
    criterios_total: number; atendidos: number; nao_atendidos: number; pendentes: number;
    casos_total: number; casos_passou: number; casos_falhou: number; casos_bloqueado: number; casos_nao_executado: number;
  };
}

export const ROTULO_RASTREABILIDADE: Record<string, string> = {
  ambiente: 'Ambiente',
  empresa: 'Empresa',
  versao_prevista: 'Versão prevista',
  versao_ambiente: 'Versão no ambiente',
  brainiac_documento: 'Documento Brainiac',
  brainiac_revisao: 'Revisão Brainiac',
  repositorio: 'Repositório',
  sha_ou_pr: 'SHA / PR',
  relatorio: 'Relatório',
};

export interface Caso {
  id: number;
  plano_id: number;
  modulo_id: number | null;
  titulo: string;
  pre_condicoes: string | null;
  passos: string;
  resultado_esperado: string;
  prioridade: Prioridade;
  prioridade_rotulo: string;
  ordem: number;
  resultado_atual: ResultadoAtual;
  origem: OrigemCaso;
  origem_rotulo: string;
  referencia: string | null;
  caso_flow_id?: number | null;
  numero?: string | null;
  tipo_teste?: TipoTeste;
  tipo_teste_rotulo?: string;
  tecnica?: TecnicaTeste | null;
  tecnica_rotulo?: string | null;
  risco_probabilidade?: number | null;
  risco_impacto?: number | null;
  risco_nivel?: NivelRisco | null;
  evidencia_obrigatoria?: boolean;
  criterios?: string[];
  requisito_ref?: string | null;
  automatizado?: boolean;
}

export interface PlanoDetalhe extends Plano {
  resumo: Resumo;
  casos: Caso[];
}

export interface Execucao {
  id: number;
  caso_id: number;
  resultado: Resultado;
  resultado_rotulo: string;
  observacao: string | null;
  executado_por: string | null;
  executado_em: string;
  severidade?: Severidade | null;
  severidade_rotulo?: string | null;
  defeito_ref?: string | null;
  evidencia?: string | null;
  ambiente?: string | null;
  defeito_resolvido?: boolean;
}

export type PlanoInput = Pick<Plano, 'nome' | 'descricao' | 'projeto' | 'versao' | 'responsavel'>;
export type CasoInput = Pick<Caso, 'titulo' | 'pre_condicoes' | 'passos' | 'resultado_esperado' | 'prioridade' | 'modulo_id'> & Partial<Pick<Caso,
  'caso_flow_id' | 'tipo_teste' | 'tecnica' | 'risco_probabilidade' | 'risco_impacto' | 'evidencia_obrigatoria' | 'criterios' | 'requisito_ref' | 'automatizado'>>;
export interface ExecucaoInput {
  resultado: Resultado;
  observacao: string | null;
  executado_por: string | null;
  severidade?: Severidade | null;
  defeito_ref?: string | null;
  evidencia?: string | null;
  ambiente?: string | null;
}

export const ROTULO_RESULTADO: Record<ResultadoAtual, string> = {
  passou: 'Passou',
  falhou: 'Falhou',
  bloqueado: 'Bloqueado',
  nao_executado: 'Não executado',
};

export const ROTULO_PRIORIDADE: Record<Prioridade, string> = {
  baixa: 'Baixa',
  media: 'Média',
  alta: 'Alta',
  critica: 'Crítica',
};

// ---------------- Módulos
export interface Modulo {
  id: number;
  nome: string;
  tag: string;
  descricao: string | null;
  cor: string;
  total_regras?: number;
  total_documentos?: number;
}
export type ModuloInput = Pick<Modulo, 'nome' | 'tag' | 'descricao' | 'cor'>;

// ---------------- Regras de negócio
export type TipoRegra = 'melhoria' | 'novo_modulo';
export type StatusRegra = 'rascunho' | 'em_validacao' | 'aprovada' | 'reprovada';
export type TipoMarcador = 'caso' | 'regra' | 'criterio' | 'excecao' | 'duvida' | 'xml' | 'json';
export type Decisao = 'pendente' | 'aprovado' | 'reprovado';

export interface Validacao {
  papel: 'pm' | 'po';
  decisao: Decisao;
  decisao_rotulo: string;
  responsavel: string | null;
  parecer: string | null;
  em: string | null;
}

export interface Marcador {
  tipo: TipoMarcador;
  tipo_rotulo: string;
  numero: string | null;
  linha_pai: number | null; // linha do caso que contém a tag
  titulo: string;
  conteudo: string;
  linha: number;
  prioridade: Prioridade | null;
}

export interface CasoCandidato {
  titulo: string;
  pre_condicoes: string | null;
  passos: string;
  resultado_esperado: string;
  prioridade: Prioridade;
  id_externo: string | null;
  numero?: string | null;
  duvidas?: string[];
}

export type ContagemMarcadores = Record<TipoMarcador, number>;

export interface RegraResumo {
  id: number;
  modulo_id: number;
  modulo: Modulo | null;
  titulo: string;
  tipo: TipoRegra;
  tipo_rotulo: string;
  status: StatusRegra;
  status_rotulo: string;
  versao: number;
  autor: string | null;
  data_entrega: string | null;
  dias_para_entrega: number | null;
  entrega_atrasada: boolean;
  validacoes: Validacao[];
  atualizado_em: string | null;
  contagem_marcadores: ContagemMarcadores;
}

export interface Regra extends RegraResumo {
  conteudo: string;
  marcadores: Marcador[];
  casos_extraidos: CasoCandidato[];
  total_documentos: number;
}

export interface AnaliseRegra {
  marcadores: Marcador[];
  contagem_marcadores: ContagemMarcadores;
  casos_extraidos: CasoCandidato[];
}

export interface VersaoRegra {
  versao: number;
  titulo: string;
  conteudo: string;
  autor: string | null;
  criado_em: string;
}

export interface ResultadoImportacao {
  plano_id: number;
  criados: number;
  ignorados: number;
}

// ---------------- Cofre
export interface Categoria {
  id: number;
  nome: string;
  descricao: string | null;
  total_documentos?: number;
}

export interface Documento {
  id: number;
  titulo: string;
  descricao: string | null;
  categoria_id: number;
  modulo_id: number | null;
  regra_id: number | null;
  origem: 'avulso' | 'validacao';
  origem_rotulo: string;
  arquivo: { nome_original: string; mime_type: string; tamanho: number; extensao: string };
  tags: string[];
  enviado_por: string | null;
  criado_em: string | null;
}

// ---------------- Backlog
export interface PadraoBacklog {
  id: number;
  nome: string;
  descricao: string | null;
  instrucoes: string;
}

export interface Historia {
  codigo: string;
  titulo: string;
  como_um: string;
  quero: string;
  para: string;
  criterios_aceite: string[];
  prioridade: string;
  estimativa: number | null;
  observacoes: string | null;
}

export interface Epico {
  codigo: string;
  titulo: string;
  descricao: string | null;
  historias: Historia[];
}

export type StatusBacklog = 'aguardando_ia' | 'gerado' | 'erro';

export interface BacklogResumo {
  id: number;
  titulo: string;
  modulo_id: number | null;
  padrao_id: number | null;
  status: StatusBacklog;
  status_rotulo: string;
  total_epicos: number;
  total_historias: number;
  modelo: string | null;
  erro: string | null;
  criado_em: string | null;
}

export interface Backlog extends BacklogResumo {
  orientacoes: string;
  documento_ids: number[];
  regra_ids: number[];
  prompt: string;
  resposta_bruta: string | null;
  epicos: Epico[];
}

// ---------------- MCP
export interface ConexaoMcp {
  id: number;
  nome: string;
  url: string;
  possui_token: boolean;
  oauth: { conectado: boolean; client_id: string | null; escopo: string | null; expira_em: string | null };
  cabecalhos: Record<string, string> | [];
  ferramenta_casos: string | null;
  argumentos_padrao: Record<string, unknown>;
  ativo: boolean;
  ultimo_teste_em: string | null;
  ultimo_teste_ok: boolean | null;
  ultimo_teste_mensagem: string | null;
}

export interface EsquemaPropriedade {
  type?: string;
  description?: string;
  enum?: string[];
}

export interface FerramentaMcp {
  nome: string;
  descricao: string | null;
  esquema_entrada: { properties?: Record<string, EsquemaPropriedade>; required?: string[] };
}

export interface TesteMcp {
  conexao: ConexaoMcp;
  servidor: { nome: string | null; versao: string | null };
  ferramentas: FerramentaMcp[];
}

export interface BuscaCasosMcp {
  ferramenta: string;
  total: number;
  casos: CasoCandidato[];
  texto_bruto: string;
}

// ---------------- Agentes de IA
export interface ProvedorIa {
  id: number;
  nome: string;
  tipo: 'anthropic' | 'openai';
  modelo: string;
  base_url: string | null;
  ativo: boolean;
  possui_chave: boolean;
}

export interface RespostaIa {
  texto: string;
  ferramentas: string[];
  casos: CasoCandidato[] | null;
}

// ---------------- Releases e hotfixes do Flow
export type TipoRelease = 'release' | 'hotfix' | 'outro';
export type StatusRelease = 'planejada' | 'em_teste' | 'aprovada' | 'reprovada' | 'liberada' | 'cancelada';
export type StatusQaCaso = 'pendente' | 'em_teste' | 'aprovado' | 'reprovado' | 'bloqueado';
export type NivelRisco = 'baixo' | 'medio' | 'alto' | 'critico';
export type Severidade = 'critica' | 'alta' | 'media' | 'baixa';
export type DecisaoGoNoGo = 'go' | 'no_go' | 'go_com_ressalvas';
export type SugestaoGoNoGo = DecisaoGoNoGo | 'pendente';
export type TipoTeste = 'funcional' | 'regressao' | 'smoke' | 'integracao' | 'migracao_dados' | 'negativo' | 'exploratorio' | 'nao_funcional' | 'aceitacao';
export type TecnicaTeste = 'particao_equivalencia' | 'valor_limite' | 'tabela_decisao' | 'transicao_estado' | 'caso_de_uso' | 'exploratoria' | 'suposicao_erro' | 'baseada_checklist';

export const ROTULO_TIPO_TESTE: Record<TipoTeste, string> = {
  funcional: 'Funcional', regressao: 'Regressão', smoke: 'Smoke', integracao: 'Integração', migracao_dados: 'Migração de dados',
  negativo: 'Negativo', exploratorio: 'Exploratório', nao_funcional: 'Não funcional', aceitacao: 'Aceitação',
};
export const ROTULO_TECNICA: Record<TecnicaTeste, string> = {
  particao_equivalencia: 'Partição de equivalência', valor_limite: 'Valor limite', tabela_decisao: 'Tabela de decisão',
  transicao_estado: 'Transição de estado', caso_de_uso: 'Caso de uso', exploratoria: 'Exploratória',
  suposicao_erro: 'Suposição de erro', baseada_checklist: 'Baseada em checklist',
};
export const ROTULO_SEVERIDADE: Record<Severidade, string> = { critica: 'Crítica', alta: 'Alta', media: 'Média', baixa: 'Baixa' };
export const ROTULO_STATUS_QA: Record<StatusQaCaso, string> = {
  pendente: 'Pendente', em_teste: 'Em teste', aprovado: 'Aprovado', reprovado: 'Reprovado', bloqueado: 'Bloqueado',
};
export const ROTULO_NIVEL_RISCO: Record<NivelRisco, string> = { baixo: 'Baixo', medio: 'Médio', alto: 'Alto', critico: 'Crítico' };
export const ROTULO_GO_NO_GO: Record<SugestaoGoNoGo, string> = {
  go: 'Go', no_go: 'No-Go', go_com_ressalvas: 'Go com ressalvas', pendente: 'Pendente',
};

export interface CriterioQa { descricao: string; atendido: boolean }

export interface ParametrosQa {
  objetivo: string | null;
  escopo: string | null;
  fora_escopo: string | null;
  abordagem: string | null;
  ambiente: string | null;
  criterios_entrada: CriterioQa[];
  criterios_saida: CriterioQa[];
  criterios_suspensao: string | null;
  meta_execucao: number | null;
  meta_aprovacao: number | null;
  limite_defeitos_criticos: number | null;
  limite_defeitos_altos: number | null;
  data_inicio_testes: string | null;
  data_fim_testes: string | null;
  decisao_go_no_go: DecisaoGoNoGo | null;
  decisao_go_no_go_rotulo: string | null;
  decisao_justificativa: string | null;
  decisao_por: string | null;
  decisao_em: string | null;
}

export interface Release {
  id: number;
  produto: string | null;
  versao: string;
  versao_git: string | null;
  tipo: TipoRelease;
  tipo_rotulo: string;
  branch: string | null;
  status: StatusRelease;
  status_rotulo: string;
  data_prevista: string | null;
  data_inicio_testes: string | null;
  data_fim_testes: string | null;
  data_liberacao: string | null;
  ultima_importacao_em: string | null;
  observacoes: string | null;
}

export interface MetricasResumoRelease {
  casos_flow: number;
  casos_teste: number;
  taxa_execucao: number | null;
  taxa_aprovacao: number | null;
  cobertura_criterios: number | null;
  defeitos_abertos: number;
  casos_flow_por_status_qa: Record<StatusQaCaso, number>;
  go_no_go_sugerido: SugestaoGoNoGo;
  decisao_go_no_go: DecisaoGoNoGo | null;
}

export interface ReleaseResumo extends Release {
  plano_id: number | null;
  metricas: MetricasResumoRelease | null;
}

export interface Percentual { total: number; percentual: number | null }

export interface MetricasRelease {
  casos_teste: { total: number; passou: number; falhou: number; bloqueado: number; nao_executado: number; executados: number };
  taxa_execucao: number | null;
  taxa_aprovacao: number | null;
  taxa_bloqueio: number | null;
  cobertura_criterios: Percentual & { cobertos: number };
  cobertura_risco: Percentual & { executados: number };
  cobertura_casos_flow: Percentual & { cobertos: number };
  densidade_defeitos: { defeitos: number; por_caso_flow: number | null; por_10_arquivos: number | null; arquivos_alterados: number };
  defeitos_abertos: Record<Severidade | 'sem_severidade' | 'total', number>;
  taxa_retorno: number | null;
  casos_flow: { total: number; avaliados: number; reprovados: number; por_status_qa: Record<StatusQaCaso, number>; sem_commit: number; sem_casos_teste: number };
  migracoes_sem_validacao: { caso_flow_id: number; numero: number; repositorio: string; sha: string | null; destrutiva: boolean }[];
  regressao: { necessaria: boolean; executada: boolean };
  risco_medio_nao_coberto: number;
}

export interface GoNoGo {
  sugestao: SugestaoGoNoGo;
  motivos: string[];
  criterios_saida: CriterioQa[];
}

export interface ResumoAnaliseCasoFlow {
  total: number;
  tem_migration: boolean;
  migration_destrutiva: boolean;
  altera_regra_critica: boolean;
  risco_nivel: NivelRisco | null;
  fatos_verificados: boolean;
  sem_commit: boolean;
}

export interface CasoFlow {
  id: number;
  release_id: number;
  plano_id: number | null;
  numero: number;
  resumo: string;
  tipo_abertura: string | null;
  modulo_flow: string | null;
  versao_flow: string | null;
  status_flow: string | null;
  status_qa: StatusQaCaso;
  status_qa_rotulo: string;
  status_sincronizacao: string | null;
  dev: string | null;
  qa: string | null;
  importancia: string | null;
  aberto_em: string | null;
  url: string | null;
  criterios_aceite: CriterioAceite[];
  criterios_resumo: Record<string, number>;
  analise: string | null;
  parecer: string | null;
  status_qa_em: string | null;
  status_qa_por: string | null;
  veredito: { valor: string; rotulo: string } | null;
  casos_teste: number;
  criterios_cobertos: number;
  criterios_sem_caso: string[];
  defeitos_abertos: number;
  analises: ResumoAnaliseCasoFlow | null;
  pendente_no_flow: boolean;
  sincronizacoes_abertas: number[];
}

export interface ReleaseDetalhe {
  release: Release;
  plano: PlanoDetalhe;
  casos_flow: CasoFlow[];
  metricas: MetricasRelease;
  go_no_go: GoNoGo;
  url: string;
}

export interface ArquivoCommit {
  caminho: string;
  status?: string;
  adicionadas?: number;
  removidas?: number;
  modulo?: string | null;
  migration?: boolean;
  critico?: boolean;
  motivo_critico?: string | null;
}
export interface MigrationCommit { caminho: string; operacoes: string[]; destrutiva: boolean }
export interface RegraCritica { descricao: string; arquivo?: string | null; motivo?: string | null; fonte?: string | null }
export interface DocumentoBrainiac { document_id?: string; path?: string; revision_id?: string; titulo?: string }

export interface AnaliseCommit {
  id?: number | null;
  caso_flow_id?: number | null;
  repositorio: string;
  sha: string | null;
  sha_curto: string | null;
  branch: string | null;
  autor: string | null;
  data_commit: string | null;
  mensagem: string | null;
  arquivos_qtde: number;
  linhas_adicionadas: number;
  linhas_removidas: number;
  arquivos: ArquivoCommit[];
  modulos_afetados: string[];
  tem_migration: boolean;
  migration_destrutiva: boolean;
  migrations: MigrationCommit[];
  altera_regra_critica: boolean;
  regras_criticas: RegraCritica[];
  risco_probabilidade: number;
  risco_impacto: number;
  risco_nivel: NivelRisco;
  risco_justificativa: string | null;
  resumo_brainiac: string | null;
  brainiac_documentos: DocumentoBrainiac[];
  criterios_sugeridos: (string | { codigo?: string; descricao: string })[];
  areas_regressao: string[];
  fonte_fatos: string;
  fatos_verificados: boolean;
  registrado_por?: string | null;
  criado_em?: string | null;
}

export interface FatosCommitLocal { caso: number | null; commits: AnaliseCommit[]; avisos: string[] }

export interface ReferenciaCodigo {
  repositorio: string;
  caminho: string;
  linha_inicio?: number | null;
  linha_fim?: number | null;
  ref?: string | null;
  trecho?: string | null;
}

export interface ConsultaCodigo {
  id: number;
  plano_id: number | null;
  caso_flow_id: number | null;
  caso_teste_id: number | null;
  pergunta: string;
  conclusao: string;
  referencias: ReferenciaCodigo[];
  tags: string[];
  autor_tipo: 'ia' | 'humano';
  autor: string | null;
  confianca: 'alta' | 'media' | 'baixa' | null;
  criado_em: string | null;
}

export interface RepositorioCodigo {
  alias: string;
  caminho: string;
  existe: boolean;
  branch: string | null;
  ultimo_commit: { sha: string; autor: string; data: string; mensagem: string } | null;
}

export interface TrechoCodigo { repositorio: string; caminho: string; linha: number; texto: string }
export interface ResultadoBuscaCodigo { total: number; limite: number; resultados: TrechoCodigo[]; aviso?: string }
export interface ArquivoCodigo {
  repositorio: string;
  caminho: string;
  ref: string | null;
  linha_inicio: number;
  linha_fim: number;
  total_linhas: number;
  truncado: boolean;
  linhas: { numero: number; texto: string }[];
}

export type SituacaoSincronizacao = 'pendente' | 'processando' | 'sincronizado' | 'erro' | 'descartado' | 'manual';
export interface SincronizacaoFlow {
  id: number;
  caso_flow_id: number;
  numero_caso: number;
  operacao: string;
  status_qa: StatusQaCaso;
  status_flow_destino: string | null;
  anotacao: string;
  situacao: SituacaoSincronizacao;
  situacao_rotulo: string;
  tentativas: number;
  ultimo_erro: string | null;
  solicitado_por: string | null;
  sincronizado_por: string | null;
  sincronizado_em: string | null;
  criado_em: string | null;
  url: string;
}

export interface ResultadoAlterarStatus {
  caso_flow: CasoFlow;
  sincronizacao: SincronizacaoFlow;
  anotacao: string;
  reaproveitada: boolean;
}
