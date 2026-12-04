<?php

namespace Src\Domain\PlanoTeste\ValueObjects;

use DateTimeImmutable;
use Src\Domain\PlanoTeste\Enums\StatusCriterio;
use Src\Domain\Shared\Exceptions\DomainException;

/**
 * Lista imutável de critérios de aceite (CA-01...), compartilhada por planos de correção e casos do Flow.
 * Cada operação devolve uma nova instância.
 *
 * Formato de cada item: {codigo, descricao, status, evidencia, avaliado_em, avaliado_por}.
 */
final class CriteriosAceite
{
    /** @param array<int, array{codigo: string, descricao: string, status: string, evidencia: ?string, avaliado_em: ?string, avaliado_por: ?string}> $itens */
    private function __construct(private readonly array $itens)
    {
    }

    public static function vazio(): self
    {
        return new self([]);
    }

    public static function deArray(array $itens): self
    {
        return new self(array_values($itens));
    }

    /**
     * Mescla critérios. Cada item é uma descrição (string) ou ['codigo' => ?, 'descricao' => ...].
     * Com código, atualiza o critério de mesmo código; sem código, reaproveita o de descrição igual ou cria o próximo CA-NN.
     * Status e evidência já avaliados são preservados; critérios que não vieram na lista não são removidos.
     *
     * @param array<int, string|array{codigo?: ?string, descricao?: ?string}> $novos
     */
    public function mesclar(array $novos): self
    {
        $itens = $this->itens;

        foreach ($novos as $item) {
            $codigo = is_array($item) ? self::normalizarCodigo($item['codigo'] ?? null) : null;
            $descricao = trim((string) (is_array($item) ? ($item['descricao'] ?? '') : $item));
            if ($descricao === '') {
                throw new DomainException('Todo critério de aceite precisa de uma descrição.');
            }

            $indice = $codigo !== null ? self::indiceDoCodigo($itens, $codigo) : self::indicePorDescricao($itens, $descricao);

            if ($indice !== null) {
                $itens[$indice]['descricao'] = $descricao;
                continue;
            }

            $itens[] = [
                'codigo' => $codigo ?? self::proximoCodigo($itens),
                'descricao' => $descricao,
                'status' => StatusCriterio::PENDENTE->value,
                'evidencia' => null,
                'avaliado_em' => null,
                'avaliado_por' => null,
            ];
        }

        return new self($itens);
    }

    public function avaliar(string $codigo, bool $atendido, ?string $evidencia = null, ?string $avaliadoPor = null, ?DateTimeImmutable $em = null): self
    {
        $itens = $this->itens;
        $indice = self::indiceDoCodigo($itens, self::normalizarCodigo($codigo) ?? '')
            ?? throw new DomainException(sprintf(
                'Critério "%s" não existe aqui. Códigos disponíveis: %s.',
                $codigo, implode(', ', $this->codigos()) ?: 'nenhum',
            ));

        $evidencia = $evidencia !== null && trim($evidencia) !== '' ? trim($evidencia) : null;

        $itens[$indice]['status'] = ($atendido ? StatusCriterio::ATENDIDO : StatusCriterio::NAO_ATENDIDO)->value;
        $itens[$indice]['evidencia'] = $evidencia;
        $itens[$indice]['avaliado_em'] = ($em ?? new DateTimeImmutable())->format(DATE_ATOM);
        $itens[$indice]['avaliado_por'] = $avaliadoPor !== null && trim($avaliadoPor) !== '' ? trim($avaliadoPor) : null;

        return new self($itens);
    }

    public function possui(string $codigo): bool
    {
        return self::indiceDoCodigo($this->itens, self::normalizarCodigo($codigo) ?? '') !== null;
    }

    /** @return string[] */
    public function codigos(): array
    {
        return array_column($this->itens, 'codigo');
    }

    /** @return array{criterios_total: int, atendidos: int, nao_atendidos: int, pendentes: int} */
    public function resumo(): array
    {
        $conta = fn (StatusCriterio $s) => count(array_filter($this->itens, fn ($c) => $c['status'] === $s->value));

        return [
            'criterios_total' => count($this->itens),
            'atendidos' => $conta(StatusCriterio::ATENDIDO),
            'nao_atendidos' => $conta(StatusCriterio::NAO_ATENDIDO),
            'pendentes' => $conta(StatusCriterio::PENDENTE),
        ];
    }

    public function vazia(): bool
    {
        return $this->itens === [];
    }

    /** @return array<int, array<string, mixed>> */
    public function toArray(): array
    {
        return $this->itens;
    }

    /** "ca-1", "CA01", " CA-01 " -> "CA-01"; outros códigos só são aparados e postos em maiúsculas. */
    public static function normalizarCodigo(?string $codigo): ?string
    {
        $codigo = $codigo !== null ? mb_strtoupper(trim($codigo)) : '';
        if ($codigo === '') {
            return null;
        }

        return preg_match('/^CA-?(\d+)$/', $codigo, $m) ? sprintf('CA-%02d', (int) $m[1]) : $codigo;
    }

    private static function indiceDoCodigo(array $itens, string $codigo): ?int
    {
        foreach ($itens as $i => $c) {
            if ($c['codigo'] === $codigo) {
                return $i;
            }
        }

        return null;
    }

    private static function indicePorDescricao(array $itens, string $descricao): ?int
    {
        foreach ($itens as $i => $c) {
            if (mb_strtolower(trim($c['descricao'])) === mb_strtolower($descricao)) {
                return $i;
            }
        }

        return null;
    }

    private static function proximoCodigo(array $itens): string
    {
        $maior = 0;
        foreach ($itens as $c) {
            if (preg_match('/^CA-(\d+)$/', $c['codigo'], $m)) {
                $maior = max($maior, (int) $m[1]);
            }
        }

        return sprintf('CA-%02d', $maior + 1);
    }
}
