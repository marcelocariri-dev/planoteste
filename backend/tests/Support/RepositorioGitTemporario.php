<?php

namespace Tests\Support;

use Symfony\Component\Process\Process;

/**
 * Cria um "SoftcomShop" falso (repositório git) em storage/framework/testing, o ÚNICO lugar onde os testes escrevem,
 * e aponta config('softcomshop') para ele.
 */
trait RepositorioGitTemporario
{
    protected string $raizCodigo = '';

    protected function criarCodigoTemporario(): void
    {
        $this->raizCodigo = storage_path('framework/testing/softcomshop-' . bin2hex(random_bytes(4)));
        @mkdir($this->raizCodigo . '/src/Database/Migrations', 0777, true);
        @mkdir($this->raizCodigo . '/clientes', 0777, true);
        @mkdir($this->raizCodigo . '/modulo-laravel/regras-de-negocio', 0777, true);

        $escrever = fn (string $c, string $t) => file_put_contents("{$this->raizCodigo}/{$c}", $t);
        $escrever('src/Foo.php', "<?php\n// caixa fechado\n\$senha = 'segredo123';\nclass Foo { public function total() { return 1; } }\n");
        $escrever('.env', "DB_PASSWORD=supersecreto\n");
        $escrever('clientes/dados.txt', "dados de cliente total\n");
        $escrever('chave.pem', "-----BEGIN KEY----- total\n");
        $escrever('modulo-laravel/regras-de-negocio/total.md', "# Regra do total\n");
        $this->git(['init', '-q', '-b', 'main']);
        $this->git(['add', '-A']);
        $this->git(['commit', '-q', '-m', 'inicio do projeto']);

        $escrever('src/Database/Migrations/2026_12_03_000001_ajusta.php',
            "<?php\nreturn new class { public function up() { Schema::table('x', function (\$t) { \$t->dropColumn('y'); }); } public function down() {} };\n");
        $escrever('src/Foo.php', "<?php\n// caixa fechado\n\$senha = 'segredo123';\nclass Foo { public function total() { return 2; } }\n");
        $this->git(['add', '-A']);
        $this->git(['commit', '-q', '-m', '104916 - Ajusta total e remove coluna']);

        config([
            'softcomshop.caminho' => $this->raizCodigo,
            'softcomshop.repositorios' => ['softcomshop' => '.'],
            'softcomshop.modulos_criticos' => ['modulo-laravel'],
        ]);
    }

    protected function shaDoCommit(string $ref = 'HEAD'): string
    {
        return trim($this->git(['rev-parse', $ref]));
    }

    protected function removerCodigoTemporario(): void
    {
        if ($this->raizCodigo !== '' && is_dir($this->raizCodigo) && str_contains($this->raizCodigo, 'framework/testing/softcomshop-')) {
            (new Process(['rm', '-rf', $this->raizCodigo]))->run();
        }
    }

    protected function git(array $args): string
    {
        $p = new Process(['git', '-c', 'user.name=Teste', '-c', 'user.email=teste@example.com', '-C', $this->raizCodigo, ...$args], null, [
            'GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'safe.directory', 'GIT_CONFIG_VALUE_0' => '*',
        ]);
        $p->mustRun();

        return $p->getOutput();
    }
}
