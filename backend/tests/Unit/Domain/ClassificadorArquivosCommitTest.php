<?php

namespace Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use Src\Domain\Codigo\Services\ClassificadorArquivosCommit;

class ClassificadorArquivosCommitTest extends TestCase
{
    private function classificador(): ClassificadorArquivosCommit
    {
        return new ClassificadorArquivosCommit(['pdv-laravel', 'nfenfce-laravel'], '/(Fiscal|Danfe|Desconto)/i');
    }

    public function test_detecta_migrations(): void
    {
        $c = $this->classificador();
        $this->assertTrue($c->ehMigration('pdv-laravel/src/Database/Migrations/2026_01_01_x.php'));
        $this->assertTrue($c->ehMigration('database/migrations/2026_01_01_x.php'));
        $this->assertTrue($c->ehMigration('scripts/ajuste.sql'));
        $this->assertFalse($c->ehMigration('pdv-laravel/src/Models/Venda.php'));
        $this->assertFalse($c->ehMigration('database/seeders/X.php'));
    }

    public function test_operacoes_da_migration_so_olham_o_up(): void
    {
        $c = $this->classificador();
        $nova = <<<'PHP'
            return new class extends Migration {
                public function up(): void { Schema::create('x', fn ($t) => $t->id()); }
                public function down(): void { Schema::dropIfExists('x'); }
            };
            PHP;
        $r = $c->operacoesMigration($nova, 'a/Migrations/x.php');
        $this->assertSame(['createTable'], $r['operacoes']);
        $this->assertFalse($r['destrutiva']);

        $destrutiva = <<<'PHP'
            public function up(): void { Schema::table('x', function ($t) { $t->dropColumn('y'); $t->renameColumn('a', 'b'); $t->string('c')->nullable()->change(); }); }
            public function down(): void {}
            PHP;
        $r = $c->operacoesMigration($destrutiva, 'a/Migrations/x.php');
        $this->assertEqualsCanonicalizing(['alterTable', 'dropColumn', 'renameColumn', 'change'], $r['operacoes']);
        $this->assertTrue($r['destrutiva']);

        $this->assertTrue($c->operacoesMigration('DROP TABLE x;', 'ajuste.sql')['destrutiva']);
        $this->assertTrue($c->operacoesMigration("public function up() { DB::statement('UPDATE x SET y = 1'); }", 'a/Migrations/x.php')['destrutiva']);
    }

    public function test_modulo_do_caminho(): void
    {
        $c = $this->classificador();
        $this->assertSame('pdv-laravel', $c->moduloDoCaminho('pdv-laravel/src/Venda.php', 'softcom-laravel'));
        $this->assertSame('softcom-laravel', $c->moduloDoCaminho('docs/leia.md', 'softcom-laravel'));
    }

    public function test_criticidade_por_modulo_termo_e_regras_de_negocio(): void
    {
        $c = $this->classificador();
        $this->assertStringContainsString('pdv-laravel', $c->motivoCritico('pdv-laravel/src/X.php', 'pdv-laravel'));
        $this->assertStringContainsString('Danfe', $c->motivoCritico('cliente-laravel/src/SoftcomDanfe.php', 'cliente-laravel'));
        $this->assertSame('Arquivo de regras de negócio', $c->motivoCritico('laravel/regras-de-negocio/x.md', 'laravel'));
        $this->assertNull($c->motivoCritico('cliente-laravel/src/Cadastro.php', 'cliente-laravel'));
        $this->assertFalse($c->ehCritico('cliente-laravel/src/Cadastro.php', 'cliente-laravel'));
    }

    public function test_faixas_de_risco(): void
    {
        $c = $this->classificador();
        $this->assertSame(['probabilidade' => 1, 'impacto' => 1, 'nivel' => 'baixo'], $c->risco(1, 10, false, false, false));
        $this->assertSame(['probabilidade' => 2, 'impacto' => 2, 'nivel' => 'medio'], $c->risco(6, 50, true, false, false));
        $this->assertSame(['probabilidade' => 1, 'impacto' => 3, 'nivel' => 'medio'], $c->risco(2, 20, false, false, true));
        $this->assertSame(['probabilidade' => 2, 'impacto' => 3, 'nivel' => 'alto'], $c->risco(8, 50, false, true, false));
        $this->assertSame(['probabilidade' => 3, 'impacto' => 3, 'nivel' => 'critico'], $c->risco(25, 100, true, false, true));
        $this->assertSame(3, $c->risco(2, 600, false, false, false)['probabilidade']);
        $this->assertSame(2, $c->risco(11, 5, false, false, false)['impacto']);
    }
}
