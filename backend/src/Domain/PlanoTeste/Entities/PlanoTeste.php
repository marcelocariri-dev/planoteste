<?php

namespace Src\Domain\PlanoTeste\Entities;

use DateTimeImmutable;
use Src\Domain\PlanoTeste\Enums\EtapaCorrecao;
use Src\Domain\PlanoTeste\Enums\OrigemExterna;
use Src\Domain\PlanoTeste\Enums\StatusCriterio;
use Src\Domain\PlanoTeste\Enums\StatusPlano;
use Src\Domain\PlanoTeste\Enums\TipoPlano;
use Src\Domain\Shared\Exceptions\DomainException;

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
        /** @var array<int, array{codigo: string, descricao: string, status: string, evidencia: ?string, avaliado_em: ?string, avaliado_por: ?string}> */
        private array $criteriosAceite = [],
        private ?EtapaCorrecao $etapa = null,
        private ?string $parecer = null,
        /** @var array<string, string> */
        private array $rastreabilidade = [],
    ) {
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
    ): self {
        return new self($id, $nome, $descricao, $projeto, $versao, $responsavel, $status, $criadoEm, $atualizadoEm,
            $tipo, $referenciaExterna, $origemExterna, $analise, array_values($criteriosAceite), $etapa, $parecer, $rastreabilidade);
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
     * Mescla critérios de aceite no plano. Cada item é uma descrição (string) ou ['codigo' => ?, 'descricao' => ...].
     * Com código, atualiza o critério de mesmo código; sem código, reaproveita o de descrição igual ou cria o próximo CA-NN.
     * Status e evidência já avaliados são preservados; critérios que não vieram na lista não são removidos.
     *
     * @param  array<int, string|array{codigo?: ?string, descricao?: ?string}>  $itens
     */
    public function mesclarCriterios(array $itens): void
    {
        $this->garantirCorrecao();
        $this->garantirEditavel();

        foreach ($itens as $item) {
            $codigo = is_array($item) ? self::normalizarCodigo($item['codigo'] ?? null) : null;
            $descricao = trim((string) (is_array($item) ? ($item['descricao'] ?? '') : $item));
            if ($descricao === '') {
                throw new DomainException('Todo critério de aceite precisa de uma descrição.');
            }

            $indice = $codigo !== null
                ? $this->indiceDoCriterio($codigo)
                : $this->indicePorDescricao($descricao);

            if ($indice !== null) {
                $this->criteriosAceite[$indice]['descricao'] = $descricao;
                continue;
            }

            $this->criteriosAceite[] = [
                'codigo' => $codigo ?? $this->proximoCodigoCriterio(),
                'descricao' => $descricao,
                'status' => StatusCriterio::PENDENTE->value,
                'evidencia' => null,
                'avaliado_em' => null,
                'avaliado_por' => null,
            ];
        }
    }

    public function avaliarCriterio(string $codigo, bool $atendido, ?string $evidencia = null, ?string $avaliadoPor = null, ?DateTimeImmutable $em = null): void
    {
        $this->garantirCorrecao();

        $normalizado = self::normalizarCodigo($codigo) ?? '';
        $indice = $this->indiceDoCriterio($normalizado)
            ?? throw new DomainException(sprintf(
                'Critério "%s" não existe neste plano. Códigos disponíveis: %s.',
                $codigo, implode(', ', $this->codigosDosCriterios()) ?: 'nenhum',
            ));

        $evidencia = $evidencia !== null && trim($evidencia) !== '' ? trim($evidencia) : null;

        $this->criteriosAceite[$indice]['status'] = ($atendido ? StatusCriterio::ATENDIDO : StatusCriterio::NAO_ATENDIDO)->value;
        $this->criteriosAceite[$indice]['evidencia'] = $evidencia;
        $this->criteriosAceite[$indice]['avaliado_em'] = ($em ?? new DateTimeImmutable())->format(DATE_ATOM);
        $this->criteriosAceite[$indice]['avaliado_por'] = $avaliadoPor !== null && trim($avaliadoPor) !== '' ? trim($avaliadoPor) : null;
    }

    public function possuiCriterio(string $codigo): bool
    {
        return $this->indiceDoCriterio(self::normalizarCodigo($codigo) ?? '') !== null;
    }

    /** @return string[] */
    public function codigosDosCriterios(): array
    {
        return array_column($this->criteriosAceite, 'codigo');
    }

    /** @return array{criterios_total: int, atendidos: int, nao_atendidos: int, pendentes: int} */
    public function resumoCriterios(): array
    {
        $conta = fn (StatusCriterio $s) => count(array_filter($this->criteriosAceite, fn ($c) => $c['status'] === $s->value));

        return [
            'criterios_total' => count($this->criteriosAceite),
            'atendidos' => $conta(StatusCriterio::ATENDIDO),
            'nao_atendidos' => $conta(StatusCriterio::NAO_ATENDIDO),
            'pendentes' => $conta(StatusCriterio::PENDENTE),
        ];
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

    private function indiceDoCriterio(string $codigo): ?int
    {
        foreach ($this->criteriosAceite as $i => $c) {
            if ($c['codigo'] === $codigo) {
                return $i;
            }
        }

        return null;
    }

    private function indicePorDescricao(string $descricao): ?int
    {
        foreach ($this->criteriosAceite as $i => $c) {
            if (mb_strtolower(trim($c['descricao'])) === mb_strtolower($descricao)) {
                return $i;
            }
        }

        return null;
    }

    private function proximoCodigoCriterio(): string
    {
        $maior = 0;
        foreach ($this->criteriosAceite as $c) {
            if (preg_match('/^CA-(\d+)$/', $c['codigo'], $m)) {
                $maior = max($maior, (int) $m[1]);
            }
        }

        return sprintf('CA-%02d', $maior + 1);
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
    public function criteriosAceite(): array { return $this->criteriosAceite; }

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
            'criterios_aceite' => $this->criteriosAceite,
            'etapa' => $this->etapa?->value,
            'etapa_rotulo' => $this->etapa?->rotulo(),
            'parecer' => $this->parecer,
            'rastreabilidade' => (object) $this->rastreabilidade,
            // O veredito depende dos resultados dos casos; a camada de aplicação (VeredictoDoPlano) preenche este campo.
            'veredito' => null,
        ];
    }
}
