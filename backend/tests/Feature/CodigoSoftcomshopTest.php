<?php

namespace Tests\Feature;

use Src\Application\Codigo\Ports\RepositorioCodigoInterface;
use Src\Application\Codigo\UseCases\ColetarFatosCommit;
use Src\Domain\Shared\Exceptions\DomainException;
use Tests\Support\RepositorioGitTemporario;
use Tests\TestCase;

class CodigoSoftcomshopTest extends TestCase
{
    use RepositorioGitTemporario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarCodigoTemporario();
    }

    protected function tearDown(): void
    {
        $this->removerCodigoTemporario();
        parent::tearDown();
    }

    private function repo(): RepositorioCodigoInterface
    {
        return app(RepositorioCodigoInterface::class);
    }

    private function bloqueia(callable $acao, string $trecho = ''): void
    {
        try {
            $acao();
            $this->fail('Deveria ter sido bloqueado.');
        } catch (DomainException $e) {
            $this->assertStringContainsString($trecho, $e->getMessage());
        }
    }

    public function test_lista_repositorios_com_branch_e_ultimo_commit(): void
    {
        $r = $this->repo()->repositorios();
        $this->assertSame('softcomshop', $r[0]['alias']);
        $this->assertTrue($r[0]['existe']);
        $this->assertSame('main', $r[0]['branch']);
        $this->assertStringContainsString('104916', $r[0]['ultimo_commit']['mensagem']);
    }

    public function test_le_trecho_numerado_e_mascara_segredos(): void
    {
        $t = $this->repo()->lerArquivo('softcomshop', 'src/Foo.php', null, 2, 3)->toArray();
        $this->assertSame(2, $t['linha_inicio']);
        $this->assertSame(3, $t['linha_fim']);
        $this->assertSame('// caixa fechado', $t['linhas'][0]['texto']);
        $this->assertStringNotContainsString('segredo123', $t['linhas'][1]['texto']);
        $this->assertStringContainsString('****', $t['linhas'][1]['texto']);

        // leitura em um commit anterior
        $antigo = $this->repo()->lerArquivo('softcomshop', 'src/Foo.php', 'HEAD~1', 4, 4)->toArray();
        $this->assertStringContainsString('return 1', $antigo['linhas'][0]['texto']);
    }

    public function test_path_traversal_e_caminho_absoluto(): void
    {
        $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', '../../etc/passwd'), 'Caminho inválido');
        $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', 'src/../../x'), 'Caminho inválido');
        $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', '/etc/passwd'), 'Caminho inválido');
        $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', ':(top)src/Foo.php'), 'Caminho inválido');
        $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', "src/Foo.php\0"), 'Caminho inválido');
        $this->bloqueia(fn () => $this->repo()->buscar('total', 'softcomshop', '../..'), 'Caminho inválido');
    }

    public function test_symlink_para_fora_da_raiz(): void
    {
        symlink('/etc', $this->raizCodigo . '/link-etc');
        $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', 'link-etc/hostname'), 'fora da raiz');
        symlink($this->raizCodigo . '/.env', $this->raizCodigo . '/apelido.txt');
        $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', 'apelido.txt'), 'bloqueado');
    }

    public function test_arquivos_sensiveis_bloqueados(): void
    {
        foreach (['.env', '.env.local', 'clientes/dados.txt', 'chave.pem', 'a/b/cert.pfx', 'a/storage/log.txt', 'x/certs/ca.crt', 'auth.json'] as $caminho) {
            $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', $caminho), 'bloqueado');
            $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', $caminho, 'HEAD'), 'bloqueado');
        }
        // "clientes" só é bloqueado na raiz do repositório
        $this->assertFalse($this->repo()->bloqueado('resources/views/clientes/index.blade.php'));
        $this->assertTrue($this->repo()->bloqueado('clientes/x'));
    }

    public function test_refs_invalidas_e_inexistentes(): void
    {
        $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', 'src/Foo.php', '--output=/tmp/x'), 'Referência git inválida');
        $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', 'src/Foo.php', '-p'), 'Referência git inválida');
        $this->bloqueia(fn () => $this->repo()->lerArquivo('softcomshop', 'src/Foo.php', 'nao-existe'), 'não encontrada');
        $this->bloqueia(fn () => $this->repo()->mostrarCommit('softcomshop', '--stat'), 'Referência git inválida');
        $this->bloqueia(fn () => $this->repo()->log('softcomshop', null, null, null, 5, '--all'), 'Referência git inválida');
        $this->assertFileDoesNotExist('/tmp/x');
    }

    public function test_repositorio_desconhecido_e_codigo_nao_montado(): void
    {
        $this->bloqueia(fn () => $this->repo()->lerArquivo('outro', 'a'), 'desconhecido');
        config(['softcomshop.caminho' => '/caminho/que/nao/existe']);
        $this->bloqueia(fn () => $this->repo()->buscar('total'), 'não montado no container');
    }

    public function test_busca_ignora_arquivos_bloqueados_e_respeita_limite(): void
    {
        $r = $this->repo()->buscar('total', 'softcomshop', null, false, true, 50);
        $caminhos = array_map(fn ($x) => $x->caminho, $r);
        $this->assertContains('src/Foo.php', $caminhos);
        $this->assertContains('modulo-laravel/regras-de-negocio/total.md', $caminhos);
        $this->assertNotContains('clientes/dados.txt', $caminhos);
        $this->assertNotContains('chave.pem', $caminhos);

        $this->assertCount(1, $this->repo()->buscar('total', 'softcomshop', null, false, true, 1));
        $this->assertCount(1, $this->repo()->buscar('total', 'softcomshop', 'src', false, true, 10));
        // termo que parece opção do git é só texto
        $this->assertSame([], $this->repo()->buscar('--output=/tmp/y', 'softcomshop'));
        $this->assertFileDoesNotExist('/tmp/y');
        $this->bloqueia(fn () => $this->repo()->buscar('a'), 'de 2 a 200');
    }

    public function test_lista_arquivos_sem_os_bloqueados(): void
    {
        $arquivos = $this->repo()->listarArquivos('softcomshop');
        $this->assertContains('src/Foo.php', $arquivos);
        $this->assertNotContains('.env', $arquivos);
        $this->assertNotContains('clientes/dados.txt', $arquivos);
        $this->assertSame(['src/Foo.php'], $this->repo()->listarArquivos('softcomshop', 'src', 'Foo*'));
    }

    public function test_log_por_caso_e_commit_do_caso(): void
    {
        $achados = $this->repo()->commitsDoCaso(104916);
        $this->assertCount(1, $achados['commits']);
        $this->assertSame($this->shaDoCommit(), $achados['commits'][0]['sha']);
        $this->assertSame([], $this->repo()->commitsDoCaso(999)['commits']);
        // 10491 não casa com 104916 (prefixo exato do número)
        $this->assertSame([], $this->repo()->commitsDoCaso(10491)['commits']);

        $this->assertCount(2, $this->repo()->log('softcomshop'));
        $this->assertCount(1, $this->repo()->log('softcomshop', 'inicio'));
        $this->assertCount(1, $this->repo()->log('softcomshop', null, 'src/Database'));
    }

    public function test_show_do_commit_com_migration_destrutiva_e_risco(): void
    {
        $fatos = app(ColetarFatosCommit::class)->executar(104916);
        $this->assertCount(1, $fatos['commits']);
        $c = $fatos['commits'][0];
        $this->assertSame(2, $c['arquivos_qtde']);
        $this->assertTrue($c['tem_migration']);
        $this->assertTrue($c['migration_destrutiva']);
        $this->assertSame(['alterTable', 'dropColumn'], $c['migrations'][0]['operacoes']);
        $this->assertSame(3, $c['risco_impacto']);

        $show = $this->repo()->mostrarCommit('softcomshop', $this->shaDoCommit());
        $this->assertStringContainsString('dropColumn', $show['diff']);
        $this->assertStringNotContainsString('segredo123', $show['diff']);
        $this->assertFalse($show['truncado']);

        $limitado = $this->repo()->mostrarCommit('softcomshop', $this->shaDoCommit(), null, 10);
        $this->assertTrue($limitado['truncado']);

        $this->bloqueia(fn () => $this->repo()->mostrarCommit('softcomshop', $this->shaDoCommit(), '.env'), 'bloqueado');
    }

    public function test_sha_nao_encontrado_avisa_git_fetch(): void
    {
        $r = app(ColetarFatosCommit::class)->executar(null, 'softcomshop', str_repeat('a', 40));
        $this->assertSame([], $r['commits']);
        $this->assertStringContainsString('git fetch', implode(' ', $r['avisos']));
    }

    public function test_nada_e_escrito_no_repositorio(): void
    {
        $antes = $this->git(['status', '--porcelain']);
        $this->repo()->buscar('total', 'softcomshop');
        $this->repo()->mostrarCommit('softcomshop', 'HEAD');
        $this->assertSame($antes, $this->git(['status', '--porcelain']));
    }
}
