<?php

namespace Src\Interfaces\Mcp;

use Illuminate\Validation\Rule;
use Src\Application\Backlog\UseCases\GerenciarBacklog;
use Src\Application\CasoTeste\DTOs\CasoTesteDados;
use Src\Application\CasoTeste\UseCases\AdicionarCasoTeste;
use Src\Application\CasoTeste\UseCases\AtualizarCasoTeste;
use Src\Application\Cofre\UseCases\GerenciarCofre;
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
                'Registra o resultado da execução de um caso. "falhou" e "bloqueado" exigem observação.',
                [
                    'caso_id' => self::inteiro('ID do caso'),
                    'resultado' => self::opcoes(self::valores(ResultadoExecucao::class), 'Resultado'),
                    'observacao' => self::texto('Resultado obtido / motivo (obrigatório se falhou ou bloqueado)'),
                    'executado_por' => self::texto('Quem executou'),
                ], ['caso_id', 'resultado'],
                ['caso_id' => ['required', 'integer'], 'resultado' => ['required', Rule::enum(ResultadoExecucao::class)],
                    'observacao' => ['nullable', 'string'], 'executado_por' => ['nullable', 'string', 'max:100']],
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
