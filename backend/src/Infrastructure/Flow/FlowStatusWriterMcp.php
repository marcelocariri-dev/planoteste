<?php

namespace Src\Infrastructure\Flow;

use Src\Application\Flow\Ports\FlowStatusWriterInterface;
use Src\Application\IntegracaoMcp\Ports\ClienteMcpInterface;
use Src\Domain\Flow\Entities\SincronizacaoFlow;
use Src\Domain\IntegracaoMcp\Repositories\ConexaoMcpRepositoryInterface;

/**
 * FUTURO: aplica a sincronização chamando uma ferramenta de escrita do SoftFlow via MCP (conexão config('flow.conexao_id')).
 * Só é ativado com FLOW_STATUS_WRITER=mcp e FLOW_TOOL_ALTERAR_STATUS definido; os argumentos da ferramenta dependem de descoberta
 * (hoje o SoftFlow só expõe ferramentas de leitura).
 */
final class FlowStatusWriterMcp implements FlowStatusWriterInterface
{
    public function __construct(
        private readonly ClienteMcpInterface $cliente,
        private readonly ConexaoMcpRepositoryInterface $conexoes,
    ) {
    }

    public function suportaEscrita(): bool
    {
        return (bool) (config("flow.conexao_id") && config("flow.ferramentas.alterar_status"));
    }

    public function aplicar(SincronizacaoFlow $sincronizacao): void
    {
        if (! $this->suportaEscrita()) {
            throw new FlowEscritaIndisponivelException('Escrita no Flow via MCP não configurada (FLOW_CONEXAO_MCP_ID / FLOW_TOOL_ALTERAR_STATUS).');
        }
        $conexao = $this->conexoes->buscarPorId((int) config('flow.conexao_id'))
            ?? throw new FlowEscritaIndisponivelException('Conexão MCP do Flow não encontrada.');

        $resultado = $this->cliente->chamarFerramenta($conexao, (string) config('flow.ferramentas.alterar_status'), [
            'registro' => $sincronizacao->numeroCaso(),
            'status_id' => $sincronizacao->statusFlowDestinoId(),
            'anotacao' => $sincronizacao->anotacao(),
        ]);
        if ($resultado->erro) {
            throw new \RuntimeException('O Flow recusou a alteração: ' . implode(' ', $resultado->textos));
        }
    }
}
