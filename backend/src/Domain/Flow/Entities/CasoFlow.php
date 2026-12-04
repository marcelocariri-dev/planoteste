<?php

namespace Src\Domain\Flow\Entities;

use DateTimeImmutable;
use Src\Domain\Flow\Enums\StatusQaCaso;
use Src\Domain\PlanoTeste\ValueObjects\CriteriosAceite;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Support\Texto;

/** Caso/ticket do Flow dentro da release: critérios de aceite, status de QA e situação da sincronização com o Flow. */
final class CasoFlow
{
    public const SINCRONIZADO = 'sincronizado';
    public const PENDENTE = 'pendente';
    public const ERRO = 'erro';

    private CriteriosAceite $criterios;

    private function __construct(
        private ?int $id,
        private int $releaseId,
        private ?int $planoId,
        private ?int $moduloId,
        private int $numero,
        private string $resumo,
        private ?string $tipoAbertura,
        private ?string $moduloFlow,
        private ?string $versaoFlow,
        private string $statusFlow,
        private ?int $statusFlowId,
        private StatusQaCaso $statusQa,
        private string $statusSincronizacao,
        private ?string $dev,
        private ?string $qa,
        private ?string $importancia,
        private ?string $abertoEm,
        private ?string $url,
        ?CriteriosAceite $criterios,
        private ?string $analise,
        private ?string $parecer,
        private ?DateTimeImmutable $importadoEm,
        private ?DateTimeImmutable $statusQaEm,
        private ?string $statusQaPor,
    ) {
        $this->criterios = $criterios ?? CriteriosAceite::vazio();
        if ($this->numero <= 0) {
            throw new DomainException('O número do caso do Flow é obrigatório.');
        }
        if (trim($this->resumo) === '') {
            throw new DomainException("Caso #{$this->numero}: informe o resumo.");
        }
        if (trim($this->statusFlow) === '') {
            throw new DomainException("Caso #{$this->numero}: informe o status no Flow.");
        }
    }

    /** @param array<string, mixed> $d numero, resumo, status_flow, status_flow_id, tipo, modulo, dev, qa, importancia, aberto_em, url, versao_flow */
    public static function criar(int $releaseId, ?int $planoId, array $d, ?DateTimeImmutable $importadoEm = null): self
    {
        $c = new self(null, $releaseId, $planoId, null, (int) ($d['numero'] ?? 0), self::cortar($d['resumo'] ?? '', 500) ?? '',
            self::cortar($d['tipo'] ?? null, 10), self::cortar($d['modulo'] ?? null, 120), self::cortar($d['versao_flow'] ?? null, 50),
            self::cortar($d['status_flow'] ?? '', 40) ?? '', isset($d['status_flow_id']) ? (int) $d['status_flow_id'] : null,
            StatusQaCaso::PENDENTE, self::SINCRONIZADO, self::cortar($d['dev'] ?? null, 100), self::cortar($d['qa'] ?? null, 100),
            self::cortar($d['importancia'] ?? null, 20), $d['aberto_em'] ?? null, self::cortar($d['url'] ?? null, 300),
            null, null, null, $importadoEm ?? new DateTimeImmutable(), null, null);

        return $c;
    }

    public static function restaurar(
        int $id, int $releaseId, ?int $planoId, ?int $moduloId, int $numero, string $resumo, ?string $tipoAbertura, ?string $moduloFlow,
        ?string $versaoFlow, string $statusFlow, ?int $statusFlowId, StatusQaCaso $statusQa, string $statusSincronizacao, ?string $dev,
        ?string $qa, ?string $importancia, ?string $abertoEm, ?string $url, array $criterios, ?string $analise, ?string $parecer,
        ?DateTimeImmutable $importadoEm, ?DateTimeImmutable $statusQaEm, ?string $statusQaPor,
    ): self {
        return new self($id, $releaseId, $planoId, $moduloId, $numero, $resumo, $tipoAbertura, $moduloFlow, $versaoFlow, $statusFlow, $statusFlowId,
            $statusQa, $statusSincronizacao, $dev, $qa, $importancia, $abertoEm, $url, CriteriosAceite::deArray($criterios), $analise, $parecer,
            $importadoEm, $statusQaEm, $statusQaPor);
    }

    /** Atualiza os dados lidos do Flow. Não toca em status de QA nem em critérios. */
    public function atualizarDoFlow(array $d, ?DateTimeImmutable $em = null): void
    {
        $this->resumo = self::cortar($d['resumo'] ?? $this->resumo, 500) ?? $this->resumo;
        $this->statusFlow = self::cortar($d['status_flow'] ?? $this->statusFlow, 40) ?? $this->statusFlow;
        $this->statusFlowId = isset($d['status_flow_id']) ? (int) $d['status_flow_id'] : $this->statusFlowId;
        foreach (['tipo' => 'tipoAbertura', 'modulo' => 'moduloFlow', 'versao_flow' => 'versaoFlow', 'dev' => 'dev', 'qa' => 'qa',
            'importancia' => 'importancia', 'url' => 'url'] as $chave => $prop) {
            if (isset($d[$chave]) && trim((string) $d[$chave]) !== '') {
                $this->{$prop} = mb_substr(trim((string) $d[$chave]), 0, 300);
            }
        }
        $this->abertoEm = $d['aberto_em'] ?? $this->abertoEm;
        $this->importadoEm = $em ?? new DateTimeImmutable();
    }

    public function registrarAnalise(?string $analise, ?string $parecer, ?int $moduloId = null): void
    {
        $this->analise = Texto::vazioParaNull($analise) ?? $this->analise;
        $this->parecer = self::cortar($parecer, 500) ?? $this->parecer;
        $this->moduloId = $moduloId ?? $this->moduloId;
    }

    public function definirPlano(int $planoId): void
    {
        $this->planoId = $planoId;
    }

    public function mesclarCriterios(array $itens): void
    {
        $this->criterios = $this->criterios->mesclar($itens);
    }

    public function avaliarCriterio(string $codigo, bool $atendido, ?string $evidencia = null, ?string $por = null, ?DateTimeImmutable $em = null): void
    {
        $this->criterios = $this->criterios->avaliar($codigo, $atendido, $evidencia, $por, $em);
    }

    public function possuiCriterio(string $codigo): bool
    {
        return $this->criterios->possui($codigo);
    }

    /** @return string[] */
    public function codigosDosCriterios(): array
    {
        return $this->criterios->codigos();
    }

    /** Muda o status de QA, carimba quem/quando e marca a sincronização com o Flow como pendente. */
    public function alterarStatusQa(StatusQaCaso $status, ?string $por = null, ?DateTimeImmutable $em = null): void
    {
        $this->statusQa = $status;
        $this->statusQaEm = $em ?? new DateTimeImmutable();
        $this->statusQaPor = Texto::vazioParaNull($por);
        $this->statusSincronizacao = self::PENDENTE;
    }

    /** Depois de aplicado no Flow: atualiza o status lido do Flow (quando houver destino) e encerra a pendência. */
    public function marcarSincronizado(?string $statusFlow = null, ?int $statusFlowId = null): void
    {
        if ($statusFlow !== null && trim($statusFlow) !== '') {
            $this->statusFlow = $statusFlow;
            $this->statusFlowId = $statusFlowId;
        }
        $this->statusSincronizacao = self::SINCRONIZADO;
    }

    public function marcarSincronizacaoComErro(): void
    {
        $this->statusSincronizacao = self::ERRO;
    }

    public function marcarSincronizacaoPendente(): void
    {
        $this->statusSincronizacao = self::PENDENTE;
    }

    public function definirId(int $id): void
    {
        if ($this->id !== null) {
            throw new DomainException('O caso do Flow já possui identificador.');
        }
        $this->id = $id;
    }

    public function id(): ?int { return $this->id; }
    public function releaseId(): int { return $this->releaseId; }
    public function planoId(): ?int { return $this->planoId; }
    public function moduloId(): ?int { return $this->moduloId; }
    public function numero(): int { return $this->numero; }
    public function resumo(): string { return $this->resumo; }
    public function tipoAbertura(): ?string { return $this->tipoAbertura; }
    public function moduloFlow(): ?string { return $this->moduloFlow; }
    public function versaoFlow(): ?string { return $this->versaoFlow; }
    public function statusFlow(): string { return $this->statusFlow; }
    public function statusFlowId(): ?int { return $this->statusFlowId; }
    public function statusQa(): StatusQaCaso { return $this->statusQa; }
    public function statusSincronizacao(): string { return $this->statusSincronizacao; }
    public function dev(): ?string { return $this->dev; }
    public function qa(): ?string { return $this->qa; }
    public function importancia(): ?string { return $this->importancia; }
    public function abertoEm(): ?string { return $this->abertoEm; }
    public function url(): ?string { return $this->url; }
    public function criterios(): CriteriosAceite { return $this->criterios; }
    public function analise(): ?string { return $this->analise; }
    public function parecer(): ?string { return $this->parecer; }
    public function importadoEm(): ?DateTimeImmutable { return $this->importadoEm; }
    public function statusQaEm(): ?DateTimeImmutable { return $this->statusQaEm; }
    public function statusQaPor(): ?string { return $this->statusQaPor; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'release_id' => $this->releaseId,
            'plano_id' => $this->planoId,
            'modulo_id' => $this->moduloId,
            'numero' => $this->numero,
            'resumo' => $this->resumo,
            'tipo_abertura' => $this->tipoAbertura,
            'modulo_flow' => $this->moduloFlow,
            'versao_flow' => $this->versaoFlow,
            'status_flow' => $this->statusFlow,
            'status_flow_id' => $this->statusFlowId,
            'status_qa' => $this->statusQa->value,
            'status_qa_rotulo' => $this->statusQa->rotulo(),
            'status_sincronizacao' => $this->statusSincronizacao,
            'dev' => $this->dev,
            'qa' => $this->qa,
            'importancia' => $this->importancia,
            'aberto_em' => $this->abertoEm,
            'url' => $this->url,
            'criterios_aceite' => $this->criterios->toArray(),
            'criterios_resumo' => $this->criterios->resumo(),
            'analise' => $this->analise,
            'parecer' => $this->parecer,
            'importado_em' => $this->importadoEm?->format(DATE_ATOM),
            'status_qa_em' => $this->statusQaEm?->format(DATE_ATOM),
            'status_qa_por' => $this->statusQaPor,
        ];
    }

    private static function cortar(mixed $valor, int $max): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : mb_substr($valor, 0, $max);
    }
}
