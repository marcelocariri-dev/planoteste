<?php

namespace Src\Interfaces\Mcp;

use Illuminate\Validation\Rule;
use Src\Application\Backlog\UseCases\GerenciarBacklog;
use Src\Application\CasoTeste\DTOs\CasoTesteDados;
use Src\Application\CasoTeste\UseCases\AdicionarCasoTeste;
use Src\Application\CasoTeste\UseCases\AtualizarCasoTeste;
use Src\Application\Cofre\UseCases\GerenciarCofre;
use Src\Application\Codigo\UseCases\ColetarFatosCommit;
use Src\Application\Codigo\UseCases\ConsultarCodigo;
use Src\Application\Codigo\UseCases\ListarConsultasCodigo;
use Src\Application\Codigo\UseCases\RegistrarAnaliseCommit;
use Src\Application\Codigo\UseCases\RegistrarConsultaCodigo;
use Src\Application\Flow\UseCases\AlterarStatusCasoFlow;
use Src\Application\Flow\UseCases\AvaliarCriteriosCasoFlow;
use Src\Application\Flow\UseCases\MarcarSincronizacaoFlow;
use Src\Application\Flow\UseCases\RegistrarCasosDoCasoFlow;
use Src\Application\Release\UseCases\ImportarCasosFlow;
use Src\Application\Release\UseCases\ListarReleases;
use Src\Application\Release\UseCases\ObterRelease;
use Src\Domain\CasoTeste\Enums\TecnicaTeste;
use Src\Domain\CasoTeste\Enums\TipoTeste;
use Src\Domain\Flow\Repositories\SincronizacaoFlowRepositoryInterface;
use Src\Domain\Release\Enums\StatusRelease;
use Src\Domain\Release\Enums\TipoRelease;
use Src\Interfaces\Http\Requests\AlterarStatusCasoFlowRequest;
use Src\Interfaces\Http\Requests\ImportarCasosFlowRequest;
use Src\Interfaces\Http\Requests\RegistrarAnaliseCommitRequest;
use Src\Interfaces\Http\Requests\RegistrarCasosFlowRequest;
use Src\Interfaces\Http\Requests\RegistrarConsultaCodigoRequest;
use Src\Interfaces\Http\Requests\RegistrarExecucaoRequest;
use Src\Application\Correcao\UseCases\AvaliarCriteriosCorrecao;
use Src\Application\Correcao\UseCases\ObterCorrecao;
use Src\Application\Correcao\UseCases\RegistrarValidacaoCorrecao;
use Src\Application\Execucao\DTOs\RegistrarExecucaoDados;
use Src\Application\Execucao\UseCases\ListarExecucoesDoCaso;
use Src\Application\Execucao\UseCases\RegistrarExecucao;
use Src\Application\Modulo\UseCases\GerenciarModulos;
use Src\Application\PlanoTeste\DTOs\PlanoTesteDados;
use Src\Application\PlanoTeste\UseCases\AlterarStatusPlanoTeste;
use Src\Application\PlanoTeste\UseCases\AtualizarPlanoTeste;
use Src\Application\PlanoTeste\UseCases\CriarPlanoTeste;
use Src\Application\PlanoTeste\UseCases\ListarPlanosTeste;
use Src\Application\PlanoTeste\UseCases\ObterPlanoTeste;
use Src\Application\RegraNegocio\UseCases\GerenciarRegras;
use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\CasoTeste\Enums\Prioridade;
use Src\Domain\CasoTeste\Repositories\CasoTesteRepositoryInterface;
use Src\Domain\Cofre\Repositories\CategoriaRepositoryInterface;
use Src\Domain\Execucao\Enums\ResultadoExecucao;
use Src\Domain\Execucao\Enums\Severidade;
use Src\Domain\Modulo\Repositories\ModuloRepositoryInterface;
use Src\Domain\PlanoTeste\Entities\PlanoTeste;
use Src\Domain\PlanoTeste\Enums\EtapaCorrecao;
use Src\Domain\PlanoTeste\Enums\OrigemExterna;
use Src\Domain\PlanoTeste\Enums\StatusPlano;
use Src\Domain\RegraNegocio\Enums\StatusRegra;
use Src\Domain\RegraNegocio\Enums\TipoRegra;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;
use Src\Domain\Shared\Support\Texto;
use Src\Infrastructure\Documentos\ExtratorTexto;
use Src\Interfaces\Http\Requests\AvaliarCriteriosRequest;
use Src\Interfaces\Http\Requests\RegistrarCorrecaoRequest;

/**
 * Ferramentas e prompts que o servidor MCP expõe ao Claude.
 * Cada ferramenta só traduz argumentos e chama os casos de uso da camada Application.
 */
final class RegistroFerramentas
{
    private const LIMITE_TEXTO_DOCUMENTO = 120000;

    /** @var array<string, Ferramenta>|null */
    private ?array $ferramentas = null;

    /** @return Ferramenta[] */
    public function todas(): array
    {
        return array_values($this->ferramentas ??= $this->registrar());
    }

    public function buscar(string $nome): ?Ferramenta
    {
        $this->ferramentas ??= $this->registrar();

        return $this->ferramentas[$nome] ?? null;
    }

    // ------------------------------------------------------------------ esquemas

    private static function texto(string $descricao): array { return ['type' => 'string', 'description' => $descricao]; }
    private static function inteiro(string $descricao): array { return ['type' => 'integer', 'description' => $descricao]; }
    private static function opcoes(array $valores, string $descricao): array { return ['type' => 'string', 'enum' => $valores, 'description' => $descricao]; }

    private static function valores(string $enum): array
    {
        return array_map(fn ($c) => $c->value, $enum::cases());
    }

    private function esquemaCaso(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'titulo' => self::texto('Cenário em poucas palavras (máx. 200)'),
                'pre_condicoes' => self::texto('Estado necessário antes do teste'),
                'passos' => self::texto('Passos numerados, um por linha'),
                'resultado_esperado' => self::texto('Resultado verificável'),
                'prioridade' => self::opcoes(self::valores(Prioridade::class), 'Padrão: media'),
                'modulo' => self::texto('Tag do módulo (ex.: PDV). Opcional'),
            ],
            'required' => ['titulo', 'passos', 'resultado_esperado'],
        ];
    }

    private static function regrasCaso(string $prefixo = ''): array
    {
        return [
            "{$prefixo}titulo" => ['required', 'string', 'max:200'],
            "{$prefixo}pre_condicoes" => ['nullable', 'string'],
            "{$prefixo}passos" => ['required', 'string'],
            "{$prefixo}resultado_esperado" => ['required', 'string'],
            "{$prefixo}prioridade" => ['nullable', Rule::enum(Prioridade::class)],
            "{$prefixo}modulo" => ['nullable', 'string', 'max:100'],
        ];
    }

    // ------------------------------------------------------------------ auxiliares

    private function moduloId(?string $tagOuNome): ?int
    {
        if ($tagOuNome === null || trim($tagOuNome) === '') {
            return null;
        }
        $repo = app(ModuloRepositoryInterface::class);
        $modulo = $repo->buscarPorTag(Texto::tag($tagOuNome));
        if (! $modulo) {
            foreach ($repo->listar() as $m) {
                if (mb_strtolower($m->nome()) === mb_strtolower(trim($tagOuNome))) {
                    $modulo = $m;
                }
            }
        }

        return $modulo?->id() ?? throw new DomainException(sprintf(
            'Módulo "%s" não encontrado. Disponíveis: %s.', $tagOuNome,
            implode(', ', array_map(fn ($m) => $m->tag(), $repo->listar())) ?: 'nenhum (cadastre em Módulos)',
        ));
    }

    private function categoriaId(?string $nome): ?int
    {
        if ($nome === null || trim($nome) === '') {
            return null;
        }
        foreach (app(CategoriaRepositoryInterface::class)->listar() as $c) {
            if (str_contains(mb_strtolower($c->nome()), mb_strtolower(trim($nome)))) {
                return $c->id();
            }
        }
        throw new DomainException("Categoria \"{$nome}\" não encontrada.");
    }

    private function dadosCaso(array $c): CasoTesteDados
    {
        return new CasoTesteDados(
            titulo: $c['titulo'],
            passos: $c['passos'],
            resultadoEsperado: $c['resultado_esperado'],
            prioridade: Prioridade::tryFrom((string) ($c['prioridade'] ?? '')) ?? Prioridade::MEDIA,
            preCondicoes: $c['pre_condicoes'] ?? null,
            moduloId: $this->moduloId($c['modulo'] ?? null),
        );
    }

    /** @return string[] */
    private function aliasesRepositorios(): array
    {
        return array_keys((array) config('softcomshop.repositorios'));
    }

    private static function urlDownload(int $id): string
    {
        return rtrim((string) config('app.url'), '/') . "/api/cofre/documentos/{$id}/download";
    }

    private function nova(
        string $nome, string $titulo, string $descricao, array $propriedades, array $obrigatorios, array $regras, bool $leitura, \Closure $executor,
    ): Ferramenta {
        return new Ferramenta($nome, $titulo, $descricao, $propriedades, $obrigatorios, $regras, $leitura, $executor);
    }

    // ------------------------------------------------------------------ ferramentas

    /** @return array<string, Ferramenta> */
    private function registrar(): array
    {
        $lista = [
            // ---------- visão geral
            $this->nova('resumo_qualidade', 'Resumo da qualidade',
                'Panorama geral: planos por status, casos por resultado, taxa de sucesso, regras por status e backlogs.',
                [], [], [], true,
                function () {
                    $planos = app(ListarPlanosTeste::class)->executar();
                    $soma = ['total' => 0, 'passou' => 0, 'falhou' => 0, 'bloqueado' => 0, 'nao_executado' => 0];
                    $porStatus = array_fill_keys(self::valores(StatusPlano::class), 0);
                    foreach ($planos as $p) {
                        $porStatus[$p['status']]++;
                        foreach ($soma as $k => $_) {
                            $soma[$k] += $p['resumo'][$k];
                        }
                    }
                    $executados = $soma['total'] - $soma['nao_executado'];
                    $regras = app(GerenciarRegras::class)->listar(null, null, null, null);
                    $regrasPorStatus = array_fill_keys(self::valores(StatusRegra::class), 0);
                    foreach ($regras as $r) {
                        $regrasPorStatus[$r['status']]++;
                    }

                    return [
                        'planos' => ['total' => count($planos), 'por_status' => $porStatus],
                        'casos' => $soma + [
                            'percentual_executado' => $soma['total'] ? round($executados / $soma['total'] * 100, 1) : 0,
                            'percentual_sucesso' => $executados ? round($soma['passou'] / $executados * 100, 1) : 0,
                        ],
                        'planos_com_falhas' => array_values(array_map(
                            fn ($p) => ['id' => $p['id'], 'nome' => $p['nome'], 'falhou' => $p['resumo']['falhou'], 'bloqueado' => $p['resumo']['bloqueado']],
                            array_filter($planos, fn ($p) => $p['resumo']['falhou'] + $p['resumo']['bloqueado'] > 0),
                        )),
                        'regras' => ['total' => count($regras), 'por_status' => $regrasPorStatus],
                        'backlogs' => count(app(GerenciarBacklog::class)->listar(null)),
                    ];
                }),

            // ---------- planos
            $this->nova('listar_planos', 'Listar planos de teste',
                'Lista os planos de teste com o resumo de execução (total, passou, falhou, bloqueado, não executado).',
                ['busca' => self::texto('Filtra por nome, projeto ou versão'), 'status' => self::opcoes(self::valores(StatusPlano::class), 'Filtra pelo status')],
                [], ['busca' => ['nullable', 'string'], 'status' => ['nullable', Rule::enum(StatusPlano::class)]], true,
                fn (array $a) => app(ListarPlanosTeste::class)->executar($a['busca'] ?? null, $a['status'] ?? null)),

            $this->nova('obter_plano', 'Obter plano de teste',
                'Detalhes de um plano: dados, resumo e todos os casos com o resultado atual de cada um.',
                ['plano_id' => self::inteiro('ID do plano')], ['plano_id'], ['plano_id' => ['required', 'integer']], true,
                fn (array $a) => app(ObterPlanoTeste::class)->executar($a['plano_id'])),

            $this->nova('criar_plano', 'Criar plano de teste',
                'Cria um plano de teste (começa como rascunho).',
                [
                    'nome' => self::texto('Nome do plano (máx. 150)'),
                    'projeto' => self::texto('Sistema/projeto testado'),
                    'versao' => self::texto('Versão testada, ex.: 03.08.00'),
                    'responsavel' => self::texto('Responsável'),
                    'descricao' => self::texto('Escopo do plano'),
                ], ['nome'],
                ['nome' => ['required', 'string', 'max:150'], 'projeto' => ['nullable', 'string', 'max:100'], 'versao' => ['nullable', 'string', 'max:50'],
                    'responsavel' => ['nullable', 'string', 'max:100'], 'descricao' => ['nullable', 'string']],
                false,
                fn (array $a) => app(CriarPlanoTeste::class)->executar(PlanoTesteDados::deArray($a))),

            $this->nova('atualizar_plano', 'Atualizar plano de teste',
                'Altera nome, projeto, versão, responsável ou descrição de um plano (não concluído). Campos omitidos são mantidos.',
                [
                    'plano_id' => self::inteiro('ID do plano'), 'nome' => self::texto('Nome'), 'projeto' => self::texto('Projeto'),
                    'versao' => self::texto('Versão'), 'responsavel' => self::texto('Responsável'), 'descricao' => self::texto('Descrição'),
                ], ['plano_id'],
                ['plano_id' => ['required', 'integer'], 'nome' => ['nullable', 'string', 'max:150'], 'projeto' => ['nullable', 'string', 'max:100'],
                    'versao' => ['nullable', 'string', 'max:50'], 'responsavel' => ['nullable', 'string', 'max:100'], 'descricao' => ['nullable', 'string']],
                false,
                function (array $a) {
                    $atual = app(ObterPlanoTeste::class)->executar($a['plano_id']);
                    $dados = [];
                    foreach (['nome', 'projeto', 'versao', 'responsavel', 'descricao'] as $c) {
                        $dados[$c] = array_key_exists($c, $a) ? $a[$c] : $atual[$c];
                    }

                    return app(AtualizarPlanoTeste::class)->executar($a['plano_id'], PlanoTesteDados::deArray($dados));
                }),

            $this->nova('alterar_status_plano', 'Concluir ou reabrir plano',
                'Conclui um plano (bloqueia alterações) ou reabre um plano concluído.',
                ['plano_id' => self::inteiro('ID do plano'), 'acao' => self::opcoes(['concluir', 'reabrir'], 'Ação')], ['plano_id', 'acao'],
                ['plano_id' => ['required', 'integer'], 'acao' => ['required', Rule::in(['concluir', 'reabrir'])]], false,
                fn (array $a) => app(AlterarStatusPlanoTeste::class)->executar($a['plano_id'], $a['acao'])),

            // ---------- casos
            $this->nova('adicionar_casos', 'Adicionar casos de teste',
                'Adiciona um ou mais casos de teste a um plano (não concluído), em uma única transação.',
                ['plano_id' => self::inteiro('ID do plano'), 'casos' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => $this->esquemaCaso()]],
                ['plano_id', 'casos'],
                ['plano_id' => ['required', 'integer'], 'casos' => ['required', 'array', 'min:1', 'max:100']] + self::regrasCaso('casos.*.'),
                false,
                function (array $a) {
                    $criados = app(TransactionManagerInterface::class)->executar(
                        fn () => array_map(fn (array $c) => app(AdicionarCasoTeste::class)->executar($a['plano_id'], $this->dadosCaso($c)), $a['casos']),
                    );

                    return [
                        'plano_id' => $a['plano_id'],
                        'criados' => count($criados),
                        'casos' => array_map(fn ($c) => ['id' => $c['id'], 'ordem' => $c['ordem'], 'titulo' => $c['titulo']], $criados),
                    ];
                }),

            $this->nova('atualizar_caso', 'Atualizar caso de teste',
                'Altera um caso de teste existente. Campos omitidos são mantidos.',
                ['caso_id' => self::inteiro('ID do caso')] + $this->esquemaCaso()['properties'], ['caso_id'],
                ['caso_id' => ['required', 'integer'], 'titulo' => ['nullable', 'string', 'max:200'], 'passos' => ['nullable', 'string'],
                    'resultado_esperado' => ['nullable', 'string']] + array_intersect_key(self::regrasCaso(), array_flip(['pre_condicoes', 'prioridade', 'modulo'])),
                false,
                function (array $a) {
                    $caso = app(CasoTesteRepositoryInterface::class)->buscarPorId($a['caso_id'])
                        ?? throw EntidadeNaoEncontradaException::para('Caso de teste', $a['caso_id']);
                    $modulo = array_key_exists('modulo', $a)
                        ? $a['modulo']
                        : ($caso->moduloId() ? app(ModuloRepositoryInterface::class)->buscarPorId($caso->moduloId())?->tag() : null);

                    return app(AtualizarCasoTeste::class)->executar($a['caso_id'], $this->dadosCaso([
                        'titulo' => $a['titulo'] ?? $caso->titulo(),
                        'passos' => $a['passos'] ?? $caso->passos(),
                        'resultado_esperado' => $a['resultado_esperado'] ?? $caso->resultadoEsperado(),
                        'prioridade' => $a['prioridade'] ?? $caso->prioridade()->value,
                        'pre_condicoes' => array_key_exists('pre_condicoes', $a) ? $a['pre_condicoes'] : $caso->preCondicoes(),
                        'modulo' => $modulo,
                    ]));
                }),

            // ---------- execuções
            $this->nova('registrar_execucao', 'Registrar execução',
                'Registra o resultado da execução de um caso. "falhou" e "bloqueado" exigem observação; em casos de release/Flow, "falhou" exige severidade e casos com evidência obrigatória exigem evidência.',
                [
                    'caso_id' => self::inteiro('ID do caso'),
                    'resultado' => self::opcoes(self::valores(ResultadoExecucao::class), 'Resultado'),
                    'observacao' => self::texto('Resultado obtido / motivo (obrigatório se falhou ou bloqueado)'),
                    'executado_por' => self::texto('Quem executou'),
                    'severidade' => self::opcoes(self::valores(Severidade::class), 'Severidade do defeito (obrigatória se falhou em caso de release/Flow)'),
                    'defeito_ref' => self::texto('Nº do caso de retorno no Flow ou link do defeito'),
                    'evidencia' => self::texto('Link ou caminho do relatório/print (obrigatória se o caso exigir evidência)'),
                    'ambiente' => self::texto('Ambiente da execução'),
                ], ['caso_id', 'resultado'],
                ['caso_id' => ['required', 'integer']] + RegistrarExecucaoRequest::regras(),
                false,
                fn (array $a) => app(RegistrarExecucao::class)->executar($a['caso_id'], RegistrarExecucaoDados::deArray($a + ['executado_por' => 'Claude (MCP)']))),

            $this->nova('listar_execucoes', 'Histórico de execuções',
                'Histórico de execuções de um caso, da mais recente para a mais antiga.',
                ['caso_id' => self::inteiro('ID do caso')], ['caso_id'], ['caso_id' => ['required', 'integer']], true,
                fn (array $a) => app(ListarExecucoesDoCaso::class)->executar($a['caso_id'])),

            // ---------- módulos
            $this->nova('listar_modulos', 'Listar módulos',
                'Módulos (departamentos) com tag, total de regras e de documentos.',
                [], [], [], true,
                fn () => app(GerenciarModulos::class)->listar()),

            // ---------- regras de negócio
            $this->nova('listar_regras', 'Listar regras de negócio',
                'Lista as regras de negócio (sem o texto) com status de validação PM/PO e contagem de marcadores.',
                [
                    'modulo' => self::texto('Tag do módulo'),
                    'status' => self::opcoes(self::valores(StatusRegra::class), 'Status'),
                    'tipo' => self::opcoes(self::valores(TipoRegra::class), 'Tipo'),
                    'busca' => self::texto('Busca no título e no texto'),
                ], [],
                ['modulo' => ['nullable', 'string'], 'status' => ['nullable', Rule::enum(StatusRegra::class)],
                    'tipo' => ['nullable', Rule::enum(TipoRegra::class)], 'busca' => ['nullable', 'string']],
                true,
                fn (array $a) => app(GerenciarRegras::class)->listar($this->moduloId($a['modulo'] ?? null), $a['status'] ?? null, $a['tipo'] ?? null, $a['busca'] ?? null)),

            $this->nova('obter_regra', 'Obter regra de negócio',
                'Texto completo (markdown) da regra, marcadores (caso, regra, critério, exceção, dúvida), casos extraídos e validações PM/PO.',
                ['regra_id' => self::inteiro('ID da regra')], ['regra_id'], ['regra_id' => ['required', 'integer']], true,
                fn (array $a) => app(GerenciarRegras::class)->obter($a['regra_id'])),

            $this->nova('criar_regra', 'Criar regra de negócio',
                'Cria uma regra de negócio em rascunho. Marque casos com "::: caso #CT-01 [alta] Título\nPré-condições: ...\nPassos:\n1. ...\nResultado esperado: ...\n:::". '
                . 'Blocos regra, criterio, excecao e duvida podem ficar soltos ou DENTRO de um caso (antes do ::: que fecha o caso): '
                . 'regra vira pré-condição, critério vira resultado esperado, exceção vira passo e dúvida fica como alerta. '
                . 'Para estruturas XML/JSON use "::: xml Título\n<conteudo literal>\n:::" ou "::: json" (pode ficar dentro de caso, regra, critério ou exceção; vai para o caso como bloco de código).',
                [
                    'modulo' => self::texto('Tag do módulo'),
                    'titulo' => self::texto('Título (máx. 200)'),
                    'tipo' => self::opcoes(self::valores(TipoRegra::class), 'melhoria ou novo_modulo'),
                    'conteudo' => self::texto('Texto em markdown com marcadores'),
                    'autor' => self::texto('Autor'),
                    'data_entrega' => self::texto('Data de entrega prevista (AAAA-MM-DD)'),
                ], ['modulo', 'titulo', 'tipo', 'conteudo'],
                ['modulo' => ['required', 'string'], 'titulo' => ['required', 'string', 'max:200'], 'tipo' => ['required', Rule::enum(TipoRegra::class)],
                    'conteudo' => ['required', 'string'], 'autor' => ['nullable', 'string', 'max:100'], 'data_entrega' => ['nullable', 'date_format:Y-m-d']],
                false,
                fn (array $a) => app(GerenciarRegras::class)->criar([
                    'modulo_id' => $this->moduloId($a['modulo']), 'titulo' => $a['titulo'], 'tipo' => $a['tipo'],
                    'conteudo' => $a['conteudo'], 'autor' => $a['autor'] ?? 'Claude (MCP)', 'data_entrega' => $a['data_entrega'] ?? null,
                ])),

            $this->nova('atualizar_regra', 'Atualizar regra de negócio',
                'Substitui o texto (e opcionalmente título/tipo/módulo) de uma regra em rascunho ou reprovada. Gera nova versão.',
                [
                    'regra_id' => self::inteiro('ID da regra'), 'conteudo' => self::texto('Novo texto completo em markdown'),
                    'titulo' => self::texto('Título'), 'tipo' => self::opcoes(self::valores(TipoRegra::class), 'Tipo'),
                    'modulo' => self::texto('Tag do módulo'), 'autor' => self::texto('Autor'),
                ], ['regra_id', 'conteudo'],
                ['regra_id' => ['required', 'integer'], 'conteudo' => ['required', 'string'], 'titulo' => ['nullable', 'string', 'max:200'],
                    'tipo' => ['nullable', Rule::enum(TipoRegra::class)], 'modulo' => ['nullable', 'string'], 'autor' => ['nullable', 'string', 'max:100']],
                false,
                function (array $a) {
                    $regras = app(GerenciarRegras::class);
                    $atual = $regras->obter($a['regra_id']);

                    return $regras->editar($a['regra_id'], [
                        'modulo_id' => isset($a['modulo']) ? $this->moduloId($a['modulo']) : $atual['modulo_id'],
                        'titulo' => $a['titulo'] ?? $atual['titulo'],
                        'tipo' => $a['tipo'] ?? $atual['tipo'],
                        'conteudo' => $a['conteudo'],
                        'autor' => $a['autor'] ?? 'Claude (MCP)',
                    ]);
                }),

            $this->nova('definir_data_entrega', 'Definir data de entrega da regra',
                'Define (ou remove, com valor vazio) a data de entrega prevista de uma regra. Vale em qualquer status.',
                ['regra_id' => self::inteiro('ID da regra'), 'data_entrega' => self::texto('AAAA-MM-DD; vazio remove')], ['regra_id'],
                ['regra_id' => ['required', 'integer'], 'data_entrega' => ['nullable', 'date_format:Y-m-d']], false,
                fn (array $a) => app(GerenciarRegras::class)->definirDataEntrega($a['regra_id'], $a['data_entrega'] ?? null)),

            $this->nova('gerar_plano_da_regra', 'Gerar plano a partir da regra',
                'Transforma os blocos "::: caso" da regra em casos de teste, num plano novo ou existente (sem duplicar).',
                ['regra_id' => self::inteiro('ID da regra'), 'plano_id' => self::inteiro('Plano de destino (omita para criar um novo)')],
                ['regra_id'], ['regra_id' => ['required', 'integer'], 'plano_id' => ['nullable', 'integer']], false,
                fn (array $a) => app(GerenciarRegras::class)->gerarPlano($a['regra_id'], $a['plano_id'] ?? null, null)),

            // ---------- cofre
            $this->nova('buscar_documentos', 'Buscar documentos no cofre',
                'Lista documentos e normas técnicas do cofre (metadados e link de download).',
                ['busca' => self::texto('Título, arquivo, descrição ou tag'), 'modulo' => self::texto('Tag do módulo'), 'categoria' => self::texto('Nome (ou parte) da categoria')],
                [], ['busca' => ['nullable', 'string'], 'modulo' => ['nullable', 'string'], 'categoria' => ['nullable', 'string']], true,
                function (array $a) {
                    $cofre = app(GerenciarCofre::class);
                    $categorias = array_column($cofre->listarCategorias(), 'nome', 'id');

                    return array_map(fn ($d) => [
                        'id' => $d['id'], 'titulo' => $d['titulo'], 'categoria' => $categorias[$d['categoria_id']] ?? null,
                        'modulo_id' => $d['modulo_id'], 'regra_id' => $d['regra_id'], 'arquivo' => $d['arquivo']['nome_original'],
                        'tamanho' => $d['arquivo']['tamanho'], 'tags' => $d['tags'], 'descricao' => $d['descricao'],
                        'pode_ler_texto' => in_array($d['arquivo']['extensao'], [...ExtratorTexto::EXTENSOES_TEXTO, 'docx'], true),
                        'download' => self::urlDownload($d['id']),
                    ], $cofre->listar([
                        'busca' => $a['busca'] ?? null,
                        'modulo_id' => $this->moduloId($a['modulo'] ?? null),
                        'categoria_id' => $this->categoriaId($a['categoria'] ?? null),
                    ]));
                }),

            $this->nova('ler_documento', 'Ler documento do cofre',
                'Devolve o texto de um documento do cofre (.txt, .md, .csv, .json, .xml, .docx...). PDFs e imagens não são convertidos: use o link de download.',
                ['documento_id' => self::inteiro('ID do documento')], ['documento_id'], ['documento_id' => ['required', 'integer']], true,
                function (array $a) {
                    $arquivo = app(GerenciarCofre::class)->arquivoParaDownload($a['documento_id']);
                    $texto = ExtratorTexto::extrair((string) file_get_contents($arquivo['caminho']), $arquivo['nome'], $arquivo['mime']);
                    if ($texto === null) {
                        return "O arquivo \"{$arquivo['nome']}\" ({$arquivo['mime']}) não pode ser convertido em texto aqui. "
                            . 'Baixe em ' . self::urlDownload($a['documento_id']) . ' e anexe na conversa.';
                    }
                    $cortado = mb_strlen($texto) > self::LIMITE_TEXTO_DOCUMENTO;

                    return "# {$arquivo['nome']}\n\n" . mb_substr($texto, 0, self::LIMITE_TEXTO_DOCUMENTO)
                        . ($cortado ? "\n\n[... texto cortado em " . self::LIMITE_TEXTO_DOCUMENTO . ' caracteres]' : '');
                }),

            // ---------- backlog
            $this->nova('listar_backlogs', 'Listar product backlogs', 'Backlogs gerados, com total de épicos e histórias.',
                [], [], [], true, fn () => app(GerenciarBacklog::class)->listar(null)),

            $this->nova('obter_backlog', 'Obter product backlog', 'Épicos, histórias e critérios de aceite de um backlog.',
                ['backlog_id' => self::inteiro('ID do backlog')], ['backlog_id'], ['backlog_id' => ['required', 'integer']], true,
                function (array $a) {
                    $b = app(GerenciarBacklog::class)->obter($a['backlog_id']);
                    unset($b['prompt'], $b['resposta_bruta']);

                    return $b;
                }),

            $this->nova('salvar_backlog', 'Salvar product backlog',
                'Salva no sistema um product backlog que você gerou (épicos > histórias > critérios de aceite em Gherkin).',
                [
                    'titulo' => self::texto('Título do backlog'),
                    'orientacoes' => self::texto('Resumo das orientações usadas'),
                    'modulo' => self::texto('Tag do módulo'),
                    'regra_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Regras usadas como base'],
                    'epicos' => ['type' => 'array', 'minItems' => 1, 'items' => [
                        'type' => 'object',
                        'properties' => [
                            'codigo' => self::texto('EP-01'), 'titulo' => self::texto('Título'), 'descricao' => self::texto('Objetivo de negócio'),
                            'historias' => ['type' => 'array', 'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'codigo' => self::texto('US-01'), 'titulo' => self::texto('Título'),
                                    'como_um' => self::texto('Persona'), 'quero' => self::texto('Ação'), 'para' => self::texto('Benefício'),
                                    'criterios_aceite' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Dado ... Quando ... Então ...'],
                                    'prioridade' => self::opcoes(['Must', 'Should', 'Could', "Won't"], 'MoSCoW'),
                                    'estimativa' => self::inteiro('Story points (1, 2, 3, 5, 8, 13)'),
                                    'observacoes' => self::texto('Dependências, riscos, dúvidas'),
                                ],
                                'required' => ['titulo', 'como_um', 'quero', 'para', 'criterios_aceite'],
                            ]],
                        ],
                        'required' => ['titulo', 'historias'],
                    ]],
                ], ['titulo', 'orientacoes', 'epicos'],
                ['titulo' => ['required', 'string', 'max:200'], 'orientacoes' => ['required', 'string'], 'modulo' => ['nullable', 'string'],
                    'regra_ids' => ['nullable', 'array'], 'regra_ids.*' => ['integer'], 'epicos' => ['required', 'array', 'min:1'],
                    'epicos.*.titulo' => ['required', 'string'], 'epicos.*.historias' => ['required', 'array', 'min:1']],
                false,
                fn (array $a) => app(GerenciarBacklog::class)->registrarGeradoExternamente([
                    'titulo' => $a['titulo'], 'orientacoes' => $a['orientacoes'], 'modulo_id' => $this->moduloId($a['modulo'] ?? null),
                    'regra_ids' => $a['regra_ids'] ?? [],
                ], $a['epicos'], 'Claude (MCP)')),

            $this->nova('gerar_plano_do_backlog', 'Gerar plano a partir do backlog',
                'Cada história vira um caso de teste (Quando -> passos, Então -> resultado esperado), num plano novo ou existente.',
                [
                    'backlog_id' => self::inteiro('ID do backlog'), 'plano_id' => self::inteiro('Plano de destino (omita para criar um novo)'),
                    'historias' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Códigos das histórias (omita para todas)'],
                ], ['backlog_id'],
                ['backlog_id' => ['required', 'integer'], 'plano_id' => ['nullable', 'integer'], 'historias' => ['nullable', 'array'], 'historias.*' => ['string']],
                false,
                fn (array $a) => app(GerenciarBacklog::class)->gerarPlano($a['backlog_id'], $a['plano_id'] ?? null, $a['historias'] ?? null)),

            // ---------- validação de correção (fluxo da IA de análise)
            $this->nova('registrar_validacao_correcao', 'Registrar validação de correção',
                'Use depois que a IA analisou o ticket (SoftFlow/Painel Report, Brainiac) e definiu como validar a correção. Gera (ou atualiza) o plano de teste de CORREÇÃO do ticket, '
                . 'com CRITÉRIOS DE ACEITE verificáveis e CASOS de teste ligados a eles (positivos, negativos e regressão). É idempotente por ticket: chamar de novo atualiza o plano, '
                . 'mescla critérios (preservando os já avaliados) e não duplica casos. etapa=report grava a triagem (critérios pendentes + casos de reteste, com o parecer de triagem); '
                . 'etapa=correcao (padrão) é a homologação. Depois de executar os testes, use registrar_execucao e avaliar_criterios_correcao. '
                . 'NUNCA envie tokens, senhas ou dados pessoais/sensíveis de clientes.',
                [
                    'ticket' => self::texto('Número do ticket, ex.: #103073 (SoftFlow) ou FLOW-1234. Identifica o plano (idempotência)'),
                    'titulo' => self::texto('Título curto da correção'),
                    'origem' => self::opcoes(self::valores(OrigemExterna::class), 'Sistema do ticket. Padrão: softflow'),
                    'etapa' => self::opcoes(self::valores(EtapaCorrecao::class), 'report (triagem) ou correcao (homologação). Padrão: correcao'),
                    'parecer' => self::texto('Parecer da IA, ex.: "Bug confirmado para correção", "Aprovado no escopo testado", "Reprovado", "Inconclusivo para a entrega"'),
                    'modulo' => self::texto('Tag do módulo (ex.: PDV). Opcional'),
                    'analise' => self::texto('Análise da IA em markdown (causa, correção, riscos), sem dados sensíveis'),
                    'responsavel' => self::texto('Responsável'),
                    'rastreabilidade' => [
                        'type' => 'object',
                        'description' => 'Opcional. Chaves: ' . implode(', ', PlanoTeste::CAMPOS_RASTREABILIDADE) . ' (valores texto; omita o que não souber).',
                        'properties' => array_fill_keys(PlanoTeste::CAMPOS_RASTREABILIDADE, ['type' => 'string']),
                    ],
                    'criterios_aceite' => ['type' => 'array', 'minItems' => 1, 'description' => 'Critérios observáveis e verificáveis. Sem código, são numerados CA-01, CA-02...', 'items' => ['anyOf' => [
                        ['type' => 'string'],
                        ['type' => 'object', 'properties' => ['codigo' => self::texto('CA-01'), 'descricao' => self::texto('Critério verificável')], 'required' => ['descricao']],
                    ]]],
                    'casos' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => [
                        'type' => 'object',
                        'properties' => [
                            'numero' => self::texto('Número do caso, ex.: CT-01 (usado para não duplicar)'),
                            'titulo' => self::texto('Cenário (máx. 200)'),
                            'pre_condicoes' => self::texto('Estado necessário antes do teste'),
                            'passos' => self::texto('Passos numerados, um por linha'),
                            'resultado_esperado' => self::texto('Resultado verificável'),
                            'prioridade' => self::opcoes(self::valores(Prioridade::class), 'Padrão: media'),
                            'criterios' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Códigos dos critérios cobertos, ex.: ["CA-01"]'],
                        ],
                        'required' => ['titulo', 'passos', 'resultado_esperado'],
                    ]],
                ],
                ['ticket', 'titulo', 'criterios_aceite', 'casos'],
                RegistrarCorrecaoRequest::regras(), false,
                fn (array $a) => app(RegistrarValidacaoCorrecao::class)->executar($a)),

            $this->nova('avaliar_criterios_correcao', 'Avaliar critérios de aceite da correção',
                'Marca critérios de aceite de um plano de correção como atendido/não atendido, com a evidência (ex.: link do relatório ou artefato). Devolve o plano com o veredito '
                . '(aprovada = Aprovado no escopo testado, reprovada = Reprovado, pendente = Inconclusivo).',
                [
                    'plano_id' => self::inteiro('ID do plano de correção'),
                    'avaliacoes' => ['type' => 'array', 'minItems' => 1, 'items' => [
                        'type' => 'object',
                        'properties' => [
                            'codigo' => self::texto('Código do critério, ex.: CA-01'),
                            'atendido' => ['type' => 'boolean', 'description' => 'true = atendido; false = não atendido'],
                            'evidencia' => self::texto('Evidência objetiva (resultado observado, link do relatório). Sem dados sensíveis'),
                        ],
                        'required' => ['codigo', 'atendido'],
                    ]],
                    'avaliado_por' => self::texto('Quem avaliou. Padrão: Claude (MCP)'),
                ],
                ['plano_id', 'avaliacoes'],
                ['plano_id' => ['required', 'integer']] + AvaliarCriteriosRequest::regras(), false,
                fn (array $a) => app(AvaliarCriteriosCorrecao::class)->executar($a['plano_id'], $a['avaliacoes'], $a['avaliado_por'] ?? null)),

            $this->nova('obter_correcao', 'Obter plano de correção',
                'Plano de correção por ticket (ou plano_id): análise, parecer, rastreabilidade, critérios de aceite com status/evidência, casos com o último resultado e veredito.',
                ['ticket' => self::texto('Ticket do plano, ex.: #103073'), 'plano_id' => self::inteiro('ID do plano (alternativa ao ticket)')],
                [], ['ticket' => ['nullable', 'string'], 'plano_id' => ['nullable', 'integer']], true,
                fn (array $a) => app(ObterCorrecao::class)->executar($a['plano_id'] ?? null, $a['ticket'] ?? null)),

            // ---------- releases / flow / código (a IA lê o Flow e o Brainiac e traz os dados; este sistema não chama nenhum dos dois)
            $this->nova('listar_releases', 'Listar releases e hotfixes',
                'Releases/hotfixes do Flow já importadas, com plano_id, nº de casos do Flow e métricas resumidas (execução, aprovação, go/no-go sugerido).',
                ['tipo' => self::opcoes(self::valores(TipoRelease::class), 'release (X.YY.00) | hotfix (X.YY.NN, NN>0) | outro (BUG, MELHORIA...)'),
                    'status' => self::opcoes(self::valores(StatusRelease::class), 'Situação da release')],
                [], ['tipo' => ['nullable', Rule::enum(TipoRelease::class)], 'status' => ['nullable', Rule::enum(StatusRelease::class)]], true,
                fn (array $a) => app(ListarReleases::class)->executar($a['tipo'] ?? null, $a['status'] ?? null)),

            $this->nova('importar_casos_flow', 'Importar casos do Flow de uma versão',
                'Use depois de ler os casos "Aguardando Teste" da versão no SoftFlow. Cria/atualiza a release (release, hotfix ou outro), o plano de teste da release '
                . '(com parâmetros de QA padrão) e os casos do Flow. Idempotente pela versão e pelo número do caso; nunca sobrescreve status de QA nem critérios. Em lotes de até 200 casos.',
                [
                    'versao' => self::texto('Versão do Flow, ex.: 3.07.02 (X.YY.00 = release; NN > 0 = hotfix; outra = tipo outro)'),
                    'flow_versao_id' => self::inteiro('ID da versão no Flow (ex.: 4753)'),
                    'produto' => self::texto('Padrão: SOFTCOMSHOP'),
                    'flow_produto_id' => self::inteiro('ID do produto no Flow (padrão 92)'),
                    'data_prevista' => self::texto('AAAA-MM-DD'),
                    'casos' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 500, 'items' => [
                        'type' => 'object',
                        'properties' => [
                            'numero' => self::inteiro('Número do caso no Flow, ex.: 104981'),
                            'resumo' => self::texto('Resumo/título do caso'),
                            'status_flow' => self::texto('Status no Flow, ex.: Aguardando Teste'),
                            'status_flow_id' => self::inteiro('ID do status no Flow (opcional)'),
                            'tipo' => self::opcoes(['CASO', 'REPORT'], 'Tipo de abertura'),
                            'modulo' => self::texto('Módulo no Flow'),
                            'dev' => self::texto('Dev atribuído'),
                            'qa' => self::texto('QA atribuído'),
                            'importancia' => self::texto('Importância'),
                            'aberto_em' => self::texto('AAAA-MM-DD ou DD/MM/AAAA'),
                            'url' => self::texto('Link do caso (padrão: url do Flow + número)'),
                        ],
                        'required' => ['numero', 'resumo', 'status_flow'],
                    ]],
                ],
                ['versao', 'casos'], ImportarCasosFlowRequest::regras(), false,
                fn (array $a) => app(ImportarCasosFlow::class)->executar($a)),

            $this->nova('obter_release', 'Obter release',
                'Release, plano com parâmetros de QA, casos do Flow (status QA e Flow, veredito, critérios, nº de casos de teste, badges da análise de commit), '
                . 'métricas de qualidade e go/no-go sugerido. Informe release_id ou versao.',
                ['release_id' => self::inteiro('ID da release'), 'versao' => self::texto('Versão, ex.: 3.07.02')],
                [], ['release_id' => ['nullable', 'integer'], 'versao' => ['nullable', 'string', 'max:50']], true,
                fn (array $a) => app(ObterRelease::class)->executar($a['release_id'] ?? null, $a['versao'] ?? null)),

            $this->nova('analisar_commit_local', 'Analisar commit no git local',
                'Lê os fatos dos commits do caso (mensagem começando pelo número do caso) ou de um sha nos repositórios do SoftcomShop (git local, somente leitura): '
                . 'arquivos, migrations (e se são destrutivas), arquivos/módulos críticos e risco sugerido. Não grava nada (use registrar_analise_commit). '
                . 'Se não achar, avisa que é preciso git fetch no host; use então o sha citado no Brainiac/anotações do caso. Exige caso ou sha.',
                ['caso' => self::inteiro('Número do caso no Flow'), 'repositorio' => self::opcoes($this->aliasesRepositorios(), 'Repositório (padrão: todos)'),
                    'sha' => self::texto('Sha do commit (7 a 40 hex)')],
                [], ['caso' => ['nullable', 'integer', 'min:1'], 'repositorio' => ['nullable', 'string', 'max:60'], 'sha' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{7,40}$/']], true,
                fn (array $a) => app(ColetarFatosCommit::class)->executar($a['caso'] ?? null, $a['repositorio'] ?? null, $a['sha'] ?? null)),

            $this->nova('registrar_analise_commit', 'Registrar análise de commit',
                'Grava (upsert por caso + repositório + sha) a análise de um commit do caso do Flow. Se o sha existe no git local, os fatos (arquivos, migrations, quantidades) vêm do git e prevalecem; '
                . 'você complementa com o resumo do Brainiac (com document_id e revision_id), regras críticas, critérios sugeridos, áreas de regressão e risco (que só pode SUBIR sem justificativa). '
                . 'Sem sha local, grava fonte_fatos=ia com o que informar. NUNCA envie dados pessoais de clientes.',
                [
                    'caso' => self::inteiro('Número do caso no Flow'),
                    'versao' => self::texto('Versão da release (desambigua se o caso estiver em mais de uma)'),
                    'repositorio' => self::opcoes($this->aliasesRepositorios(), 'Repositório do commit'),
                    'sha' => self::texto('Sha do commit'),
                    'resumo_brainiac' => self::texto('Resumo do conhecimento do Brainiac sobre o caso/módulo (markdown)'),
                    'brainiac_documentos' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'document_id' => self::texto('ID do documento'), 'path' => self::texto('Caminho no Brainiac'), 'revision_id' => self::texto('Revisão lida'), 'titulo' => self::texto('Título'),
                    ], 'required' => ['document_id', 'revision_id']]],
                    'regras_criticas' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'descricao' => self::texto('Regra de negócio crítica alterada'), 'arquivo' => self::texto('Arquivo'), 'motivo' => self::texto('Por que é crítica'),
                        'fonte' => self::opcoes(['ia', 'brainiac'], 'Origem da informação'),
                    ], 'required' => ['descricao', 'motivo']]],
                    'criterios_sugeridos' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Critérios de aceite propostos'],
                    'areas_regressao' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Telas/rotinas que exigem regressão'],
                    'risco' => ['type' => 'object', 'properties' => ['probabilidade' => self::inteiro('1 a 3'), 'impacto' => self::inteiro('1 a 3'), 'justificativa' => self::texto('Obrigatória para rebaixar')], 'required' => ['probabilidade', 'impacto']],
                    'arquivos' => ['type' => 'array', 'description' => 'Só usado se o sha não existir localmente', 'items' => ['type' => 'object', 'properties' => [
                        'caminho' => self::texto('Caminho'), 'status' => self::texto('A|M|D'), 'adicionadas' => self::inteiro('Linhas +'), 'removidas' => self::inteiro('Linhas -')], 'required' => ['caminho']]],
                    'tem_migration' => ['type' => 'boolean', 'description' => 'Só usado se o sha não existir localmente'],
                    'migrations' => ['type' => 'array', 'description' => 'Só usado se o sha não existir localmente', 'items' => ['type' => 'object', 'properties' => [
                        'caminho' => self::texto('Caminho'), 'operacoes' => ['type' => 'array', 'items' => ['type' => 'string']], 'destrutiva' => ['type' => 'boolean']], 'required' => ['caminho']]],
                ],
                ['caso', 'repositorio'], RegistrarAnaliseCommitRequest::regras(), false,
                fn (array $a) => app(RegistrarAnaliseCommit::class)->executar($a)),

            $this->nova('registrar_casos_flow', 'Registrar critérios e casos de teste de um caso do Flow',
                'Para um caso do Flow já importado: mescla os critérios de aceite (CA-01...), grava a análise/parecer e cria os casos de teste no plano da release, '
                . 'ligados aos critérios que cobrem. Idempotente (referência flow:{versao}:{caso}:{CT-xx}): não duplica. Use tipo_teste=migracao_dados se houver migration; '
                . 'risco (probabilidade x impacto, 1 a 3) coerente com a análise; risco alto/crítico implica evidência obrigatória.',
                [
                    'caso' => self::inteiro('Número do caso no Flow'),
                    'versao' => self::texto('Versão da release (desambigua)'),
                    'analise' => self::texto('Análise da IA (markdown), sem dados sensíveis'),
                    'parecer' => self::texto('Parecer curto, ex.: "Pronto para teste"'),
                    'modulo' => self::texto('Tag do módulo (ex.: PDV)'),
                    'criterios_aceite' => ['type' => 'array', 'minItems' => 1, 'description' => 'Critérios observáveis. Sem código, são numerados CA-01...', 'items' => ['anyOf' => [
                        ['type' => 'string'],
                        ['type' => 'object', 'properties' => ['codigo' => self::texto('CA-01'), 'descricao' => self::texto('Critério verificável')], 'required' => ['descricao']],
                    ]]],
                    'casos' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => [
                        'type' => 'object',
                        'properties' => [
                            'numero' => self::texto('CT-01 (evita duplicar)'),
                            'titulo' => self::texto('Cenário (máx. 200)'),
                            'pre_condicoes' => self::texto('Estado necessário'),
                            'passos' => self::texto('Passos numerados, um por linha'),
                            'resultado_esperado' => self::texto('Resultado verificável'),
                            'prioridade' => self::opcoes(self::valores(Prioridade::class), 'Ordem de execução. Padrão: media'),
                            'tipo_teste' => self::opcoes(self::valores(TipoTeste::class), 'Padrão: funcional'),
                            'tecnica' => self::opcoes(self::valores(TecnicaTeste::class), 'Técnica de design de teste'),
                            'risco_probabilidade' => self::inteiro('1 a 3'),
                            'risco_impacto' => self::inteiro('1 a 3'),
                            'evidencia_obrigatoria' => ['type' => 'boolean', 'description' => 'Padrão: true se o risco for alto/crítico'],
                            'criterios' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Critérios cobertos, ex.: ["CA-01"]'],
                        ],
                        'required' => ['titulo', 'passos', 'resultado_esperado'],
                    ]],
                ],
                ['caso', 'criterios_aceite', 'casos'], RegistrarCasosFlowRequest::regras(), false,
                fn (array $a) => app(RegistrarCasosDoCasoFlow::class)->executar($a)),

            $this->nova('avaliar_criterios_caso_flow', 'Avaliar critérios de aceite de um caso do Flow',
                'Marca critérios de aceite de um caso do Flow como atendido/não atendido, com evidência (resultado observado ou link do relatório).',
                [
                    'caso' => self::inteiro('Número do caso no Flow'), 'versao' => self::texto('Versão da release (desambigua)'),
                    'avaliacoes' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'object', 'properties' => [
                        'codigo' => self::texto('CA-01'), 'atendido' => ['type' => 'boolean'], 'evidencia' => self::texto('Evidência objetiva'),
                    ], 'required' => ['codigo', 'atendido']]],
                    'avaliado_por' => self::texto('Padrão: Claude (MCP)'),
                ],
                ['caso', 'avaliacoes'], ['caso' => ['required', 'integer', 'min:1'], 'versao' => ['nullable', 'string', 'max:50']] + AvaliarCriteriosRequest::regras(), false,
                fn (array $a) => app(AvaliarCriteriosCasoFlow::class)->executarPorNumero($a['caso'], $a['versao'] ?? null, $a['avaliacoes'], $a['avaliado_por'] ?? null)),

            $this->nova('alterar_status_caso_flow', 'Alterar status de QA de um caso do Flow',
                'Muda o status de QA do caso NO PLANO DE TESTE (não altera o Flow) e coloca na outbox "pendente no Flow" a alteração a aplicar, com a anotação pronta para copiar '
                . '(mapa padrão: aprovado -> Concluido, reprovado -> Retorno, bloqueado -> Requisito Incompleto). O SoftFlow ainda não tem ferramenta de escrita: um humano aplica no Flow e confirma com marcar_sincronizacao_flow.',
                [
                    'caso' => self::inteiro('Número do caso no Flow'), 'versao' => self::texto('Versão da release (desambigua)'),
                    'status_qa' => self::opcoes(['em_teste', 'aprovado', 'reprovado', 'bloqueado'], 'Novo status de QA'),
                    'comentario' => self::texto('Comentário que entra na anotação'), 'por' => self::texto('Quem avaliou'),
                ],
                ['caso', 'status_qa'], ['caso' => ['required', 'integer', 'min:1'], 'versao' => ['nullable', 'string', 'max:50']] + AlterarStatusCasoFlowRequest::regras(), false,
                fn (array $a) => app(AlterarStatusCasoFlow::class)->executarPorNumero($a['caso'], $a['versao'] ?? null, $a['status_qa'], $a['comentario'] ?? null, $a['por'] ?? 'Claude (MCP)')),

            $this->nova('listar_sincronizacoes_flow', 'Listar sincronizações pendentes com o Flow',
                'Outbox de alterações de status/anotações a aplicar no Flow: anotação pronta, status de destino (nome e id) e link do caso. Padrão: pendentes.',
                ['situacao' => self::opcoes(['pendente', 'erro', 'sincronizado', 'manual', 'descartado'], 'Padrão: pendente'), 'caso' => self::inteiro('Número do caso no Flow')],
                [], ['situacao' => ['nullable', 'in:pendente,erro,sincronizado,manual,descartado'], 'caso' => ['nullable', 'integer']], true,
                fn (array $a) => array_map(fn ($s) => $s->toArray(), app(SincronizacaoFlowRepositoryInterface::class)->listar($a['situacao'] ?? 'pendente', null, $a['caso'] ?? null))),

            $this->nova('marcar_sincronizacao_flow', 'Marcar sincronização com o Flow',
                'Confirma que a alteração foi aplicada no Flow (sincronizado/manual), registra erro ou descarta. Ao aplicar, o status_flow do caso passa a ser o de destino. '
                . 'Só marque como sincronizado depois que um humano aplicou no Flow.',
                ['id' => self::inteiro('ID da sincronização'), 'resultado' => self::opcoes(['sincronizado', 'manual', 'erro', 'descartado'], 'Resultado'),
                    'detalhe' => self::texto('Detalhe/erro'), 'por' => self::texto('ia | humano. Padrão: ia')],
                ['id', 'resultado'], ['id' => ['required', 'integer'], 'resultado' => ['required', 'in:sincronizado,manual,erro,descartado'], 'detalhe' => ['nullable', 'string', 'max:2000'], 'por' => ['nullable', 'string', 'max:100']], false,
                fn (array $a) => app(MarcarSincronizacaoFlow::class)->executar($a['id'], $a['resultado'], $a['por'] ?? 'ia', $a['detalhe'] ?? null)),

            $this->nova('listar_repositorios_codigo', 'Listar repositórios de código',
                'Repositórios git do SoftcomShop disponíveis (somente leitura): alias, branch atual e último commit. Se o repositório local estiver desatualizado, peça um git fetch no host.',
                [], [], [], true,
                fn () => app(ConsultarCodigo::class)->repositorios()),

            $this->nova('buscar_codigo', 'Buscar no código (git grep)',
                'Busca um termo no código versionado (HEAD) de um ou de todos os repositórios. Arquivos sensíveis (clientes, .env, certificados, storage, chaves) são bloqueados e segredos mascarados. Prefira informar o repositório.',
                [
                    'termo' => self::texto('Texto ou regex (2 a 200 caracteres)'), 'repositorio' => self::opcoes($this->aliasesRepositorios(), 'Padrão: todos (mais lento)'),
                    'caminho' => self::texto('Prefixo de caminho, ex.: pdv-laravel/src'), 'regex' => ['type' => 'boolean', 'description' => 'Padrão: false (texto literal)'],
                    'ignorar_caixa' => ['type' => 'boolean', 'description' => 'Padrão: true'], 'limite' => self::inteiro('1 a 200 (padrão 50)'),
                ],
                ['termo'], ['termo' => ['required', 'string', 'min:2', 'max:200'], 'repositorio' => ['nullable', 'string', 'max:60'], 'caminho' => ['nullable', 'string', 'max:300'],
                    'regex' => ['nullable', 'boolean'], 'ignorar_caixa' => ['nullable', 'boolean'], 'limite' => ['nullable', 'integer', 'between:1,200']], true,
                fn (array $a) => app(ConsultarCodigo::class)->buscar($a['termo'], $a['repositorio'] ?? null, $a['caminho'] ?? null, (bool) ($a['regex'] ?? false), (bool) ($a['ignorar_caixa'] ?? true), (int) ($a['limite'] ?? 50))),

            $this->nova('ler_arquivo_codigo', 'Ler arquivo de código',
                'Devolve um trecho numerado de um arquivo (até 400 linhas). Sem ref lê a árvore de trabalho; com ref (sha/branch) lê aquela versão.',
                [
                    'repositorio' => self::opcoes($this->aliasesRepositorios(), 'Repositório'), 'caminho' => self::texto('Caminho relativo à raiz do repositório'),
                    'linha_inicio' => self::inteiro('Padrão: 1'), 'linha_fim' => self::inteiro('Máx. 400 linhas após o início'), 'ref' => self::texto('Sha ou branch (opcional)'),
                ],
                ['repositorio', 'caminho'], ['repositorio' => ['required', 'string', 'max:60'], 'caminho' => ['required', 'string', 'max:500'], 'linha_inicio' => ['nullable', 'integer', 'min:1'],
                    'linha_fim' => ['nullable', 'integer', 'min:1'], 'ref' => ['nullable', 'string', 'max:120']], true,
                fn (array $a) => app(ConsultarCodigo::class)->arquivo($a['repositorio'], $a['caminho'], $a['ref'] ?? null, (int) ($a['linha_inicio'] ?? 1), isset($a['linha_fim']) ? (int) $a['linha_fim'] : null)),

            $this->nova('listar_arquivos_codigo', 'Listar arquivos de código',
                'Lista arquivos versionados (git ls-files) de um repositório, opcionalmente sob um caminho e filtrados por padrão (glob).',
                ['repositorio' => self::opcoes($this->aliasesRepositorios(), 'Repositório'), 'caminho' => self::texto('Prefixo de caminho'), 'padrao' => self::texto('Glob, ex.: *Danfe*.php'), 'limite' => self::inteiro('Padrão 200')],
                ['repositorio'], ['repositorio' => ['required', 'string', 'max:60'], 'caminho' => ['nullable', 'string', 'max:300'], 'padrao' => ['nullable', 'string', 'max:120'], 'limite' => ['nullable', 'integer', 'between:1,1000']], true,
                fn (array $a) => app(ConsultarCodigo::class)->arquivos($a['repositorio'], $a['caminho'] ?? null, $a['padrao'] ?? null, (int) ($a['limite'] ?? 200))),

            $this->nova('git_log_codigo', 'Histórico de commits',
                'Commits de um ou de todos os repositórios. Com caso, filtra os commits cuja mensagem começa pelo número do caso do Flow.',
                [
                    'repositorio' => self::opcoes($this->aliasesRepositorios(), 'Padrão: todos'), 'caso' => self::inteiro('Número do caso no Flow'), 'caminho' => self::texto('Só commits que tocam este caminho'),
                    'desde' => self::texto('AAAA-MM-DD'), 'ref' => self::texto('Sha ou branch (padrão: todas as refs)'), 'limite' => self::inteiro('Padrão 30'),
                ],
                [], ['repositorio' => ['nullable', 'string', 'max:60'], 'caso' => ['nullable', 'integer', 'min:1'], 'caminho' => ['nullable', 'string', 'max:300'],
                    'desde' => ['nullable', 'date_format:Y-m-d'], 'ref' => ['nullable', 'string', 'max:120'], 'limite' => ['nullable', 'integer', 'between:1,200']], true,
                fn (array $a) => app(ConsultarCodigo::class)->log($a['repositorio'] ?? null, $a['caso'] ?? null, $a['caminho'] ?? null, $a['desde'] ?? null, (int) ($a['limite'] ?? 30), $a['ref'] ?? null)),

            $this->nova('git_show_codigo', 'Mostrar commit',
                'Estatística, arquivos e diff (truncado) de um commit; opcionalmente de um só arquivo. Arquivos sensíveis são omitidos e segredos mascarados.',
                ['repositorio' => self::opcoes($this->aliasesRepositorios(), 'Repositório'), 'sha' => self::texto('Sha do commit'), 'caminho' => self::texto('Só este arquivo'), 'max_linhas' => self::inteiro('Máx. 600 linhas de diff')],
                ['repositorio', 'sha'], ['repositorio' => ['required', 'string', 'max:60'], 'sha' => ['required', 'string', 'max:120'], 'caminho' => ['nullable', 'string', 'max:500'], 'max_linhas' => ['nullable', 'integer', 'between:10,600']], true,
                fn (array $a) => app(ConsultarCodigo::class)->commit($a['repositorio'], $a['sha'], $a['caminho'] ?? null, (int) ($a['max_linhas'] ?? 600))),

            $this->nova('registrar_consulta_codigo', 'Registrar consulta de código',
                'Grava "o que foi dito sobre o código": a pergunta, a conclusão (markdown) e as referências (repositório, caminho, linhas, ref). Aparece na aba Código do plano da release.',
                [
                    'pergunta' => self::texto('O que se quis saber'), 'conclusao' => self::texto('O que foi concluído (markdown), sem dados sensíveis'),
                    'caso' => self::inteiro('Número do caso no Flow'), 'versao' => self::texto('Versão da release (desambigua)'), 'plano_id' => self::inteiro('Plano (se não houver caso)'), 'caso_teste_id' => self::inteiro('Caso de teste relacionado'),
                    'referencias' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'repositorio' => self::texto('Alias'), 'caminho' => self::texto('Caminho'), 'linha_inicio' => self::inteiro('Linha inicial'), 'linha_fim' => self::inteiro('Linha final'),
                        'ref' => self::texto('Sha/branch lido'), 'trecho' => self::texto('Trecho (máx. 4000 caracteres)'),
                    ], 'required' => ['repositorio', 'caminho']]],
                    'tags' => ['type' => 'array', 'items' => ['type' => 'string']], 'confianca' => self::opcoes(['alta', 'media', 'baixa'], 'Confiança na conclusão'), 'autor' => self::texto('Padrão: Claude (MCP)'),
                ],
                ['pergunta', 'conclusao'], RegistrarConsultaCodigoRequest::regras(), false,
                fn (array $a) => app(RegistrarConsultaCodigo::class)->executar($a + ['autor_tipo' => 'ia', 'autor' => 'Claude (MCP)'])),

            $this->nova('listar_consultas_codigo', 'Listar consultas de código',
                'Consultas de código registradas (pergunta, conclusão, referências), por caso do Flow ou plano, com busca textual.',
                ['caso' => self::inteiro('Número do caso no Flow'), 'plano_id' => self::inteiro('ID do plano'), 'busca' => self::texto('Texto na pergunta/conclusão')],
                [], ['caso' => ['nullable', 'integer'], 'plano_id' => ['nullable', 'integer'], 'busca' => ['nullable', 'string', 'max:200']], true,
                fn (array $a) => app(ListarConsultasCodigo::class)->executar($a['caso'] ?? null, $a['plano_id'] ?? null, $a['busca'] ?? null)),
        ];

        $mapa = [];
        foreach ($lista as $f) {
            $mapa[$f->nome] = $f;
        }

        return $mapa;
    }

    // ------------------------------------------------------------------ prompts (viram atalhos "/" no Claude)

    public function prompts(): array
    {
        return [
            ['name' => 'casos_da_regra', 'title' => 'Escrever casos de teste de uma regra',
                'description' => 'Lê a regra de negócio e propõe casos de teste cobrindo caminho feliz, validações e exceções.',
                'arguments' => [['name' => 'regra_id', 'description' => 'ID da regra de negócio', 'required' => true]]],
            ['name' => 'analisar_falhas', 'title' => 'Analisar falhas de um plano',
                'description' => 'Resume as falhas e bloqueios de um plano, agrupa por causa provável e sugere próximos passos.',
                'arguments' => [['name' => 'plano_id', 'description' => 'ID do plano de teste', 'required' => true]]],
            ['name' => 'gerar_backlog', 'title' => 'Gerar product backlog',
                'description' => 'Monta o product backlog de um módulo a partir das regras aprovadas e dos documentos do cofre.',
                'arguments' => [
                    ['name' => 'modulo', 'description' => 'Tag do módulo', 'required' => true],
                    ['name' => 'orientacoes', 'description' => 'Objetivo, MVP, restrições', 'required' => false],
                ]],
            ['name' => 'validar_correcao', 'title' => 'Validar correção de um ticket',
                'description' => 'Roteiro para validar uma correção: ler o ticket e o conhecimento, definir critérios de aceite, escrever casos, registrar o plano, executar e avaliar.',
                'arguments' => [['name' => 'ticket', 'description' => 'Número do ticket (ex.: #103073)', 'required' => true]]],
            ['name' => 'analisar_report', 'title' => 'Analisar report de um ticket',
                'description' => 'Analisa o report (sem alterar nada) e, só se eu pedir ou o bug for confirmado, registra o plano de triagem com critérios de aceite.',
                'arguments' => [['name' => 'ticket', 'description' => 'Número do ticket (ex.: #103073)', 'required' => true]]],
            ['name' => 'planejar_release', 'title' => 'Planejar a release/hotfix de uma versão',
                'description' => 'Lê no SoftFlow os casos Aguardando Teste da versão, importa a release, analisa commits (git local + Brainiac + código) e registra critérios e casos de teste de cada caso.',
                'arguments' => [
                    ['name' => 'versao', 'description' => 'Versão do Flow (ex.: 3.07.02)', 'required' => true],
                    ['name' => 'produto', 'description' => 'Produto (padrão SOFTCOMSHOP)', 'required' => false],
                ]],
            ['name' => 'fechar_release', 'title' => 'Fechar a release/hotfix de uma versão',
                'description' => 'Resume o resultado da release, aplica o status de QA dos casos avaliados e lista as anotações prontas para aplicar no Flow.',
                'arguments' => [['name' => 'versao', 'description' => 'Versão do Flow (ex.: 3.07.02)', 'required' => true]]],
        ];
    }

    public function montarPrompt(string $nome, array $args): ?array
    {
        $texto = match ($nome) {
            'casos_da_regra' => <<<TXT
                Use obter_regra com regra_id={$this->arg($args, 'regra_id')} e leia o texto, os marcadores e os casos já extraídos.
                Proponha casos de teste que cubram: caminho feliz, cada regra (RN), cada critério de aceite, exceções e valores-limite.
                Para cada caso informe título, pré-condições, passos numerados, resultado esperado verificável e prioridade (baixa|media|alta|critica).
                Aponte as dúvidas em aberto que impedem testar algo.
                Mostre a lista e, só depois que eu confirmar, crie os casos com adicionar_casos (ou gerar_plano_da_regra se a regra já tiver os blocos ::: caso).
                TXT,
            'analisar_falhas' => <<<TXT
                Use obter_plano com plano_id={$this->arg($args, 'plano_id')}. Para cada caso com resultado falhou ou bloqueado, use listar_execucoes e leia as observações.
                Entregue: (1) resumo do plano em números; (2) falhas agrupadas por causa provável, com prioridade e módulo;
                (3) bloqueios e o que os destrava; (4) casos de regressão recomendados após a correção; (5) se o plano pode ser concluído.
                Não altere nada no sistema sem eu pedir.
                TXT,
            'gerar_backlog' => <<<TXT
                Monte o product backlog do módulo {$this->arg($args, 'modulo')}.
                Orientações: {$this->arg($args, 'orientacoes', '(pergunte-me se faltarem)')}
                1. Use listar_regras (modulo={$this->arg($args, 'modulo')}) e obter_regra nas aprovadas; use buscar_documentos e ler_documento para normas relevantes.
                2. Gere épicos (EP-01...) > histórias (US-01... "Como / Quero / Para", INVEST) > 2 a 6 critérios de aceite em Gherkin,
                   prioridade MoSCoW e story points (1, 2, 3, 5, 8, 13). Registre dúvidas e riscos em observações.
                3. Mostre o backlog e, após minha confirmação, salve com salvar_backlog.
                TXT,
            'validar_correcao' => <<<TXT
                Valide a correção do ticket {$this->arg($args, 'ticket')}.
                1. Leia o ticket (ferramentas de tickets que você tiver, ex.: SoftFlow/Painel Report/Flow) e o conhecimento da empresa no Brainiac (vault de engenharia), com as ferramentas que estiverem disponíveis.
                2. Analise a causa do problema e o que a correção alterou.
                3. Defina critérios de aceite OBSERVÁVEIS e verificáveis (cada um deve poder ser marcado como atendido ou não atendido).
                4. Escreva casos de teste: positivos, negativos e de regressão, cada um ligado aos critérios que cobre (campo criterios, ex.: ["CA-01"]).
                5. Chame registrar_validacao_correcao (ticket={$this->arg($args, 'ticket')}, etapa=correcao). É idempotente por ticket: pode ser chamada de novo para ajustar.
                6. Depois de executar os testes, registre cada resultado com registrar_execucao e avalie os critérios com avaliar_criterios_correcao (evidência = resultado observado ou link do relatório).
                7. Informe o veredito (Aprovado no escopo testado | Reprovado | Inconclusivo), o resumo dos critérios e o link do plano.
                Nunca envie tokens, senhas nem dados pessoais de clientes ao Plano de Teste.
                TXT,
            'analisar_report' => <<<TXT
                Analise o report do ticket {$this->arg($args, 'ticket')}.
                1. Leia o ticket e o conhecimento relacionado (Brainiac), reproduza/avalie o problema conforme seu processo e conclua se o bug está confirmado.
                2. Apenas analise e me apresente o parecer. NÃO grave nada no Plano de Teste por conta própria.
                3. Se eu pedir (ou se o bug for confirmado e o seu processo mandar registrar), chame registrar_validacao_correcao com etapa=report, o parecer de triagem
                   (ex.: "Bug confirmado para correção"), critérios de aceite observáveis da futura correção (pendentes) e casos de reteste.
                Nunca envie tokens, senhas nem dados pessoais de clientes ao Plano de Teste.
                TXT,
            'planejar_release' => <<<TXT
                Planeje a release/hotfix da versão {$this->arg($args, 'versao')} do produto {$this->arg($args, 'produto', 'SOFTCOMSHOP')}.
                1. No SoftFlow: softflow_buscar_opcoes(tipo=produto, busca=softcomshop) para o id do produto (92). Depois softflow_buscar_opcoes(tipo=versao, produto_id=92) para confirmar a versão e o id.
                   Classifique: X.YY.00 = release; X.YY.NN com NN > 0 = hotfix; outra (BUG, MELHORIA...) = outro.
                2. softflow_buscar_casos(produto_id=92, versao="{$this->arg($args, 'versao')}", status=["Aguardando Teste"]), paginando por cursor até o fim.
                   Extraia de cada linha: número, resumo, versão, status, dev, data de abertura e url.
                3. Chame importar_casos_flow com a lista (idempotente; em lotes de até 200 casos).
                4. Para cada caso:
                   a) softflow_consultar_caso(registro, secoes=[descricao, anotacoes, relacoes]);
                   b) brainiac_search({query:"caso <numero>", vault:"engenharia", product:"softcomshop"}) e brainiac_read da nota casos/<numero>.md e do schema.md do módulo (se houver migration), anotando document_id, path e revision_id;
                   c) analisar_commit_local(caso=<numero>); se não achar, use o sha citado no Brainiac ou nas anotações e chame com sha e repositorio;
                   d) investigue o código com buscar_codigo, ler_arquivo_codigo e git_show_codigo e registre o que concluiu com registrar_consulta_codigo (pergunta, conclusão, referências com linhas);
                   e) registrar_analise_commit, com o resumo do Brainiac, as regras críticas alteradas e os critérios sugeridos;
                   f) registrar_casos_flow, com critérios de aceite observáveis e casos positivos, negativos e de regressão. Tipo migracao_dados é obrigatório se houver migration;
                      risco (probabilidade x impacto de 1 a 3) coerente com a análise; evidencia_obrigatoria=true para risco alto ou crítico.
                5. obter_release(versao) e um resumo: casos sem commit, casos com migration ou regra crítica, risco e cobertura.
                Restrições: não altere status no Flow (não há ferramenta; alterar_status_caso_flow só muda o status no Plano de Teste e cria a pendência no Flow);
                nunca envie dados de clientes, tokens ou senhas; cite documento e revisão do Brainiac; o Plano de Teste não fala com o Flow nem com o Brainiac, quem leva os dados é você.
                TXT,
            'fechar_release' => <<<TXT
                Feche a release/hotfix da versão {$this->arg($args, 'versao')}.
                1. Leia obter_release(versao={$this->arg($args, 'versao')}): métricas, go/no-go sugerido, casos do Flow com veredito e pendências.
                2. Para cada caso do Flow já avaliado (critérios avaliados e casos de teste executados), use alterar_status_caso_flow (aprovado, reprovado ou bloqueado) com um comentário objetivo.
                3. Liste listar_sincronizacoes_flow e apresente as anotações prontas para o humano aplicar no Flow (o SoftFlow não tem ferramenta de escrita).
                4. Peça confirmação antes de marcar_sincronizacao_flow; marque como sincronizado só depois que o humano disser que aplicou no Flow.
                5. A decisão de go/no-go é humana: apresente a sugestão e os motivos, sem registrá-la por conta própria.
                TXT,
            default => null,
        };

        if ($texto === null) {
            return null;
        }

        $descricao = collect($this->prompts())->firstWhere('name', $nome)['description'];

        return ['description' => $descricao, 'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => trim($texto)]]]];
    }

    private function arg(array $args, string $nome, string $padrao = ''): string
    {
        return trim((string) ($args[$nome] ?? '')) ?: $padrao;
    }
}
