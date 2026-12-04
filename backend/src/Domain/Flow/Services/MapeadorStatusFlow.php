<?php

namespace Src\Domain\Flow\Services;

use Src\Domain\Flow\Enums\StatusQaCaso;

/** Converte o status de QA local no status de destino do Flow (nome e id), conforme o mapa configurado. */
final class MapeadorStatusFlow
{
    /**
     * @param array<string, ?string> $mapaStatusQa  status_qa => nome do status no Flow (null = não muda, só anota)
     * @param array<string, int> $statusFlow  nome => id no Flow
     */
    public function __construct(private readonly array $mapaStatusQa, private readonly array $statusFlow)
    {
    }

    public static function dasConfiguracoes(): self
    {
        return new self((array) config('flow.mapa_status_qa', []), (array) config('flow.status', []));
    }

    /** @return array{nome: string, id: ?int}|null */
    public function destino(StatusQaCaso $status): ?array
    {
        $nome = $this->mapaStatusQa[$status->value] ?? null;
        if ($nome === null || trim((string) $nome) === '') {
            return null;
        }
        $nome = trim((string) $nome);
        foreach ($this->statusFlow as $n => $id) {
            if (mb_strtolower($n) === mb_strtolower($nome)) {
                return ['nome' => $n, 'id' => (int) $id];
            }
        }

        return ['nome' => $nome, 'id' => null];
    }

    /** @return array{nome: string, id: int}|null por nome (case-insensitive) */
    public function idPorNome(string $nome): ?int
    {
        foreach ($this->statusFlow as $n => $id) {
            if (mb_strtolower($n) === mb_strtolower(trim($nome))) {
                return (int) $id;
            }
        }

        return null;
    }
}
