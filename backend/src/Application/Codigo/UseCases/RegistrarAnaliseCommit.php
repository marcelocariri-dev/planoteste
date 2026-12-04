<?php

namespace Src\Application\Codigo\UseCases;

use Src\Application\Codigo\Ports\RepositorioCodigoInterface;
use Src\Application\Flow\Services\LocalizadorCasoFlow;
use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\Codigo\Entities\AnaliseCommit;
use Src\Domain\Codigo\Repositories\AnaliseCommitRepositoryInterface;
use Src\Domain\Codigo\Services\ClassificadorArquivosCommit;
use Src\Domain\Shared\Exceptions\DomainException;

/**
 * Registra (upsert por caso + repositório + sha) a análise de um commit. Se o sha existe no git local, os fatos
 * (arquivos, migrations, quantidades) vêm do git e prevalecem; a IA complementa (Brainiac, regras críticas, critérios sugeridos,
 * áreas de regressão) e só pode SUBIR o risco, a menos que informe justificativa. Sem o sha local, grava fonte_fatos=ia.
 */
final class RegistrarAnaliseCommit
{
    public function __construct(
        private readonly LocalizadorCasoFlow $localizador,
        private readonly RepositorioCodigoInterface $codigo,
        private readonly ColetarFatosCommit $coletar,
        private readonly AnaliseCommitRepositoryInterface $analises,
        private readonly TransactionManagerInterface $transacao,
    ) {
    }

    /** @param array<string, mixed> $d */
    public function executar(array $d): array
    {
        $caso = $this->localizador->porNumero((int) ($d['caso'] ?? 0), $d['versao'] ?? null);
        $repo = trim((string) ($d['repositorio'] ?? ''));
        $sha = isset($d['sha']) && trim((string) $d['sha']) !== '' ? strtolower(trim((string) $d['sha'])) : null;
        if ($repo === '') {
            throw new DomainException('Informe o repositório (alias).');
        }

        $verificado = false;
        $fatos = [];
        if ($sha !== null) {
            try {
                $verificado = $this->codigo->existeCommit($repo, $sha);
            } catch (DomainException $e) {
                if (str_contains($e->getMessage(), 'desconhecido') || str_contains($e->getMessage(), 'inválida')) {
                    throw $e;
                }
                $verificado = false; // código não montado ou repositório indisponível
            }
            if ($verificado) {
                $fatos = $this->coletar->analisarCommit($repo, $sha);
                $sha = $fatos['sha'];
            }
        }

        $ia = $this->doIa($d, $fatos, $verificado);

        return $this->transacao->executar(function () use ($caso, $repo, $sha, $fatos, $ia, $verificado, $d) {
            $existente = $this->analises->buscar($caso->id(), $repo, $sha);
            $base = $verificado ? $fatos : $ia['fatos'];
            $base['sha'] = $sha;

            $justificativa = trim((string) ($d['risco']['justificativa'] ?? '')) ?: null;
            if ($existente === null) {
                $analise = AnaliseCommit::criar($caso->id(), $repo, [
                    'risco_probabilidade' => $base['risco_probabilidade'] ?? 1, 'risco_impacto' => $base['risco_impacto'] ?? 1,
                    'risco_justificativa' => $base['risco_justificativa'] ?? null,
                ]);
            } else {
                $analise = $existente;
            }
            // fatos (git local prevalece) + complementos da IA
            $dados = $base + ['registrado_por' => $d['registrado_por'] ?? 'Claude (MCP)'];
            unset($dados['risco_probabilidade'], $dados['risco_impacto'], $dados['risco_justificativa'], $dados['risco_nivel'], $dados['branches'], $dados['arquivos_truncados']);
            $dados = array_merge($dados, $ia['complementos'], ['fonte_fatos' => $verificado ? 'git_local' : 'ia']);
            $dados['registrado_por'] = $d['registrado_por'] ?? 'Claude (MCP)';

            // risco: baseline = calculado a partir dos fatos; a IA só sobe (ou rebaixa com justificativa)
            if ($existente !== null && $verificado) {
                $analise->atualizar([
                    'risco_probabilidade' => $base['risco_probabilidade'], 'risco_impacto' => $base['risco_impacto'],
                ], true, 'Recalculado a partir dos fatos do git.');
            }
            if (isset($d['risco']['probabilidade'], $d['risco']['impacto'])) {
                $dados['risco_probabilidade'] = (int) $d['risco']['probabilidade'];
                $dados['risco_impacto'] = (int) $d['risco']['impacto'];
            }
            $analise->atualizar($dados, $verificado, $justificativa);

            return $this->analises->salvar($analise)->toArray();
        });
    }

    /**
     * Complementos da IA e, sem sha local, os fatos informados por ela.
     *
     * @return array{complementos: array, fatos: array}
     */
    private function doIa(array $d, array $fatosGit, bool $verificado): array
    {
        $regrasIa = [];
        foreach ((array) ($d['regras_criticas'] ?? []) as $r) {
            $r = (array) $r;
            $descricao = trim((string) ($r['descricao'] ?? ''));
            if ($descricao === '') {
                throw new DomainException('Toda regra crítica precisa de descricao.');
            }
            $fonte = in_array($r['fonte'] ?? 'ia', ['ia', 'brainiac'], true) ? ($r['fonte'] ?? 'ia') : 'ia';
            $regrasIa[] = ['descricao' => $descricao, 'arquivo' => $r['arquivo'] ?? null, 'motivo' => trim((string) ($r['motivo'] ?? '')) ?: 'Informado pela análise', 'fonte' => $fonte];
        }
        $regras = $regrasIa;
        if ($verificado) {
            $porDescricao = array_column($regrasIa, null, 'descricao');
            $regras = array_values($porDescricao + array_column($fatosGit['regras_criticas'] ?? [], null, 'descricao'));
        }

        $complementos = array_filter([
            'resumo_brainiac' => isset($d['resumo_brainiac']) ? trim((string) $d['resumo_brainiac']) : null,
            'brainiac_documentos' => array_values((array) ($d['brainiac_documentos'] ?? [])),
            'regras_criticas' => $regras,
            'criterios_sugeridos' => array_values((array) ($d['criterios_sugeridos'] ?? [])),
            'areas_regressao' => array_values((array) ($d['areas_regressao'] ?? [])),
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
        if ($regras !== []) {
            $complementos['altera_regra_critica'] = true;
        }

        $fatos = [];
        if (! $verificado) {
            $arquivos = array_values(array_map(fn ($a) => [
                'caminho' => (string) ($a['caminho'] ?? ''), 'status' => (string) ($a['status'] ?? 'M'),
                'adicionadas' => (int) ($a['adicionadas'] ?? 0), 'removidas' => (int) ($a['removidas'] ?? 0),
                'modulo' => $a['modulo'] ?? null, 'migration' => (bool) ($a['migration'] ?? false), 'critico' => (bool) ($a['critico'] ?? false),
            ], (array) ($d['arquivos'] ?? [])));
            $migrations = array_values((array) ($d['migrations'] ?? []));
            $temMigration = (bool) ($d['tem_migration'] ?? false) || $migrations !== [];
            $destrutiva = (bool) array_filter($migrations, fn ($m) => ! empty($m['destrutiva']));
            $critico = $regras !== [] || (bool) array_filter($arquivos, fn ($a) => $a['critico']);
            $linhas = (int) array_sum(array_column($arquivos, 'adicionadas')) + (int) array_sum(array_column($arquivos, 'removidas'));
            $risco = ClassificadorArquivosCommit::dasConfiguracoes()->risco(count($arquivos), $linhas, $temMigration, $destrutiva, $critico);
            $fatos = [
                'arquivos_qtde' => count($arquivos),
                'linhas_adicionadas' => (int) array_sum(array_column($arquivos, 'adicionadas')),
                'linhas_removidas' => (int) array_sum(array_column($arquivos, 'removidas')),
                'arquivos' => $arquivos,
                'modulos_afetados' => array_values(array_unique(array_filter(array_column($arquivos, 'modulo')))),
                'tem_migration' => $temMigration,
                'migration_destrutiva' => $destrutiva,
                'migrations' => $migrations,
                'risco_probabilidade' => $risco['probabilidade'],
                'risco_impacto' => $risco['impacto'],
                'risco_justificativa' => 'Fatos informados pela IA (commit não verificado no git local).',
                'fonte_fatos' => 'ia',
            ];
            foreach (['branch', 'autor', 'mensagem', 'data_commit'] as $c) {
                isset($d[$c]) && $fatos[$c] = $d[$c];
            }
        }

        return ['complementos' => $complementos, 'fatos' => $fatos];
    }
}
