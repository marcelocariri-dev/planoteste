<?php

namespace Src\Application\Flow\UseCases;

use Src\Application\Flow\Ports\FlowStatusWriterInterface;
use Src\Domain\Flow\Enums\SituacaoSincronizacao;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\Flow\Repositories\SincronizacaoFlowRepositoryInterface;

/**
 * Tenta aplicar no Flow as sincronizações pendentes/com erro. Sem escrita disponível (writer manual), a linha continua
 * pendente, com a explicação em ultimo_erro e sem contar tentativa.
 */
final class ProcessarSincronizacoesFlow
{
    public function __construct(
        private readonly SincronizacaoFlowRepositoryInterface $sincronizacoes,
        private readonly CasoFlowRepositoryInterface $casos,
        private readonly FlowStatusWriterInterface $writer,
    ) {
    }

    /** @return array{escrita_disponivel: bool, processadas: int, sincronizadas: int, pendentes: int, erros: int, itens: array} */
    public function executar(?int $id = null, ?int $planoId = null): array
    {
        $lista = $id !== null
            ? array_filter([$this->sincronizacoes->buscarPorId($id)])
            : $this->sincronizacoes->listar('abertas', $planoId);
        $lista = array_filter($lista, fn ($s) => in_array($s->situacao(), [SituacaoSincronizacao::PENDENTE, SituacaoSincronizacao::ERRO], true));

        $sincronizadas = $pendentes = $erros = 0;
        $itens = [];
        foreach ($lista as $s) {
            if (! $this->writer->suportaEscrita()) {
                $mensagem = FlowStatusWriterInterface::MENSAGEM_MANUAL;
                if ($s->ultimoErro() !== $mensagem) {
                    $s->registrarPendencia($mensagem);
                    $s = $this->sincronizacoes->salvar($s);
                }
                $pendentes++;
                $itens[] = $s->toArray();
                continue;
            }

            $caso = $this->casos->buscarPorId($s->casoFlowId());
            try {
                $this->writer->aplicar($s);
                $s->marcarSincronizada('adapter');
                $sincronizadas++;
                $caso?->marcarSincronizado($s->statusFlowDestino(), $s->statusFlowDestinoId());
            } catch (\Throwable $e) {
                $s->marcarErro($e->getMessage());
                $erros++;
                $caso?->marcarSincronizacaoComErro();
            }
            $itens[] = $this->sincronizacoes->salvar($s)->toArray();
            $caso && $this->casos->salvar($caso);
        }

        return [
            'escrita_disponivel' => $this->writer->suportaEscrita(),
            'processadas' => count($lista),
            'sincronizadas' => $sincronizadas,
            'pendentes' => $pendentes,
            'erros' => $erros,
            'itens' => $itens,
        ];
    }
}
