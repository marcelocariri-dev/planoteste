<?php

namespace Src\Domain\PlanoTeste\Entities;

use DateTimeImmutable;
use Src\Domain\PlanoTeste\Enums\EtapaCorrecao;
use Src\Domain\PlanoTeste\Enums\OrigemExterna;
use Src\Domain\PlanoTeste\Enums\StatusCriterio;
use Src\Domain\PlanoTeste\Enums\StatusPlano;
use Src\Domain\PlanoTeste\Enums\TipoPlano;
use Src\Domain\PlanoTeste\ValueObjects\CriteriosAceite;
use Src\Domain\PlanoTeste\ValueObjects\ParametrosQa;
use Src\Domain\Release\Enums\DecisaoGoNoGo;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Support\Texto;

/**
 * Agregado raiz: um plano de teste de um sistema/módulo em uma versão.
 */
final class PlanoTeste
{
    private function __construct(
        private ?int $id,
        private string $nome,
        private ?string $descricao,
        private ?string $projeto,
        private ?string $versao,
        private ?string $responsavel,
        private StatusPlano $status,
        private ?DateTimeImmutable $criadoEm = null,
        private ?DateTimeImmutable $atualizadoEm = null,
        private TipoPlano $tipo = TipoPlano::GERAL,
        private ?string $referenciaExterna = null,
        private ?OrigemExterna $origemExterna = null,
        private ?string $analise = null,
        private ?CriteriosAceite $criterios = null,
        private ?EtapaCorrecao $etapa = null,
        private ?string $parecer = null,
        /** @var array<string, string> */
        private array $rastreabilidade = [],
        private ?int $releaseId = null,
        private ?ParametrosQa $qa = null,
    ) {
        $this->criterios ??= CriteriosAceite::vazio();
        $this->qa ??= new ParametrosQa();
        $this->validar();
    }

    public static function criar(
        string $nome,
        ?string $descricao = null,
        ?string $projeto = null,
        ?string $versao = null,
        ?string $responsavel = null,
    ): self {
        return new self(null, trim($nome), $descricao, $projeto, $versao, $responsavel, StatusPlano::RASCUNHO);
    }

    /** Reconstrói a entidade a partir da persistência (sem regras de criação). */
    public static function restaurar(
        int $id,
        string $nome,
        ?string $descricao,
        ?string $projeto,
        ?string $versao,
        ?string $responsavel,
        StatusPlano $status,
        ?DateTimeImmutable $criadoEm,
        ?DateTimeImmutable $atualizadoEm,
        TipoPlano $tipo = TipoPlano::GERAL,
        ?string $referenciaExterna = null,
        ?OrigemExterna $origemExterna = null,
        ?string $analise = null,
        array $criteriosAceite = [],
        ?EtapaCorrecao $etapa = null,
        ?string $parecer = null,
        array $rastreabilidade = [],
        ?int $releaseId = null,
        ?ParametrosQa $qa = null,
    ): self {
        return new self($id, $nome, $descricao, $projeto, $versao, $responsavel, $status, $criadoEm, $atualizadoEm,
            $tipo, $referenciaExterna, $origemExterna, $analise, CriteriosAceite::deArray($criteriosAceite), $etapa, $parecer, $rastreabilidade,
            $releaseId, $qa);
    }

    /** Plano de teste de uma release/hotfix do Flow (um por release), com parâmetros de QA já preenchidos. */
    public static function criarRelease(string $nome, int $releaseId, string $versao, ?string $projeto, ParametrosQa $qa): self
    {
        $plano = new self(null, trim($nome), null, $projeto, $versao, null, StatusPlano::RASCUNHO, tipo: TipoPlano::RELEASE, releaseId: $releaseId, qa: $qa);

        return $plano;
    }

    public function ehRelease(): bool
    {
        return $this->tipo === TipoPlano::RELEASE;
    }

    public function atualizarParametrosQa(array $dados): void
    {
        $this->garantirEditavel();
        $this->qa = $this->qa->com($dados);
    }

    /** Decisão humana de go/no-go; pode ser registrada mesmo com o plano concluído. */
    public function registrarDecisao(DecisaoGoNoGo $decisao, ?string $justificativa, ?string $por, ?DateTimeImmutable $em = null): void
    {
        if ($decisao !== DecisaoGoNoGo::GO && trim((string) $justificativa) === '') {
            throw new DomainException('Informe a justificativa para No-Go ou Go com ressalvas.');
        }
        $this->qa = $this->qa->comDecisao($decisao, Texto::vazioParaNull($justificativa), Texto::vazioParaNull($por),
            ($em ?? new DateTimeImmutable())->format(DATE_ATOM));
    }

    /** Plano de validação de correção ligado a um ticket (ex.: FLOW-1234). */
    public static function criarCorrecao(
        string $nome,
        string $referenciaExterna,
        OrigemExterna $origem = OrigemExterna::FLOW,
        ?string $analise = null,
        ?string $projeto = null,
        ?string $responsavel = null,
    ): self {
        $plano = new self(null, trim($nome), null, $projeto, null, $responsavel, StatusPlano::RASCUNHO);
        $plano->definirCorrecao($referenciaExterna, $origem, $analise);

        return $plano;
    }

    /** Marca o plano como de correção e define ticket, origem e análise da IA. */
    public function definirCorrecao(string $referenciaExterna, OrigemExterna $origem = OrigemExterna::FLOW, ?string $analise = null): void
    {
        $referenciaExterna = trim($referenciaExterna);
        if ($referenciaExterna === '') {
            throw new DomainException('Informe o ticket (referência externa) da correção.');
        }
        if (mb_strlen($referenciaExterna) > 120) {
            throw new DomainException('O ticket deve ter no máximo 120 caracteres.');
        }

        $this->tipo = TipoPlano::CORRECAO;
        $this->referenciaExterna = $referenciaExterna;
        $this->origemExterna = $origem;
        $this->analise = $analise !== null && trim($analise) !== '' ? $analise : $this->analise;
    }

    public const CAMPOS_RASTREABILIDADE = [
        'ambiente', 'empresa', 'versao_prevista', 'versao_ambiente', 'brainiac_documento',
        'brainiac_revisao', 'repositorio', 'sha_ou_pr', 'relatorio',
    ];

    /**
     * Registra etapa (a etapa "correcao" não regride para "report"), parecer da IA e dados de rastreabilidade.
     * Só campos preenchidos e conhecidos entram; os já gravados são mantidos quando não vierem de novo.
     */
    public function registrarAnalise(?EtapaCorrecao $etapa, ?string $parecer, array $rastreabilidade = []): void
    {
        $this->garantirCorrecao();

        if ($etapa !== null && ! ($this->etapa === EtapaCorrecao::CORRECAO && $etapa === EtapaCorrecao::REPORT)) {
            $this->etapa = $etapa;
        }
        if ($parecer !== null && trim($parecer) !== '') {
            $this->parecer = trim($parecer);
        }
        foreach (self::CAMPOS_RASTREABILIDADE as $campo) {
            $valor = $rastreabilidade[$campo] ?? null;
            if (is_scalar($valor) && trim((string) $valor) !== '') {
                $this->rastreabilidade[$campo] = mb_substr(trim((string) $valor), 0, 500);
            }
        }
    }

    /** Atualiza título, análise e responsável de um plano de correção já existente. */
    public function atualizarCorrecao(string $nome, ?string $analise, ?string $responsavel = null): void
    {
        $this->garantirCorrecao();
        $this->garantirEditavel();

        $this->nome = trim($nome);
        if ($analise !== null && trim($analise) !== '') {
            $this->analise = $analise;
        }
        if ($responsavel !== null && trim($responsavel) !== '') {
            $this->responsavel = $responsavel;
        }
        $this->validar();
    }

    /**
     * Mescla critérios de aceite no plano (delegando ao VO CriteriosAceite).
     *
     * @param  array<int, string|array{codigo?: ?string, descricao?: ?string}>  $itens
     */
    public function mesclarCriterios(array $itens): void
    {
        $this->garantirCorrecao();
        $this->garantirEditavel();

        $this->criterios = $this->criterios->mesclar($itens);
    }

    public function avaliarCriterio(string $codigo, bool $atendido, ?string $evidencia = null, ?string $avaliadoPor = null, ?DateTimeImmutable $em = null): void
    {
        $this->garantirCorrecao();

        $this->criterios = $this->criterios->avaliar($codigo, $atendido, $evidencia, $avaliadoPor, $em);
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

    /** @return array{criterios_total: int, atendidos: int, nao_atendidos: int, pendentes: int} */
    public function resumoCriterios(): array
    {
        return $this->criterios->resumo();
    }

    /** "ca-1", "CA01", " CA-01 " -> "CA-01"; outros códigos só são aparados e postos em maiúsculas. */
    public static function normalizarCodigo(?string $codigo): ?string
    {
        return CriteriosAceite::normalizarCodigo($codigo);
    }

    private function garantirCorrecao(): void
    {
        if ($this->tipo !== TipoPlano::CORRECAO) {
            throw new DomainException('Este plano não é de validação de correção.');
        }
    }

    public function atualizar(
        string $nome,
        ?string $descricao,
        ?string $projeto,
        ?string $versao,
        ?string $responsavel,
    ): void {
        $this->garantirEditavel();

        $this->nome = trim($nome);
        $this->descricao = $descricao;
        $this->projeto = $projeto;
        $this->versao = $versao;
        $this->responsavel = $responsavel;
        $this->validar();
    }

    /** Chamado quando a primeira execução é registrada. */
    public function iniciarExecucao(): void
    {
        $this->garantirEditavel();

        if ($this->status === StatusPlano::RASCUNHO) {
            $this->status = StatusPlano::EM_EXECUCAO;
        }
    }

    public function concluir(): void
    {
        if ($this->status === StatusPlano::CONCLUIDO) {
            throw new DomainException('O plano já está concluído.');
        }

        $this->status = StatusPlano::CONCLUIDO;
    }

    public function reabrir(): void
    {
        if ($this->status !== StatusPlano::CONCLUIDO) {
            throw new DomainException('Apenas planos concluídos podem ser reabertos.');
        }

        $this->status = StatusPlano::EM_EXECUCAO;
    }

    public function garantirEditavel(): void
    {
        if (! $this->status->permiteEdicao()) {
            throw new DomainException('Plano concluído não pode ser alterado. Reabra o plano primeiro.');
        }
    }

    private function validar(): void
    {
        if ($this->nome === '') {
            throw new DomainException('O nome do plano é obrigatório.');
        }

        if (mb_strlen($this->nome) > 150) {
            throw new DomainException('O nome do plano deve ter no máximo 150 caracteres.');
        }
    }

    public function definirId(int $id): void
    {
        if ($this->id !== null) {
            throw new DomainException('O plano já possui identificador.');
        }

        $this->id = $id;
    }

    public function id(): ?int { return $this->id; }
    public function nome(): string { return $this->nome; }
    public function descricao(): ?string { return $this->descricao; }
    public function projeto(): ?string { return $this->projeto; }
    public function versao(): ?string { return $this->versao; }
    public function responsavel(): ?string { return $this->responsavel; }
    public function status(): StatusPlano { return $this->status; }
    public function criadoEm(): ?DateTimeImmutable { return $this->criadoEm; }
    public function atualizadoEm(): ?DateTimeImmutable { return $this->atualizadoEm; }
    public function tipo(): TipoPlano { return $this->tipo; }
    public function ehCorrecao(): bool { return $this->tipo === TipoPlano::CORRECAO; }
    public function referenciaExterna(): ?string { return $this->referenciaExterna; }
    public function origemExterna(): ?OrigemExterna { return $this->origemExterna; }
    public function analise(): ?string { return $this->analise; }
    public function etapa(): ?EtapaCorrecao { return $this->etapa; }
    public function parecer(): ?string { return $this->parecer; }
    /** @return array<string, string> */
    public function rastreabilidade(): array { return $this->rastreabilidade; }
    /** @return array<int, array<string, mixed>> */
    public function criteriosAceite(): array { return $this->criterios->toArray(); }
    public function releaseId(): ?int { return $this->releaseId; }
    public function parametrosQa(): ParametrosQa { return $this->qa; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'descricao' => $this->descricao,
            'projeto' => $this->projeto,
            'versao' => $this->versao,
            'responsavel' => $this->responsavel,
            'status' => $this->status->value,
            'status_rotulo' => $this->status->rotulo(),
            'criado_em' => $this->criadoEm?->format(DATE_ATOM),
            'atualizado_em' => $this->atualizadoEm?->format(DATE_ATOM),
            'tipo' => $this->tipo->value,
            'tipo_rotulo' => $this->tipo->rotulo(),
            'referencia_externa' => $this->referenciaExterna,
            'origem_externa' => $this->origemExterna?->value,
            'origem_externa_rotulo' => $this->origemExterna?->rotulo(),
            'analise' => $this->analise,
            'criterios_aceite' => $this->criterios->toArray(),
            'etapa' => $this->etapa?->value,
            'etapa_rotulo' => $this->etapa?->rotulo(),
            'parecer' => $this->parecer,
            'rastreabilidade' => (object) $this->rastreabilidade,
            // O veredito depende dos resultados dos casos; a camada de aplicação (VeredictoDoPlano) preenche este campo.
            'veredito' => null,
            'release_id' => $this->releaseId,
        ] + $this->qa->toArray();
    }
}
