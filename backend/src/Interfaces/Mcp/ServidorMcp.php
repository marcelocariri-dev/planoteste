<?php

namespace Src\Interfaces\Mcp;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/**
 * Servidor MCP (JSON-RPC 2.0) do sistema Plano de Teste.
 * Recebe uma mensagem e devolve a resposta (ou null para notificações).
 */
final class ServidorMcp
{
    public const VERSOES_PROTOCOLO = ['2025-06-18', '2025-03-26', '2024-11-05'];

    private const INSTRUCOES = <<<'TXT'
Sistema "Plano de Teste" da equipe de QA/Produto. Conceitos:
- Módulo: departamento do sistema testado, identificado por uma TAG (ex.: PDV, FISCAL). Use listar_modulos.
- Plano de teste: conjunto de casos de uma versão (rascunho -> em_execucao -> concluido). Plano concluído não aceita alterações.
- Caso de teste: título, pré-condições, passos (um por linha), resultado esperado, prioridade (baixa|media|alta|critica) e módulo.
- Execução: resultado passou|falhou|bloqueado; falhou/bloqueado exigem observação. O resultado atual do caso é o da última execução.
- Regra de negócio: documento markdown validado por PM e PO, com data de entrega. Trechos marcados com blocos
  "::: caso #CT-01 [prioridade] Título ... :::" viram casos de teste numerados (também existem regra, criterio, excecao, duvida,
  que podem ficar dentro de um caso; e xml/json, blocos de código com o conteúdo literal).
- Cofre: documentos e normas técnicas por módulo/categoria (ler_documento devolve o texto de .txt/.md/.docx).
- Product backlog: épicos > histórias (como_um/quero/para) > critérios de aceite em Gherkin, prioridade MoSCoW, story points.
- Validação de correção: a IA de análise (que lê o ticket no SoftFlow/Flow e o conhecimento no Brainiac) grava aqui o plano de uma correção com
  registrar_validacao_correcao (idempotente por ticket; etapa report = triagem, correcao = homologação), com critérios de aceite (CA-01...) e casos ligados a eles.
  Depois de executar, use registrar_execucao e avaliar_criterios_correcao; obter_correcao devolve critérios, casos e o veredito
  (Aprovado no escopo testado | Reprovado | Inconclusivo). Prompts: analisar_report e validar_correcao. Nunca envie tokens, senhas ou dados pessoais de clientes.
- Releases e hotfixes do Flow: o Plano de Teste NÃO fala com o Flow nem com o Brainiac; a IA (que tem SoftFlow e Brainiac) leva os dados. Prompts: planejar_release e fechar_release.
  importar_casos_flow (casos "Aguardando Teste" lidos no SoftFlow; idempotente; versão X.YY.00 = release, NN>0 = hotfix) cria a release e o plano de teste dela com parâmetros de QA.
  Para cada caso do Flow: analisar_commit_local (git local, somente leitura) -> registrar_analise_commit (fatos do git prevalecem; você complementa com o Brainiac: document_id e revision_id)
  -> registrar_casos_flow (critérios CA-xx + casos com tipo/técnica/risco). obter_release devolve métricas e go/no-go sugerido (a decisão final é humana).
  alterar_status_caso_flow muda o status de QA no plano e cria a pendência "no Flow" com a anotação pronta (aprovado->Concluido, reprovado->Retorno, bloqueado->Requisito Incompleto);
  não há ferramenta de escrita no SoftFlow: um humano aplica e confirma com marcar_sincronizacao_flow.
- Código do SoftcomShop (somente leitura): listar_repositorios_codigo, buscar_codigo, ler_arquivo_codigo, listar_arquivos_codigo, git_log_codigo, git_show_codigo; registre o que concluiu com registrar_consulta_codigo.
  Arquivos sensíveis (clientes, .env, certificados, storage, chaves) são bloqueados. O repositório local pode estar desatualizado: peça git fetch no host.
Antes de criar algo, consulte o que já existe. Ao escrever casos, use passos numerados e resultados verificáveis.
TXT;

    public function __construct(private readonly RegistroFerramentas $registro)
    {
    }

    public function processar(mixed $mensagem): ?array
    {
        if (! is_array($mensagem) || ($mensagem['jsonrpc'] ?? null) !== '2.0' || ! isset($mensagem['method'])) {
            return $this->erro($mensagem['id'] ?? null, -32600, 'Requisição JSON-RPC inválida.');
        }

        $id = $mensagem['id'] ?? null;
        $ehNotificacao = ! array_key_exists('id', $mensagem);
        $params = (array) ($mensagem['params'] ?? []);

        if ($ehNotificacao) {
            return null; // notifications/initialized, notifications/cancelled...
        }

        return match ($mensagem['method']) {
            'initialize' => $this->ok($id, $this->inicializar($params)),
            'ping' => $this->ok($id, (object) []),
            'tools/list' => $this->ok($id, ['tools' => array_map(fn (Ferramenta $f) => $f->definicao(), $this->registro->todas())]),
            'tools/call' => $this->chamarFerramenta($id, $params),
            'prompts/list' => $this->ok($id, ['prompts' => $this->registro->prompts()]),
            'prompts/get' => $this->obterPrompt($id, $params),
            'resources/list' => $this->ok($id, ['resources' => []]),
            'resources/templates/list' => $this->ok($id, ['resourceTemplates' => []]),
            default => $this->erro($id, -32601, "Método não suportado: {$mensagem['method']}"),
        };
    }

    private function inicializar(array $params): array
    {
        $pedida = (string) ($params['protocolVersion'] ?? '');

        return [
            'protocolVersion' => in_array($pedida, self::VERSOES_PROTOCOLO, true) ? $pedida : self::VERSOES_PROTOCOLO[0],
            'capabilities' => [
                'tools' => ['listChanged' => false],
                'prompts' => ['listChanged' => false],
            ],
            'serverInfo' => ['name' => 'plano-teste', 'title' => 'Plano de Teste', 'version' => '1.0.0'],
            'instructions' => self::INSTRUCOES,
        ];
    }

    private function chamarFerramenta(mixed $id, array $params): array
    {
        $ferramenta = $this->registro->buscar((string) ($params['name'] ?? ''));
        if (! $ferramenta) {
            return $this->erro($id, -32602, 'Ferramenta desconhecida: ' . ($params['name'] ?? ''));
        }

        $argumentos = (array) ($params['arguments'] ?? []);

        // Erros de negócio/validação voltam como resultado com isError, para o modelo poder corrigir e tentar de novo.
        try {
            $dados = Validator::make($argumentos, $ferramenta->regras)->validate();
            $resultado = ($ferramenta->executor)($dados);
        } catch (ValidationException $e) {
            return $this->ok($id, $this->resultadoErro('Argumentos inválidos: ' . implode(' ', $e->validator->errors()->all())));
        } catch (DomainException|EntidadeNaoEncontradaException $e) {
            return $this->ok($id, $this->resultadoErro($e->getMessage()));
        } catch (\Throwable $e) {
            report($e);

            return $this->ok($id, $this->resultadoErro('Erro interno ao executar a ferramenta: ' . $e->getMessage()));
        }

        if (is_string($resultado)) {
            return $this->ok($id, ['content' => [['type' => 'text', 'text' => $resultado]], 'isError' => false]);
        }

        $estruturado = is_array($resultado) && array_is_list($resultado) ? ['itens' => $resultado] : $resultado;

        return $this->ok($id, [
            'content' => [['type' => 'text', 'text' => json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)]],
            'structuredContent' => (object) $estruturado,
            'isError' => false,
        ]);
    }

    private function obterPrompt(mixed $id, array $params): array
    {
        $prompt = $this->registro->montarPrompt((string) ($params['name'] ?? ''), (array) ($params['arguments'] ?? []));

        return $prompt === null
            ? $this->erro($id, -32602, 'Prompt desconhecido: ' . ($params['name'] ?? ''))
            : $this->ok($id, $prompt);
    }

    private function resultadoErro(string $mensagem): array
    {
        return ['content' => [['type' => 'text', 'text' => $mensagem]], 'isError' => true];
    }

    private function ok(mixed $id, array|object $resultado): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultado];
    }

    private function erro(mixed $id, int $codigo, string $mensagem): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $codigo, 'message' => $mensagem]];
    }
}
