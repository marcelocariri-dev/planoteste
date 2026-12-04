<?php

namespace Src\Domain\CasoTeste\ValueObjects;

use Src\Domain\CasoTeste\Enums\TecnicaTeste;
use Src\Domain\CasoTeste\Enums\TipoTeste;
use Src\Domain\PlanoTeste\ValueObjects\CriteriosAceite;
use Src\Domain\Shared\Enums\NivelRisco;
use Src\Domain\Shared\Exceptions\DomainException;

/** Parâmetros de QA de um caso de teste (tipo, técnica, risco, rastreabilidade com critérios, evidência). Imutável. */
final class ParametrosCaso
{
    /** @param string[] $criterios códigos CA cobertos */
    public function __construct(
        public readonly ?int $casoFlowId = null,
        public readonly ?string $numero = null,
        public readonly TipoTeste $tipoTeste = TipoTeste::FUNCIONAL,
        public readonly ?TecnicaTeste $tecnica = null,
        public readonly ?int $riscoProbabilidade = null,
        public readonly ?int $riscoImpacto = null,
        public readonly bool $evidenciaObrigatoria = false,
        public readonly array $criterios = [],
        public readonly ?string $requisitoRef = null,
        public readonly bool $automatizado = false,
    ) {
        foreach (['probabilidade' => $riscoProbabilidade, 'impacto' => $riscoImpacto] as $nome => $v) {
            if ($v !== null && ($v < 1 || $v > 3)) {
                throw new DomainException("O risco ({$nome}) deve ser de 1 a 3.");
            }
        }
    }

    /** Aceita as chaves snake_case usadas na API/MCP; valores inválidos de enum geram DomainException. */
    public static function deArray(array $d): self
    {
        $tipo = isset($d['tipo_teste']) && $d['tipo_teste'] !== ''
            ? (TipoTeste::tryFrom((string) $d['tipo_teste']) ?? throw new DomainException('Tipo de teste inválido: ' . $d['tipo_teste']))
            : TipoTeste::FUNCIONAL;
        $tecnica = isset($d['tecnica']) && $d['tecnica'] !== ''
            ? (TecnicaTeste::tryFrom((string) $d['tecnica']) ?? throw new DomainException('Técnica inválida: ' . $d['tecnica']))
            : null;
        $codigos = [];
        foreach ((array) ($d['criterios'] ?? []) as $c) {
            $n = CriteriosAceite::normalizarCodigo((string) $c);
            if ($n !== null) {
                $codigos[$n] = $n;
            }
        }

        return new self(
            casoFlowId: isset($d['caso_flow_id']) && $d['caso_flow_id'] !== '' ? (int) $d['caso_flow_id'] : null,
            numero: isset($d['numero']) && trim((string) $d['numero']) !== '' ? mb_substr(trim((string) $d['numero']), 0, 20) : null,
            tipoTeste: $tipo,
            tecnica: $tecnica,
            riscoProbabilidade: isset($d['risco_probabilidade']) && $d['risco_probabilidade'] !== '' ? (int) $d['risco_probabilidade'] : null,
            riscoImpacto: isset($d['risco_impacto']) && $d['risco_impacto'] !== '' ? (int) $d['risco_impacto'] : null,
            evidenciaObrigatoria: filter_var($d['evidencia_obrigatoria'] ?? false, FILTER_VALIDATE_BOOLEAN),
            criterios: array_values($codigos),
            requisitoRef: isset($d['requisito_ref']) && trim((string) $d['requisito_ref']) !== '' ? mb_substr(trim((string) $d['requisito_ref']), 0, 150) : null,
            automatizado: filter_var($d['automatizado'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }

    public function riscoNivel(): ?NivelRisco
    {
        return $this->riscoProbabilidade !== null && $this->riscoImpacto !== null
            ? NivelRisco::calcular($this->riscoProbabilidade, $this->riscoImpacto)
            : null;
    }

    public function toArray(): array
    {
        return [
            'caso_flow_id' => $this->casoFlowId,
            'numero' => $this->numero,
            'tipo_teste' => $this->tipoTeste->value,
            'tipo_teste_rotulo' => $this->tipoTeste->rotulo(),
            'tecnica' => $this->tecnica?->value,
            'tecnica_rotulo' => $this->tecnica?->rotulo(),
            'risco_probabilidade' => $this->riscoProbabilidade,
            'risco_impacto' => $this->riscoImpacto,
            'risco_nivel' => $this->riscoNivel()?->value,
            'evidencia_obrigatoria' => $this->evidenciaObrigatoria,
            'criterios' => $this->criterios,
            'requisito_ref' => $this->requisitoRef,
            'automatizado' => $this->automatizado,
        ];
    }
}
