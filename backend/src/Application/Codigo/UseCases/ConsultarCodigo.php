<?php

namespace Src\Application\Codigo\UseCases;

use Src\Application\Codigo\Ports\RepositorioCodigoInterface;
use Src\Domain\Shared\Exceptions\DomainException;

/** Fachada de consulta ao código (busca, leitura, listagem, log, commit), compartilhada por REST e MCP. Os limites são aplicados na porta. */
final class ConsultarCodigo
{
    public function __construct(private readonly RepositorioCodigoInterface $codigo)
    {
    }

    public function repositorios(): array
    {
        return $this->codigo->repositorios();
    }

    public function buscar(string $termo, ?string $repositorio = null, ?string $caminho = null, bool $regex = false, bool $ignorarCaixa = true, int $limite = 50): array
    {
        $r = array_map(fn ($x) => $x->toArray(), $this->codigo->buscar($termo, $repositorio, $caminho, $regex, $ignorarCaixa, $limite));

        return ['total' => count($r), 'limite' => $limite, 'resultados' => $r,
            'aviso' => count($r) >= $limite ? 'Resultados limitados; refine o termo, o repositório ou o caminho.' : null];
    }

    public function arquivo(string $repositorio, string $caminho, ?string $ref = null, int $inicio = 1, ?int $fim = null): array
    {
        return $this->codigo->lerArquivo($repositorio, $caminho, $ref, $inicio, $fim)->toArray();
    }

    public function arquivos(string $repositorio, ?string $caminho = null, ?string $padrao = null, int $limite = 200): array
    {
        $a = $this->codigo->listarArquivos($repositorio, $caminho, $padrao, $limite);

        return ['total' => count($a), 'arquivos' => $a];
    }

    public function log(?string $repositorio = null, ?int $caso = null, ?string $caminho = null, ?string $desde = null, int $limite = 30, ?string $ref = null): array
    {
        if ($caso !== null) {
            $b = $this->codigo->commitsDoCaso($caso);
            $commits = array_values(array_filter($b['commits'], fn ($c) => $repositorio === null || $c['repositorio'] === $repositorio));

            return ['commits' => array_slice($commits, 0, max(1, $limite)), 'avisos' => $b['avisos']];
        }

        return ['commits' => $this->codigo->log($repositorio, null, $caminho, $desde, $limite, $ref), 'avisos' => []];
    }

    public function commit(string $repositorio, string $sha, ?string $caminho = null, int $maxLinhas = 600): array
    {
        if (trim($sha) === '') {
            throw new DomainException('Informe o sha do commit.');
        }

        return $this->codigo->mostrarCommit($repositorio, $sha, $caminho, $maxLinhas);
    }
}
