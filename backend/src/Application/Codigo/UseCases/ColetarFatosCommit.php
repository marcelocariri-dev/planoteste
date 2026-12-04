<?php

namespace Src\Application\Codigo\UseCases;

use Src\Application\Codigo\Ports\RepositorioCodigoInterface;
use Src\Domain\Codigo\Services\ClassificadorArquivosCommit;
use Src\Domain\Shared\Exceptions\DomainException;

/**
 * Lê os fatos de commits do git local (por caso do Flow ou por sha) e os classifica: migrations, arquivos críticos, risco.
 * Não grava nada.
 */
final class ColetarFatosCommit
{
    public function __construct(private readonly RepositorioCodigoInterface $codigo)
    {
    }

    /** @return array{caso: ?int, commits: array<int, array>, avisos: string[]} */
    public function executar(?int $numeroCaso = null, ?string $repositorio = null, ?string $sha = null): array
    {
        if ($numeroCaso === null && ($sha === null || trim($sha) === '')) {
            throw new DomainException('Informe o número do caso ou o sha do commit.');
        }

        $alvos = [];
        $avisos = [];
        if ($sha !== null && trim($sha) !== '') {
            if ($repositorio !== null) {
                $this->codigo->existeCommit($repositorio, trim($sha)) && $alvos[] = [$repositorio, trim($sha)];
            } else {
                foreach ($this->codigo->repositorios() as $r) {
                    if ($r['existe'] && $this->codigo->existeCommit($r['alias'], trim($sha))) {
                        $alvos[] = [$r['alias'], trim($sha)];
                    }
                }
            }
        } else {
            $busca = $this->codigo->commitsDoCaso($numeroCaso);
            $avisos = $busca['avisos'];
            foreach ($busca['commits'] as $c) {
                if ($repositorio === null || $c['repositorio'] === $repositorio) {
                    $alvos[] = [$c['repositorio'], $c['sha']];
                }
            }
        }

        if ($alvos === []) {
            $avisos[] = 'Commit não encontrado localmente: rode git fetch no host (o container é somente leitura). '
                . 'Se souber o sha (nota do Brainiac ou anotações do caso), chame de novo com sha e repositorio.';
        }

        return [
            'caso' => $numeroCaso,
            'commits' => array_map(fn ($a) => $this->analisarCommit($a[0], $a[1]), $alvos),
            'avisos' => $avisos,
        ];
    }

    /**
     * Fatos classificados de um commit, no formato gravado em analises_commit.
     *
     * @return array<string, mixed>
     */
    public function analisarCommit(string $repositorio, string $sha): array
    {
        $fatos = $this->codigo->fatosCommit($repositorio, $sha);
        $classificador = ClassificadorArquivosCommit::dasConfiguracoes();

        $arquivos = [];
        $migrations = [];
        $modulos = [];
        $regras = [];
        $destrutiva = false;
        $critico = false;

        foreach ($fatos->arquivos as $a) {
            $modulo = $classificador->moduloDoCaminho($a['caminho'], $repositorio);
            $ehMigration = $classificador->ehMigration($a['caminho']);
            $motivo = $classificador->motivoCritico($a['caminho'], $modulo);
            $modulos[$modulo] = true;

            if ($ehMigration && $a['status'] !== 'D') {
                $conteudo = $this->codigo->conteudoNoCommit($repositorio, $fatos->sha, $a['caminho']) ?? '';
                $ops = $classificador->operacoesMigration($conteudo, $a['caminho']);
                $migrations[] = ['caminho' => $a['caminho'], 'operacoes' => $ops['operacoes'], 'destrutiva' => $ops['destrutiva']];
                $destrutiva = $destrutiva || $ops['destrutiva'];
            } elseif ($ehMigration) {
                $migrations[] = ['caminho' => $a['caminho'], 'operacoes' => ['removida'], 'destrutiva' => false];
            }
            if ($motivo !== null) {
                $critico = true;
                count($regras) < 25 && $regras[] = [
                    'descricao' => 'Alteração em ' . $a['caminho'], 'arquivo' => $a['caminho'], 'motivo' => $motivo, 'fonte' => 'heuristica',
                ];
            }
            $arquivos[] = $a + ['modulo' => $modulo, 'migration' => $ehMigration, 'critico' => $motivo !== null, 'motivo_critico' => $motivo];
        }

        $risco = $classificador->risco($fatos->totalArquivos, $fatos->linhasAdicionadas + $fatos->linhasRemovidas, $migrations !== [], $destrutiva, $critico);
        $partes = [];
        $critico && $partes[] = 'toca arquivos/módulos críticos';
        $migrations !== [] && $partes[] = $destrutiva ? 'tem migration destrutiva' : 'tem migration';
        $partes[] = "{$fatos->totalArquivos} arquivo(s), +{$fatos->linhasAdicionadas}/-{$fatos->linhasRemovidas} linhas";

        return [
            'repositorio' => $repositorio,
            'sha' => $fatos->sha,
            'branch' => $fatos->branches[0] ?? null,
            'branches' => $fatos->branches,
            'autor' => $fatos->autor,
            'data_commit' => $fatos->data?->format(DATE_ATOM),
            'mensagem' => mb_substr($fatos->mensagem, 0, 500),
            'arquivos_qtde' => $fatos->totalArquivos,
            'linhas_adicionadas' => $fatos->linhasAdicionadas,
            'linhas_removidas' => $fatos->linhasRemovidas,
            'arquivos' => $arquivos,
            'arquivos_truncados' => $fatos->arquivosTruncados,
            'modulos_afetados' => array_keys($modulos),
            'tem_migration' => $migrations !== [],
            'migration_destrutiva' => $destrutiva,
            'migrations' => $migrations,
            'altera_regra_critica' => $critico,
            'regras_criticas' => $regras,
            'risco_probabilidade' => $risco['probabilidade'],
            'risco_impacto' => $risco['impacto'],
            'risco_nivel' => $risco['nivel'],
            'risco_justificativa' => 'Heurística: ' . implode('; ', $partes) . '.',
            'fonte_fatos' => 'git_local',
        ];
    }
}
