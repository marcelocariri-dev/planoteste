<?php

namespace Src\Application\Flow\UseCases;

use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\Flow\Repositories\SincronizacaoFlowRepositoryInterface;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/**
 * Atualiza a situação de uma linha da outbox: sincronizado/manual (aplicado no Flow), erro ou descartado.
 * Ao aplicar, o status_flow do caso passa a ser o de destino e a pendência do caso é encerrada.
 */
final class MarcarSincronizacaoFlow
{
    public const RESULTADOS = ['sincronizado', 'manual', 'erro', 'descartado'];

    public function __construct(
        private readonly SincronizacaoFlowRepositoryInterface $sincronizacoes,
        private readonly CasoFlowRepositoryInterface $casos,
        private readonly TransactionManagerInterface $transacao,
    ) {
    }

    public function executar(int $id, string $resultado, ?string $por = null, ?string $detalhe = null): array
    {
        if (! in_array($resultado, self::RESULTADOS, true)) {
            throw new DomainException('Resultado inválido. Use: ' . implode(', ', self::RESULTADOS) . '.');
        }
        $s = $this->sincronizacoes->buscarPorId($id) ?? throw EntidadeNaoEncontradaException::para('Sincronização do Flow', $id);
        $por = trim((string) $por) ?: 'humano';

        return $this->transacao->executar(function () use ($s, $resultado, $por, $detalhe) {
            match ($resultado) {
                'sincronizado' => $s->marcarSincronizada($por),
                'manual' => $s->marcarManual($por),
                'erro' => $s->marcarErro(trim((string) $detalhe) ?: 'Erro informado manualmente.'),
                'descartado' => $s->descartar(),
            };
            $s = $this->sincronizacoes->salvar($s);

            $caso = $this->casos->buscarPorId($s->casoFlowId());
            if ($caso !== null) {
                if (in_array($resultado, ['sincronizado', 'manual'], true)) {
                    $caso->marcarSincronizado($s->statusFlowDestino(), $s->statusFlowDestinoId());
                    // ainda há outras linhas em aberto para este caso?
                    if ($this->sincronizacoes->pendentesDoCaso($caso->id()) !== []) {
                        $caso->marcarSincronizacaoPendente();
                    }
                } elseif ($resultado === 'erro') {
                    $caso->marcarSincronizacaoComErro();
                } else { // descartado
                    $abertas = $this->sincronizacoes->pendentesDoCaso($caso->id());
                    $abertas === [] ? $caso->marcarSincronizado() : $caso->marcarSincronizacaoPendente();
                }
                $this->casos->salvar($caso);
            }

            return $s->toArray();
        });
    }
}
