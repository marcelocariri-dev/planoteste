<?php

namespace Src\Infrastructure\Flow;

use Src\Application\Flow\Ports\FlowStatusWriterInterface;
use Src\Domain\Flow\Entities\SincronizacaoFlow;

/** O SoftFlow ainda não tem ferramenta de alteração de status: a sincronização fica pendente para aplicação manual. */
final class FlowStatusWriterManual implements FlowStatusWriterInterface
{
    public function suportaEscrita(): bool
    {
        return false;
    }

    public function aplicar(SincronizacaoFlow $sincronizacao): void
    {
        throw new FlowEscritaIndisponivelException(self::MENSAGEM_MANUAL);
    }
}
