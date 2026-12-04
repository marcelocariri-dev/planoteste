<?php

namespace Src\Application\Codigo\Ports;

use Src\Domain\Codigo\ValueObjects\FatosCommit;
use Src\Domain\Codigo\ValueObjects\ResultadoBusca;
use Src\Domain\Codigo\ValueObjects\TrechoCodigo;

/**
 * Acesso SOMENTE LEITURA ao código do SoftcomShop (git local). Toda entrada é validada;
 * violações lançam DomainException (viram erro 422 / isError no MCP).
 */
interface RepositorioCodigoInterface
{
    /** @return array<int, array{alias: string, caminho: string, existe: bool, branch: ?string, ultimo_commit: ?array}> */
    public function repositorios(): array;

    /** @return ResultadoBusca[] */
    public function buscar(string $termo, ?string $repositorio = null, ?string $pathspec = null, bool $regex = false, bool $ignorarCaixa = true, int $limite = 50): array;

    public function lerArquivo(string $repositorio, string $caminho, ?string $ref = null, int $inicio = 1, ?int $fim = null): TrechoCodigo;

    /** @return string[] caminhos versionados (git ls-files) */
    public function listarArquivos(string $repositorio, ?string $caminho = null, ?string $padrao = null, int $limite = 200): array;

    /** @return array<int, array{repositorio: string, sha: string, autor: string, data: string, mensagem: string}> */
    public function log(?string $repositorio = null, ?string $grep = null, ?string $caminho = null, ?string $desde = null, int $limite = 30, ?string $ref = null): array;

    /**
     * Commits cuja mensagem começa pelo número do caso do Flow, em todos os repositórios.
     *
     * @return array{commits: array<int, array{repositorio: string, sha: string, autor: string, data: string, mensagem: string}>, avisos: string[]}
     */
    public function commitsDoCaso(int $numero): array;

    public function existeCommit(string $repositorio, string $sha): bool;

    public function fatosCommit(string $repositorio, string $sha): FatosCommit;

    /** Conteúdo (até o limite) de um arquivo no commit, ou null se não existir. */
    public function conteudoNoCommit(string $repositorio, string $sha, string $caminho, int $maxBytes = 200000): ?string;

    /** @return array{repositorio: string, sha: string, mensagem: string, stat: string, arquivos: array, diff: string, truncado: bool} */
    public function mostrarCommit(string $repositorio, string $sha, ?string $caminho = null, int $maxLinhas = 600): array;
}
