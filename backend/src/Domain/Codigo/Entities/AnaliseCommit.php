<?php

namespace Src\Domain\Codigo\Entities;

use DateTimeImmutable;
use Src\Domain\Codigo\Enums\FonteFatos;
use Src\Domain\Shared\Enums\NivelRisco;
use Src\Domain\Shared\Exceptions\DomainException;

/**
 * Análise de um commit de um caso do Flow: fatos do git (arquivos, migrations, criticidade) + parecer da IA (Brainiac, risco, critérios sugeridos).
 * Os fatos vindos do git local prevalecem; a IA só complementa.
 */
final class AnaliseCommit
{
    /** @param array<string, mixed> $d colunas da tabela analises_commit (snake_case) */
    private function __construct(private ?int $id, private int $casoFlowId, private array $d, private ?DateTimeImmutable $criadoEm = null)
    {
        if (trim((string) ($this->d['repositorio'] ?? '')) === '') {
            throw new DomainException('Informe o repositório da análise de commit.');
        }
        foreach (['risco_probabilidade', 'risco_impacto'] as $campo) {
            $v = (int) ($this->d[$campo] ?? 1);
            if ($v < 1 || $v > 3) {
                throw new DomainException('O risco (probabilidade e impacto) deve ser de 1 a 3.');
            }
        }
        $this->d['risco_nivel'] = NivelRisco::calcular((int) $this->d['risco_probabilidade'], (int) $this->d['risco_impacto'])->value;
    }

    private const PADROES = [
        'sha' => null, 'branch' => null, 'autor' => null, 'data_commit' => null, 'mensagem' => null,
        'arquivos_qtde' => 0, 'linhas_adicionadas' => 0, 'linhas_removidas' => 0, 'arquivos' => [], 'modulos_afetados' => [],
        'tem_migration' => false, 'migration_destrutiva' => false, 'migrations' => [], 'altera_regra_critica' => false, 'regras_criticas' => [],
        'risco_probabilidade' => 1, 'risco_impacto' => 1, 'risco_justificativa' => null, 'resumo_brainiac' => null, 'brainiac_documentos' => [],
        'criterios_sugeridos' => [], 'areas_regressao' => [], 'fonte_fatos' => 'git_local', 'registrado_por' => null,
    ];

    public static function criar(int $casoFlowId, string $repositorio, array $dados): self
    {
        return new self(null, $casoFlowId, ['repositorio' => $repositorio] + $dados + self::PADROES);
    }

    public static function restaurar(int $id, int $casoFlowId, array $dados, ?DateTimeImmutable $criadoEm = null): self
    {
        return new self($id, $casoFlowId, $dados + self::PADROES, $criadoEm);
    }

    /**
     * Atualiza a análise. Com $fatosVerificados (sha existe no git local), os campos de fatos são substituídos pelos do git;
     * sem, valem os informados. Os campos da IA só são trocados quando vierem preenchidos. O risco só pode subir,
     * a menos que a IA informe justificativa.
     *
     * @param array<string, mixed> $dados
     */
    public function atualizar(array $dados, bool $fatosVerificados, ?string $justificativaRisco = null): void
    {
        $camposFatos = ['sha', 'branch', 'autor', 'data_commit', 'mensagem', 'arquivos_qtde', 'linhas_adicionadas', 'linhas_removidas', 'arquivos',
            'modulos_afetados', 'tem_migration', 'migration_destrutiva', 'migrations'];
        $camposIa = ['resumo_brainiac', 'brainiac_documentos', 'regras_criticas', 'criterios_sugeridos', 'areas_regressao', 'registrado_por'];

        foreach ($camposFatos as $c) {
            if (array_key_exists($c, $dados)) {
                $this->d[$c] = $dados[$c];
            }
        }
        foreach ($camposIa as $c) {
            if (isset($dados[$c]) && $dados[$c] !== [] && $dados[$c] !== '') {
                $this->d[$c] = $dados[$c];
            }
        }
        if (array_key_exists('altera_regra_critica', $dados)) {
            $this->d['altera_regra_critica'] = (bool) $dados['altera_regra_critica'] || ! empty($this->d['regras_criticas']);
        }
        if (! empty($this->d['regras_criticas'])) {
            $this->d['altera_regra_critica'] = true;
        }
        $this->d['fonte_fatos'] = $fatosVerificados ? FonteFatos::GIT_LOCAL->value : ($dados['fonte_fatos'] ?? $this->d['fonte_fatos']);

        if (isset($dados['risco_probabilidade'], $dados['risco_impacto'])) {
            $p = (int) $dados['risco_probabilidade'];
            $i = (int) $dados['risco_impacto'];
            $sobe = $p >= (int) $this->d['risco_probabilidade'] && $i >= (int) $this->d['risco_impacto'];
            if (! $sobe && trim((string) $justificativaRisco) === '') {
                throw new DomainException('O risco só pode ser rebaixado com uma justificativa (risco.justificativa).');
            }
            $this->d['risco_probabilidade'] = $p;
            $this->d['risco_impacto'] = $i;
        }
        if ($justificativaRisco !== null && trim($justificativaRisco) !== '') {
            $this->d['risco_justificativa'] = trim($justificativaRisco);
        }
        $this->d['risco_nivel'] = NivelRisco::calcular((int) $this->d['risco_probabilidade'], (int) $this->d['risco_impacto'])->value;
    }

    public function definirId(int $id): void
    {
        if ($this->id !== null) {
            throw new DomainException('A análise já possui identificador.');
        }
        $this->id = $id;
    }

    public function id(): ?int { return $this->id; }
    public function casoFlowId(): int { return $this->casoFlowId; }
    public function repositorio(): string { return $this->d['repositorio']; }
    public function sha(): ?string { return $this->d['sha']; }
    public function temMigration(): bool { return (bool) $this->d['tem_migration']; }
    public function migracaoDestrutiva(): bool { return (bool) $this->d['migration_destrutiva']; }
    public function alteraRegraCritica(): bool { return (bool) $this->d['altera_regra_critica']; }
    public function arquivosQtde(): int { return (int) $this->d['arquivos_qtde']; }
    public function riscoNivel(): string { return $this->d['risco_nivel']; }
    public function riscoProbabilidade(): int { return (int) $this->d['risco_probabilidade']; }
    public function riscoImpacto(): int { return (int) $this->d['risco_impacto']; }
    public function dados(): array { return $this->d; }

    public function toArray(): array
    {
        $d = $this->d;
        $d['tem_migration'] = (bool) $d['tem_migration'];
        $d['migration_destrutiva'] = (bool) $d['migration_destrutiva'];
        $d['altera_regra_critica'] = (bool) $d['altera_regra_critica'];

        return ['id' => $this->id, 'caso_flow_id' => $this->casoFlowId, 'sha_curto' => $d['sha'] ? substr($d['sha'], 0, 9) : null]
            + $d
            + ['fatos_verificados' => ($d['fonte_fatos'] ?? '') === FonteFatos::GIT_LOCAL->value, 'criado_em' => $this->criadoEm?->format(DATE_ATOM)];
    }
}
