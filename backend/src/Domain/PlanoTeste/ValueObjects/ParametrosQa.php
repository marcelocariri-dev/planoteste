<?php

namespace Src\Domain\PlanoTeste\ValueObjects;

use Src\Domain\Release\Enums\DecisaoGoNoGo;
use Src\Domain\Shared\Exceptions\DomainException;

/**
 * Parâmetros profissionais de QA do plano (ISTQB / IEEE 829): escopo, abordagem, critérios de entrada/saída/suspensão,
 * metas numéricas, janela de teste e a decisão humana de go/no-go. Imutável.
 */
final class ParametrosQa
{
    public const CAMPOS_TEXTO = ['objetivo', 'escopo', 'fora_escopo', 'abordagem', 'criterios_suspensao', 'ambiente'];

    /**
     * @param array<int, array{descricao: string, atendido: ?bool}> $criteriosEntrada
     * @param array<int, array{descricao: string, atendido: ?bool}> $criteriosSaida
     */
    public function __construct(
        public readonly ?string $objetivo = null,
        public readonly ?string $escopo = null,
        public readonly ?string $foraEscopo = null,
        public readonly ?string $abordagem = null,
        public readonly ?string $ambiente = null,
        public readonly array $criteriosEntrada = [],
        public readonly array $criteriosSaida = [],
        public readonly ?string $criteriosSuspensao = null,
        public readonly float $metaExecucao = 100.0,
        public readonly float $metaAprovacao = 95.0,
        public readonly int $limiteDefeitosCriticos = 0,
        public readonly int $limiteDefeitosAltos = 0,
        public readonly ?string $dataInicioTestes = null,
        public readonly ?string $dataFimTestes = null,
        public readonly ?DecisaoGoNoGo $decisao = null,
        public readonly ?string $decisaoJustificativa = null,
        public readonly ?string $decisaoPor = null,
        public readonly ?string $decisaoEm = null,
    ) {
        foreach (['meta_execucao' => $metaExecucao, 'meta_aprovacao' => $metaAprovacao] as $nome => $v) {
            if ($v < 0 || $v > 100) {
                throw new DomainException("A {$nome} deve estar entre 0 e 100.");
            }
        }
        if ($limiteDefeitosCriticos < 0 || $limiteDefeitosAltos < 0) {
            throw new DomainException('Os limites de defeitos não podem ser negativos.');
        }
    }

    /** Aplica alterações parciais (chaves ausentes mantêm o valor atual; null limpa campos de texto). */
    public function com(array $d): self
    {
        $pega = fn (string $chave, mixed $atual) => array_key_exists($chave, $d) && $d[$chave] !== null ? $d[$chave] : $atual;
        $txt = fn (string $chave, ?string $atual) => array_key_exists($chave, $d)
            ? (($v = trim((string) $d[$chave])) === '' ? null : $v)
            : $atual;

        return new self(
            objetivo: $txt('objetivo', $this->objetivo),
            escopo: $txt('escopo', $this->escopo),
            foraEscopo: $txt('fora_escopo', $this->foraEscopo),
            abordagem: $txt('abordagem', $this->abordagem),
            ambiente: $txt('ambiente', $this->ambiente) !== null ? mb_substr($txt('ambiente', $this->ambiente), 0, 150) : null,
            criteriosEntrada: array_key_exists('criterios_entrada', $d) ? self::normalizarLista($d['criterios_entrada']) : $this->criteriosEntrada,
            criteriosSaida: array_key_exists('criterios_saida', $d) ? self::normalizarLista($d['criterios_saida']) : $this->criteriosSaida,
            criteriosSuspensao: $txt('criterios_suspensao', $this->criteriosSuspensao),
            metaExecucao: (float) $pega('meta_execucao', $this->metaExecucao),
            metaAprovacao: (float) $pega('meta_aprovacao', $this->metaAprovacao),
            limiteDefeitosCriticos: (int) $pega('limite_defeitos_criticos', $this->limiteDefeitosCriticos),
            limiteDefeitosAltos: (int) $pega('limite_defeitos_altos', $this->limiteDefeitosAltos),
            dataInicioTestes: $txt('data_inicio_testes', $this->dataInicioTestes),
            dataFimTestes: $txt('data_fim_testes', $this->dataFimTestes),
            decisao: $this->decisao,
            decisaoJustificativa: $this->decisaoJustificativa,
            decisaoPor: $this->decisaoPor,
            decisaoEm: $this->decisaoEm,
        );
    }

    public function comDecisao(DecisaoGoNoGo $decisao, ?string $justificativa, ?string $por, string $em): self
    {
        return new self($this->objetivo, $this->escopo, $this->foraEscopo, $this->abordagem, $this->ambiente, $this->criteriosEntrada,
            $this->criteriosSaida, $this->criteriosSuspensao, $this->metaExecucao, $this->metaAprovacao, $this->limiteDefeitosCriticos,
            $this->limiteDefeitosAltos, $this->dataInicioTestes, $this->dataFimTestes, $decisao, $justificativa, $por, $em);
    }

    /** Aceita string ou {descricao, atendido}; devolve [{descricao, atendido: bool|null}]. */
    public static function normalizarLista(mixed $itens): array
    {
        $lista = [];
        foreach ((array) $itens as $item) {
            $descricao = trim((string) (is_array($item) ? ($item['descricao'] ?? '') : $item));
            if ($descricao === '') {
                continue;
            }
            $atendido = is_array($item) && array_key_exists('atendido', $item) && $item['atendido'] !== null
                ? filter_var($item['atendido'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                : null;
            $lista[] = ['descricao' => mb_substr($descricao, 0, 500), 'atendido' => $atendido];
        }

        return $lista;
    }

    /** Reconstrói a partir das colunas (chaves snake_case, como em toArray). */
    public static function deArray(array $d): self
    {
        return (new self())->com($d)->comDecisaoDeArray($d);
    }

    private function comDecisaoDeArray(array $d): self
    {
        $decisao = isset($d['decisao_go_no_go']) ? DecisaoGoNoGo::tryFrom((string) $d['decisao_go_no_go']) : null;

        return $decisao === null ? $this : new self($this->objetivo, $this->escopo, $this->foraEscopo, $this->abordagem, $this->ambiente,
            $this->criteriosEntrada, $this->criteriosSaida, $this->criteriosSuspensao, $this->metaExecucao, $this->metaAprovacao,
            $this->limiteDefeitosCriticos, $this->limiteDefeitosAltos, $this->dataInicioTestes, $this->dataFimTestes,
            $decisao, $d['decisao_justificativa'] ?? null, $d['decisao_por'] ?? null, $d['decisao_em'] ?? null);
    }

    public function toArray(): array
    {
        return [
            'objetivo' => $this->objetivo,
            'escopo' => $this->escopo,
            'fora_escopo' => $this->foraEscopo,
            'abordagem' => $this->abordagem,
            'ambiente' => $this->ambiente,
            'criterios_entrada' => $this->criteriosEntrada,
            'criterios_saida' => $this->criteriosSaida,
            'criterios_suspensao' => $this->criteriosSuspensao,
            'meta_execucao' => $this->metaExecucao,
            'meta_aprovacao' => $this->metaAprovacao,
            'limite_defeitos_criticos' => $this->limiteDefeitosCriticos,
            'limite_defeitos_altos' => $this->limiteDefeitosAltos,
            'data_inicio_testes' => $this->dataInicioTestes,
            'data_fim_testes' => $this->dataFimTestes,
            'decisao_go_no_go' => $this->decisao?->value,
            'decisao_go_no_go_rotulo' => $this->decisao?->rotulo(),
            'decisao_justificativa' => $this->decisaoJustificativa,
            'decisao_por' => $this->decisaoPor,
            'decisao_em' => $this->decisaoEm,
        ];
    }
}
