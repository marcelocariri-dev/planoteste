<?php

namespace Src\Infrastructure\Codigo;

use DateTimeImmutable;
use SplFileObject;
use Src\Application\Codigo\Ports\RepositorioCodigoInterface;
use Src\Domain\Codigo\ValueObjects\FatosCommit;
use Src\Domain\Codigo\ValueObjects\ResultadoBusca;
use Src\Domain\Codigo\ValueObjects\TrechoCodigo;
use Src\Domain\Shared\Exceptions\DomainException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Leitura do código do SoftcomShop via git local (somente leitura).
 *
 * Segurança: processos com array de argumentos (sem shell) e timeout; só comandos de leitura (grep, ls-files, log, show,
 * rev-parse, rev-list, branch --contains); refs validadas; caminhos sem "..", absolutos ou pathspec mágico, sempre dentro
 * da raiz do repositório (realpath, bloqueia symlink para fora) e fora da lista de bloqueados; trechos com segredos mascarados.
 */
final class RepositorioCodigoGit implements RepositorioCodigoInterface
{
    private const REGEX_REF = '/^(?!-)[A-Za-z0-9._\/~^-]{1,120}$/';

    // ------------------------------------------------------------------ configuração

    private function raiz(): string
    {
        $caminho = (string) config('softcomshop.caminho');
        $real = $caminho !== '' ? realpath($caminho) : false;
        if ($real === false || ! is_dir($real) || count(array_diff(scandir($real) ?: [], ['.', '..'])) === 0) {
            throw new DomainException('Código do SoftcomShop não montado no container (veja docker-compose).');
        }

        return $real;
    }

    private function limite(string $chave): int
    {
        return (int) config("softcomshop.limites.{$chave}");
    }

    /** @return array<string, string> alias => caminho absoluto (apenas repositórios existentes) */
    private function reposDisponiveis(): array
    {
        $raiz = $this->raiz();
        $lista = [];
        foreach ((array) config('softcomshop.repositorios') as $alias => $relativo) {
            $dir = realpath($relativo === '.' ? $raiz : $raiz . '/' . $relativo);
            if ($dir !== false && str_starts_with($dir . '/', $raiz . '/') && file_exists($dir . '/.git')) {
                $lista[$alias] = $dir;
            }
        }

        return $lista;
    }

    private function raizDoRepo(string $alias): string
    {
        $aliases = array_keys((array) config('softcomshop.repositorios'));
        if (! in_array($alias, $aliases, true)) {
            throw new DomainException(sprintf('Repositório "%s" desconhecido. Disponíveis: %s.', $alias, implode(', ', $aliases)));
        }

        return $this->reposDisponiveis()[$alias]
            ?? throw new DomainException("Repositório \"{$alias}\" não está disponível no código montado.");
    }

    // ------------------------------------------------------------------ validações

    /** Resolve e valida uma ref (sha, branch, tag) para o sha completo do commit. */
    private function resolverRef(string $repoRaiz, string $ref): string
    {
        if (! preg_match(self::REGEX_REF, $ref)) {
            throw new DomainException('Referência git inválida. Use um sha ou nome de branch/tag (letras, números, . _ / ~ ^ -).');
        }
        $p = $this->executar($repoRaiz, ['rev-parse', '--verify', '--quiet', '--end-of-options', $ref . '^{commit}']);
        $sha = trim($p->getOutput());
        if (! $p->isSuccessful() || ! preg_match('/^[0-9a-f]{40}$/', $sha)) {
            throw new DomainException("Referência \"{$ref}\" não encontrada neste repositório. Se o commit é novo, rode git fetch no host (o container é somente leitura).");
        }

        return $sha;
    }

    /** Validação textual do caminho relativo (sem acessar o disco). */
    private function validarCaminhoTexto(string $caminho): string
    {
        if (str_contains($caminho, "\0")) {
            throw new DomainException('Caminho inválido: caractere nulo.');
        }
        $caminho = str_replace('\\', '/', trim($caminho));
        if ($caminho === '' || str_starts_with($caminho, '/') || str_starts_with($caminho, ':')
            || preg_match('#(^|/)\.\.(/|$)#', $caminho) || preg_match('#^[A-Za-z]:#', $caminho) || str_contains($caminho, "\n")) {
            throw new DomainException('Caminho inválido: use um caminho relativo à raiz do repositório, sem "..", sem "/" inicial e sem pathspec mágico.');
        }
        if (str_starts_with($caminho, './')) {
            $caminho = substr($caminho, 2);
        }
        $caminho = preg_replace('#/{2,}#', '/', $caminho);
        if ($caminho === '' || $this->bloqueado($caminho)) {
            throw new DomainException('Acesso bloqueado: este caminho contém dados sensíveis (clientes, .env, certificados, storage, chaves).');
        }

        return rtrim($caminho, '/');
    }

    /** Valida o caminho e, para leitura do disco, confere que o realpath continua dentro da raiz do repositório. */
    private function validarCaminhoNoDisco(string $repoRaiz, string $caminho): string
    {
        $caminho = $this->validarCaminhoTexto($caminho);
        $real = realpath($repoRaiz . '/' . $caminho);
        if ($real === false) {
            throw new DomainException("Arquivo \"{$caminho}\" não encontrado no repositório.");
        }
        if (! str_starts_with($real, $repoRaiz . '/')) {
            throw new DomainException('Caminho fora da raiz do repositório.');
        }
        // o destino final (após symlinks) também não pode ser sensível
        $relativoReal = substr($real, strlen($repoRaiz) + 1);
        if ($this->bloqueado($relativoReal)) {
            throw new DomainException('Acesso bloqueado: este caminho contém dados sensíveis (clientes, .env, certificados, storage, chaves).');
        }

        return $caminho;
    }

    /**
     * Regras de bloqueio (config softcomshop.bloqueados):
     *  - "/pasta/": pasta na raiz do repositório; "pasta/": pasta em qualquer nível;
     *  - "nome": nome de arquivo exato (".env" também bloqueia ".env.local" etc.); com "*" ou "?": glob no nome do arquivo.
     */
    public function bloqueado(string $caminho): bool
    {
        $caminho = ltrim(str_replace('\\', '/', $caminho), '/');
        $segmentos = explode('/', $caminho);
        $nome = end($segmentos);

        foreach ((array) config('softcomshop.bloqueados') as $regra) {
            $regra = (string) $regra;
            if (str_ends_with($regra, '/')) {
                $dir = trim($regra, '/');
                if (str_starts_with($regra, '/')) {
                    if ($segmentos[0] === $dir) {
                        return true;
                    }
                } elseif (in_array($dir, array_slice($segmentos, 0, -1), true) || ($segmentos[0] === $dir)) {
                    return true;
                }
                continue;
            }
            if (strpbrk($regra, '*?[') !== false) {
                if (fnmatch($regra, $nome, FNM_CASEFOLD)) {
                    return true;
                }
            } elseif (str_starts_with($regra, '.env')) {
                if (str_starts_with($nome, $regra)) {
                    return true;
                }
            } elseif (strcasecmp($nome, $regra) === 0) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ execução do git

    /** @return array<string, string> */
    private function ambiente(): array
    {
        return [
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_OPTIONAL_LOCKS' => '0',
            'GIT_CONFIG_COUNT' => '2',
            'GIT_CONFIG_KEY_0' => 'safe.directory',
            'GIT_CONFIG_VALUE_0' => '*',
            'GIT_CONFIG_KEY_1' => 'core.fsmonitor',
            'GIT_CONFIG_VALUE_1' => 'false',
            'GIT_PAGER' => 'cat',
            'LC_ALL' => 'C.UTF-8',
        ];
    }

    private function novoProcesso(string $repoRaiz, array $args): Process
    {
        $p = new Process(['git', '--no-optional-locks', '--no-pager', '-C', $repoRaiz, ...$args], null, $this->ambiente());
        $p->setTimeout($this->limite('timeout'));

        return $p;
    }

    private function executar(string $repoRaiz, array $args): Process
    {
        $p = $this->novoProcesso($repoRaiz, $args);
        try {
            $p->run();
        } catch (ProcessTimedOutException) {
            throw new DomainException('Tempo limite excedido ao consultar o código (' . $this->limite('timeout') . 's). Refine a busca (repositório/caminho).');
        }

        return $p;
    }

    /**
     * Lê a saída linha a linha e para (matando o processo) quando $porLinha devolver false.
     *
     * @param callable(string): bool $porLinha
     */
    private function transmitir(string $repoRaiz, array $args, callable $porLinha): Process
    {
        $p = $this->novoProcesso($repoRaiz, $args);
        $resto = '';
        try {
            $p->start();
            foreach ($p as $tipo => $dados) {
                if ($tipo !== Process::OUT) {
                    continue;
                }
                $resto .= $dados;
                while (($pos = strpos($resto, "\n")) !== false) {
                    $linha = substr($resto, 0, $pos);
                    $resto = substr($resto, $pos + 1);
                    if ($porLinha(rtrim($linha, "\r")) === false) {
                        $p->stop(0);

                        return $p;
                    }
                }
            }
            if ($resto !== '') {
                $porLinha($resto);
            }
        } catch (ProcessTimedOutException) {
            $p->stop(0);
            throw new DomainException('Tempo limite excedido ao consultar o código (' . $this->limite('timeout') . 's). Refine a busca (repositório/caminho).');
        }

        return $p;
    }

    private function mascarar(string $texto): string
    {
        return preg_replace(
            '/((?:["\']?)[\w-]*(?:password|passwd|senha|secret|token|api[_-]?key)[\w-]*(?:["\']?)\s*(?:=>|=|:)\s*)(["\']?)([^\s"\',;)]+)(["\']?)/i',
            '$1$2****$4',
            $texto,
        ) ?? $texto;
    }

    private function utf8(string $texto): string
    {
        return mb_check_encoding($texto, 'UTF-8') ? $texto : mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1');
    }

    // ------------------------------------------------------------------ porta

    public function repositorios(): array
    {
        $disponiveis = $this->reposDisponiveis();
        $lista = [];
        foreach ((array) config('softcomshop.repositorios') as $alias => $relativo) {
            $dir = $disponiveis[$alias] ?? null;
            $item = ['alias' => $alias, 'caminho' => $relativo, 'existe' => $dir !== null, 'branch' => null, 'ultimo_commit' => null];
            if ($dir !== null) {
                try {
                    $b = $this->executar($dir, ['rev-parse', '--abbrev-ref', 'HEAD']);
                    $item['branch'] = $b->isSuccessful() ? trim($b->getOutput()) : null;
                    $l = $this->executar($dir, ['log', '-1', '--format=%h%x1f%an%x1f%aI%x1f%s']);
                    if ($l->isSuccessful() && trim($l->getOutput()) !== '') {
                        [$sha, $autor, $data, $msg] = array_pad(explode("\x1f", trim($l->getOutput())), 4, '');
                        $item['ultimo_commit'] = ['sha' => $sha, 'autor' => $this->utf8($autor), 'data' => $data, 'mensagem' => $this->utf8($msg)];
                    }
                } catch (DomainException) {
                    // repositório lento: devolve sem detalhes
                }
            }
            $lista[] = $item;
        }

        return $lista;
    }

    public function buscar(string $termo, ?string $repositorio = null, ?string $pathspec = null, bool $regex = false, bool $ignorarCaixa = true, int $limite = 50): array
    {
        $termo = trim($termo);
        if (mb_strlen($termo) < 2 || mb_strlen($termo) > 200 || str_contains($termo, "\0")) {
            throw new DomainException('O termo de busca deve ter de 2 a 200 caracteres.');
        }
        $limite = max(1, min($limite, $this->limite('max_resultados')));
        $spec = $pathspec !== null && trim($pathspec) !== '' ? $this->validarCaminhoTexto($pathspec) : null;

        $repos = $repositorio !== null ? [$repositorio => $this->raizDoRepo($repositorio)] : $this->reposDisponiveis();
        if ($repos === []) {
            throw new DomainException('Código do SoftcomShop não montado no container (veja docker-compose).');
        }

        $resultados = [];
        foreach ($repos as $alias => $dir) {
            if (count($resultados) >= $limite) {
                break;
            }
            $args = ['grep', '-n', '-I', '--no-color'];
            $ignorarCaixa && $args[] = '-i';
            $args[] = $regex ? '-E' : '-F';
            array_push($args, '-e', $termo, 'HEAD', '--'); // termo vai em -e (nunca vira opção); --end-of-options não é aceito pelo git grep <= 2.43
            $spec !== null && $args[] = ':(literal)' . $spec;

            try {
                $this->transmitir($dir, $args, function (string $linha) use (&$resultados, $alias, $limite): bool {
                    if (! preg_match('/^HEAD:(.+?):(\d+):(.*)$/s', $linha, $m) || $this->bloqueado($m[1])) {
                        return true;
                    }
                    $resultados[] = new ResultadoBusca($alias, $m[1], (int) $m[2], mb_substr($this->mascarar($this->utf8($m[3])), 0, 400));

                    return count($resultados) < $limite;
                });
            } catch (DomainException $e) {
                if ($repositorio !== null) {
                    throw $e;
                }
                // busca em todos: um repositório lento não derruba os demais
            }
        }

        return $resultados;
    }

    public function lerArquivo(string $repositorio, string $caminho, ?string $ref = null, int $inicio = 1, ?int $fim = null): TrechoCodigo
    {
        $dir = $this->raizDoRepo($repositorio);
        $maxLinhas = $this->limite('max_linhas_arquivo');
        $inicio = max(1, $inicio);
        $fim = $fim === null ? $inicio + $maxLinhas - 1 : max($inicio, $fim);
        $truncado = false;
        if ($fim - $inicio + 1 > $maxLinhas) {
            $fim = $inicio + $maxLinhas - 1;
            $truncado = true;
        }

        $linhas = [];
        $total = 0;

        if ($ref !== null && trim($ref) !== '') {
            $caminho = $this->validarCaminhoTexto($caminho);
            $sha = $this->resolverRef($dir, trim($ref));
            $n = 0;
            $binario = false;
            $p = $this->transmitir($dir, ['show', '--end-of-options', "{$sha}:{$caminho}"], function (string $linha) use (&$n, &$linhas, &$binario, $inicio, $fim): bool {
                if ($n === 0 && str_contains($linha, "\0")) {
                    $binario = true;

                    return false;
                }
                $n++;
                if ($n >= $inicio && $n <= $fim) {
                    $linhas[] = ['numero' => $n, 'texto' => mb_substr($this->mascarar($this->utf8($linha)), 0, 1000)];
                }

                return $n <= $fim;
            });
            if ($binario) {
                throw new DomainException("\"{$caminho}\" é um arquivo binário.");
            }
            if ($n === 0 && ! $p->isSuccessful()) {
                throw new DomainException("Arquivo \"{$caminho}\" não existe em {$ref}.");
            }
            $total = $p->isRunning() || $n > $fim ? 0 : $n; // total só é conhecido se o arquivo foi lido até o fim
        } else {
            $caminho = $this->validarCaminhoNoDisco($dir, $caminho);
            $real = realpath($dir . '/' . $caminho);
            if (! is_file($real)) {
                throw new DomainException("\"{$caminho}\" não é um arquivo.");
            }
            $tamanho = filesize($real);
            $arquivo = new SplFileObject($real, 'r');
            $amostra = (string) $arquivo->fread(8000);
            if (str_contains($amostra, "\0")) {
                throw new DomainException("\"{$caminho}\" é um arquivo binário.");
            }
            $arquivo->rewind();
            $arquivo->seek($inicio - 1);
            for ($n = $inicio; $n <= $fim && ! $arquivo->eof(); $n++) {
                $texto = rtrim((string) $arquivo->current(), "\r\n");
                if ($arquivo->eof() && $texto === '') {
                    break;
                }
                $linhas[] = ['numero' => $n, 'texto' => mb_substr($this->mascarar($this->utf8($texto)), 0, 1000)];
                $arquivo->next();
            }
            if ($tamanho <= $this->limite('max_bytes_arquivo')) {
                $arquivo->seek(PHP_INT_MAX);
                $total = $arquivo->key() + ($tamanho > 0 && ! str_ends_with((string) file_get_contents($real, false, null, max(0, $tamanho - 1), 1), "\n") ? 1 : 0);
            }
        }

        if ($linhas === []) {
            throw new DomainException("O arquivo não tem a linha {$inicio}" . ($total ? " (total: {$total} linhas)." : '.'));
        }

        return new TrechoCodigo($repositorio, $caminho, $ref, $linhas[0]['numero'], end($linhas)['numero'], $total, $linhas, $truncado);
    }

    public function listarArquivos(string $repositorio, ?string $caminho = null, ?string $padrao = null, int $limite = 200): array
    {
        $dir = $this->raizDoRepo($repositorio);
        $limite = max(1, min($limite, $this->limite('max_resultados') * 5));
        $spec = $caminho !== null && trim($caminho) !== '' ? $this->validarCaminhoTexto($caminho) : null;
        $padrao = $padrao !== null && trim($padrao) !== '' ? trim($padrao) : null;
        if ($padrao !== null && (strlen($padrao) > 120 || str_contains($padrao, "\0"))) {
            throw new DomainException('Padrão inválido.');
        }

        $args = ['ls-files', '--'];
        $spec !== null && $args[] = ':(literal)' . $spec;

        $arquivos = [];
        $this->transmitir($dir, $args, function (string $linha) use (&$arquivos, $padrao, $limite): bool {
            if ($linha === '' || $this->bloqueado($linha)) {
                return true;
            }
            if ($padrao !== null && ! fnmatch($padrao, $linha, FNM_CASEFOLD) && ! fnmatch($padrao, basename($linha), FNM_CASEFOLD)) {
                return true;
            }
            $arquivos[] = $this->utf8($linha);

            return count($arquivos) < $limite;
        });

        return $arquivos;
    }

    public function log(?string $repositorio = null, ?string $grep = null, ?string $caminho = null, ?string $desde = null, int $limite = 30, ?string $ref = null): array
    {
        $extra = [];
        if ($grep !== null && trim($grep) !== '') {
            $extra[] = '--fixed-strings';
            $extra[] = '--grep=' . trim($grep);
        }

        return $this->logGeral($repositorio, $extra, $caminho, $desde, $limite, $ref);
    }

    /** @param string[] $extra opções adicionais já seguras */
    private function logGeral(?string $repositorio, array $extra, ?string $caminho, ?string $desde, int $limite, ?string $ref): array
    {
        $limite = max(1, min($limite, 200));
        if ($desde !== null && $desde !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            throw new DomainException('A data "desde" deve estar no formato AAAA-MM-DD.');
        }
        $spec = $caminho !== null && trim($caminho) !== '' ? $this->validarCaminhoTexto($caminho) : null;

        $repos = $repositorio !== null ? [$repositorio => $this->raizDoRepo($repositorio)] : $this->reposDisponiveis();
        $commits = [];
        foreach ($repos as $alias => $dir) {
            $args = ['log', '--format=%H%x1f%an%x1f%aI%x1f%s', '-n', (string) $limite];
            if ($ref !== null && trim($ref) !== '') {
                $args[] = $this->resolverRef($dir, trim($ref));
            } else {
                $args[] = '--all';
            }
            array_push($args, ...$extra);
            ($desde !== null && $desde !== '') && $args[] = '--since=' . $desde;
            $args[] = '--';
            $spec !== null && $args[] = ':(literal)' . $spec;

            $p = $this->executar($dir, $args);
            if (! $p->isSuccessful()) {
                if ($repositorio !== null) {
                    throw new DomainException('Falha ao ler o histórico: ' . trim($p->getErrorOutput()));
                }
                continue;
            }
            foreach (array_filter(explode("\n", $p->getOutput())) as $linha) {
                [$sha, $autor, $data, $msg] = array_pad(explode("\x1f", $linha), 4, '');
                $commits[] = ['repositorio' => $alias, 'sha' => $sha, 'autor' => $this->utf8($autor), 'data' => $data, 'mensagem' => $this->utf8($msg)];
            }
        }

        usort($commits, fn ($a, $b) => strcmp($b['data'], $a['data']));

        return array_slice($commits, 0, $limite);
    }

    public function commitsDoCaso(int $numero): array
    {
        if ($numero <= 0) {
            throw new DomainException('Número de caso inválido.');
        }
        $avisos = [];
        $commits = [];
        foreach (array_keys($this->reposDisponiveis()) as $alias) {
            try {
                $commits = array_merge($commits, $this->logGeral($alias, ['-E', '--grep=^#?' . $numero . '([^0-9]|$)'], null, null, 50, null));
            } catch (DomainException $e) {
                $avisos[] = "{$alias}: " . $e->getMessage();
            }
        }

        return ['commits' => $commits, 'avisos' => $avisos];
    }

    public function existeCommit(string $repositorio, string $sha): bool
    {
        try {
            $this->resolverRef($this->raizDoRepo($repositorio), $sha);

            return true;
        } catch (DomainException $e) {
            if (str_contains($e->getMessage(), 'inválida') || str_contains($e->getMessage(), 'desconhecido')) {
                throw $e;
            }

            return false;
        }
    }

    public function fatosCommit(string $repositorio, string $sha): FatosCommit
    {
        $dir = $this->raizDoRepo($repositorio);
        $completo = $this->resolverRef($dir, $sha);

        $cab = $this->executar($dir, ['show', '-s', '--format=%an%x1f%aI%x1f%s', $completo]);
        [$autor, $data, $msg] = array_pad(explode("\x1f", trim($cab->getOutput())), 3, '');

        $pais = trim($this->executar($dir, ['rev-list', '--parents', '-n', '1', $completo])->getOutput());
        $base = count(explode(' ', $pais)) > 2 ? [$completo . '^1', $completo] : null; // merge: compara com o 1º pai
        $comando = fn (string $opcao) => $base !== null
            ? ['diff', '--no-renames', $opcao, ...$base, '--']
            : ['show', '--format=', '--no-renames', $opcao, $completo, '--'];

        $status = [];
        foreach (array_filter(explode("\n", $this->executar($dir, $comando('--name-status'))->getOutput())) as $linha) {
            [$st, $caminho] = array_pad(explode("\t", $linha, 2), 2, '');
            $status[$caminho] = substr($st, 0, 1);
        }

        $arquivos = [];
        $adds = $dels = $total = 0;
        foreach (array_filter(explode("\n", $this->executar($dir, $comando('--numstat'))->getOutput())) as $linha) {
            [$a, $r, $caminho] = array_pad(explode("\t", $linha, 3), 3, '');
            if ($caminho === '' || $this->bloqueado($caminho)) {
                continue;
            }
            $total++;
            $adds += (int) $a;
            $dels += (int) $r;
            if (count($arquivos) < $this->limite('max_arquivos_commit')) {
                $arquivos[] = ['caminho' => $this->utf8($caminho), 'status' => $status[$caminho] ?? 'M', 'adicionadas' => (int) $a, 'removidas' => (int) $r];
            }
        }

        $branches = [];
        try {
            $this->transmitir($dir, ['branch', '-a', '--contains', $completo, '--format=%(refname:short)'], function (string $l) use (&$branches): bool {
                $branches[] = trim($l);

                return count($branches) < 8;
            });
        } catch (DomainException) {
            // opcional
        }

        return new FatosCommit($repositorio, $completo, $this->utf8($autor), $data !== '' ? new DateTimeImmutable($data) : null, $this->utf8($msg),
            $arquivos, array_values(array_filter($branches)), $total, $adds, $dels, $total > count($arquivos));
    }

    public function conteudoNoCommit(string $repositorio, string $sha, string $caminho, int $maxBytes = 200000): ?string
    {
        $dir = $this->raizDoRepo($repositorio);
        $completo = $this->resolverRef($dir, $sha);
        $caminho = $this->validarCaminhoTexto($caminho);

        $p = $this->executar($dir, ['show', '--end-of-options', "{$completo}:{$caminho}"]);
        if (! $p->isSuccessful()) {
            return null;
        }

        return substr($p->getOutput(), 0, $maxBytes);
    }

    public function mostrarCommit(string $repositorio, string $sha, ?string $caminho = null, int $maxLinhas = 600): array
    {
        $dir = $this->raizDoRepo($repositorio);
        $completo = $this->resolverRef($dir, $sha);
        $maxLinhas = max(10, min($maxLinhas, $this->limite('max_linhas_diff')));
        $fatos = $this->fatosCommit($repositorio, $completo);

        $spec = [];
        if ($caminho !== null && trim($caminho) !== '') {
            $spec[] = ':(literal)' . $this->validarCaminhoTexto($caminho);
        } else {
            $spec[] = '.';
            $nomes = $this->executar($dir, ['show', '--format=', '--name-only', '--no-renames', $completo, '--'])->getOutput();
            foreach (array_filter(explode("\n", $nomes)) as $f) {
                if ($f !== '' && $this->bloqueado($f)) {
                    $spec[] = ':(exclude,literal)' . $f;
                }
            }
        }

        $stat = $this->executar($dir, ['show', '--format=', '--stat=120', '--no-renames', $completo, '--', ...$spec]);
        $linhas = [];
        $truncado = false;
        $this->transmitir($dir, ['show', '--format=', '--no-renames', '-p', $completo, '--', ...$spec], function (string $l) use (&$linhas, &$truncado, $maxLinhas): bool {
            if (count($linhas) >= $maxLinhas) {
                $truncado = true;

                return false;
            }
            $linhas[] = mb_substr($this->mascarar($this->utf8($l)), 0, 600);

            return true;
        });
        if ($truncado) {
            $linhas[] = '[truncado]';
        }

        return [
            'repositorio' => $repositorio,
            'sha' => $completo,
            'autor' => $fatos->autor,
            'data' => $fatos->data?->format(DATE_ATOM),
            'mensagem' => $fatos->mensagem,
            'stat' => $this->utf8(trim($stat->getOutput())),
            'arquivos' => $fatos->arquivos,
            'diff' => implode("\n", $linhas),
            'truncado' => $truncado,
        ];
    }
}
