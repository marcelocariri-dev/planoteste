<?php

namespace Src\Domain\Codigo\Services;

use Src\Domain\Shared\Enums\NivelRisco;

/**
 * Classifica arquivos de um commit: migration (e suas operações), módulo, criticidade e risco (P x I).
 * Puro e sem I/O: as regras vêm de config/softcomshop.php pelo construtor.
 */
final class ClassificadorArquivosCommit
{
    /**
     * @param string[] $modulosCriticos
     * @param string $termosCriticos regex (com delimitadores) aplicada ao nome do arquivo
     */
    public function __construct(
        private readonly array $modulosCriticos = [],
        private readonly string $termosCriticos = '',
    ) {
    }

    public static function dasConfiguracoes(): self
    {
        return new self((array) config('softcomshop.modulos_criticos', []), (string) config('softcomshop.termos_criticos', ''));
    }

    public function ehMigration(string $caminho): bool
    {
        return (bool) preg_match('#(^|/)(database|Database)/(migrations|Migrations)/[^/]+\.php$#', $caminho)
            || (bool) preg_match('/\.sql$/i', $caminho);
    }

    /**
     * Detecta as operações de uma migration (só o método up() em arquivos PHP).
     *
     * @return array{operacoes: string[], destrutiva: bool}
     */
    public function operacoesMigration(string $conteudo, string $caminho = ''): array
    {
        $ehSql = (bool) preg_match('/\.sql$/i', $caminho);
        $codigo = $ehSql ? $conteudo : $this->corpoDoUp($conteudo);

        $ops = [];
        $destrutiva = false;
        $regras = $ehSql
            ? [
                '/\bCREATE\s+TABLE\b/i' => ['createTable', false],
                '/\bALTER\s+TABLE\b/i' => ['alterTable', false],
                '/\bDROP\s+(TABLE|COLUMN|INDEX|DATABASE)\b/i' => ['drop', true],
                '/\bRENAME\b/i' => ['rename', true],
                '/\bTRUNCATE\b/i' => ['truncate', true],
                '/\bUPDATE\s+\S+\s+SET\b/i' => ['update', true],
                '/\bDELETE\s+FROM\b/i' => ['delete', true],
            ]
            : [
                '/Schema::create\s*\(/' => ['createTable', false],
                '/Schema::(connection\([^)]*\)->)?table\s*\(/' => ['alterTable', false],
                '/Schema::(connection\([^)]*\)->)?(drop|dropIfExists)\s*\(/' => ['dropTable', true],
                '/Schema::rename\s*\(/' => ['renameTable', true],
                '/->dropColumn\s*\(|\bdropColumn\s*\(/' => ['dropColumn', true],
                '/->renameColumn\s*\(|\brenameColumn\s*\(/' => ['renameColumn', true],
                '/->change\s*\(\s*\)/' => ['change', true],
                '/->(dropForeign|dropIndex|dropUnique|dropPrimary)\s*\(/' => ['dropIndice', false],
                '/DB::(statement|unprepared)\s*\(/' => ['sql', false],
                '/DB::(update|delete)\s*\(|->(update|delete)\s*\(\s*(\[|\))/' => ['dmlEmMassa', true],
            ];

        foreach ($regras as $regex => [$nome, $destrutivo]) {
            if (preg_match($regex, $codigo)) {
                $ops[] = $nome;
                $destrutiva = $destrutiva || $destrutivo;
            }
        }
        // DB::statement com DROP/RENAME/TRUNCATE/UPDATE/DELETE também é destrutivo
        if (! $ehSql && preg_match('/DB::(statement|unprepared)\s*\(.*\b(DROP|RENAME|TRUNCATE|UPDATE|DELETE)\b/is', $codigo)) {
            $destrutiva = true;
        }

        return ['operacoes' => $ops, 'destrutiva' => $destrutiva];
    }

    /** Primeiro segmento "*-laravel" do caminho, ou o alias do repositório. */
    public function moduloDoCaminho(string $caminho, string $aliasRepositorio): string
    {
        foreach (explode('/', ltrim($caminho, '/')) as $segmento) {
            if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*-laravel$/i', $segmento)) {
                return $segmento;
            }
        }

        return $aliasRepositorio;
    }

    /** @return string|null motivo (null = não crítico) */
    public function motivoCritico(string $caminho, string $modulo): ?string
    {
        if (str_contains($caminho, 'regras-de-negocio/')) {
            return 'Arquivo de regras de negócio';
        }
        if (in_array($modulo, $this->modulosCriticos, true)) {
            return "Módulo crítico ({$modulo})";
        }
        if ($this->termosCriticos !== '' && @preg_match($this->termosCriticos, basename($caminho), $m) === 1) {
            return 'Termo crítico no nome do arquivo (' . $m[1] . ')';
        }

        return null;
    }

    public function ehCritico(string $caminho, string $modulo): bool
    {
        return $this->motivoCritico($caminho, $modulo) !== null;
    }

    /**
     * Impacto: 3 se crítico ou migration destrutiva; 2 se tem migration ou mais de 10 arquivos; senão 1.
     * Probabilidade: 3 se mais de 20 arquivos ou mais de 500 linhas; 2 se 5 a 20 arquivos ou mais de 100 linhas; senão 1.
     *
     * @return array{probabilidade: int, impacto: int, nivel: string}
     */
    public function risco(int $arquivos, int $linhas, bool $temMigration, bool $destrutiva, bool $critico): array
    {
        $impacto = ($critico || $destrutiva) ? 3 : (($temMigration || $arquivos > 10) ? 2 : 1);
        $probabilidade = ($arquivos > 20 || $linhas > 500) ? 3 : (($arquivos >= 5 || $linhas > 100) ? 2 : 1);

        return [
            'probabilidade' => $probabilidade,
            'impacto' => $impacto,
            'nivel' => NivelRisco::calcular($probabilidade, $impacto)->value,
        ];
    }

    private function corpoDoUp(string $conteudo): string
    {
        if (preg_match('/function\s+up\s*\(/', $conteudo, $m, PREG_OFFSET_CAPTURE)) {
            $inicio = $m[0][1];
            $fim = preg_match('/function\s+down\s*\(/', $conteudo, $d, PREG_OFFSET_CAPTURE, $inicio) ? $d[0][1] : strlen($conteudo);

            return substr($conteudo, $inicio, max(0, $fim - $inicio));
        }

        return $conteudo;
    }
}
