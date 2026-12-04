<?php

namespace Src\Application\Flow\Ports;

use Src\Domain\Flow\Entities\SincronizacaoFlow;

/** Escreve status/anotação no Flow. Hoje só existe a implementação manual (o SoftFlow não expõe ferramenta de escrita). */
interface FlowStatusWriterInterface
{
    public const MENSAGEM_MANUAL = 'O SoftFlow ainda não expõe ferramenta de alteração de status; aplique manualmente e marque como sincronizado.';

    public function suportaEscrita(): bool;

    /** @throws \RuntimeException quando não for possível aplicar */
    public function aplicar(SincronizacaoFlow $sincronizacao): void;
}
