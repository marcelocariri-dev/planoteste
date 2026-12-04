<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ChamaFerramentasMcp;
use Tests\Support\RepositorioGitTemporario;
use Tests\TestCase;

class CodigoApiTest extends TestCase
{
    use RefreshDatabase;
    use ChamaFerramentasMcp;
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

    public function test_endpoints_de_leitura_do_codigo(): void
    {
        $this->getJson('/api/codigo/repositorios')->assertOk()->assertJsonPath('data.0.alias', 'softcomshop')->assertJsonPath('data.0.existe', true);

        $this->getJson('/api/codigo/buscar?termo=total&repositorio=softcomshop&limite=5')->assertOk()
            ->assertJsonPath('data.limite', 5)->assertJsonStructure(['data' => ['total', 'resultados' => [['repositorio', 'caminho', 'linha', 'texto']]]]);
        $this->getJson('/api/codigo/buscar?termo=a')->assertStatus(422);
        $this->getJson('/api/codigo/buscar?termo=total&repositorio=nao')->assertStatus(422);

        $this->getJson('/api/codigo/arquivo?repositorio=softcomshop&caminho=src/Foo.php&inicio=1&fim=2')->assertOk()
            ->assertJsonPath('data.linhas.0.numero', 1)->assertJsonCount(2, 'data.linhas');
        $this->getJson('/api/codigo/arquivo?repositorio=softcomshop&caminho=../../etc/passwd')->assertStatus(422);
        $this->getJson('/api/codigo/arquivo?repositorio=softcomshop&caminho=.env')->assertStatus(422);
        $this->getJson('/api/codigo/arquivo?repositorio=softcomshop&caminho=src/Foo.php&ref=--output=/tmp/x')->assertStatus(422);

        $this->getJson('/api/codigo/arquivos?repositorio=softcomshop&caminho=src')->assertOk()->assertJsonPath('data.arquivos.0', 'src/Database/Migrations/2026_12_03_000001_ajusta.php');
        $this->getJson('/api/codigo/log?repositorio=softcomshop&caso=104916')->assertOk()->assertJsonCount(1, 'data.commits');
        $this->getJson('/api/codigo/log?repositorio=softcomshop&limite=1')->assertOk()->assertJsonCount(1, 'data.commits');

        $sha = $this->shaDoCommit();
        $this->getJson("/api/codigo/commit?repositorio=softcomshop&sha={$sha}")->assertOk()->assertJsonPath('data.sha', $sha)->assertJsonPath('data.truncado', false);
        $this->getJson('/api/codigo/commit?repositorio=softcomshop&sha=nao-existe')->assertStatus(422);
    }

    public function test_commit_local_e_analise_com_git_prevalecendo_sobre_a_ia(): void
    {
        $r = $this->importarVersao();
        $casoFlowId = (int) \DB::table('casos_flow')->where('numero', 104916)->value('id');
        $sha = $this->shaDoCommit();

        $this->getJson("/api/casos-flow/{$casoFlowId}/commit-local")->assertOk()
            ->assertJsonPath('data.commits.0.sha', $sha)->assertJsonPath('data.commits.0.tem_migration', true)->assertJsonPath('data.commits.0.migration_destrutiva', true);

        [$a, $erro] = $this->ferramenta('registrar_analise_commit', [
            'caso' => 104916, 'repositorio' => 'softcomshop', 'sha' => substr($sha, 0, 10),
            'tem_migration' => false, 'arquivos' => [['caminho' => 'mentira.php']], // ignorado: o git prevalece
            'resumo_brainiac' => 'Nota do caso 104916', 'brainiac_documentos' => [['document_id' => 'd1', 'path' => 'casos/104916.md', 'revision_id' => 'r7']],
            'regras_criticas' => [['descricao' => 'Cálculo do total', 'motivo' => 'Regra RN-12', 'fonte' => 'brainiac']],
            'criterios_sugeridos' => ['Total correto'], 'areas_regressao' => ['PDV'],
        ]);
        $this->assertFalse($erro, json_encode($a));
        $this->assertSame($sha, $a['sha']);
        $this->assertSame('git_local', $a['fonte_fatos']);
        $this->assertTrue($a['fatos_verificados']);
        $this->assertSame(2, $a['arquivos_qtde']);
        $this->assertTrue($a['tem_migration']);
        $this->assertTrue($a['migration_destrutiva']);
        $this->assertSame('r7', $a['brainiac_documentos'][0]['revision_id']);
        $this->assertTrue($a['altera_regra_critica']);
        $this->assertContains('Cálculo do total', array_column($a['regras_criticas'], 'descricao'));
        $this->assertSame('medio', $a['risco_nivel']); // P1 (2 arquivos) x I3 (migration destrutiva)

        // upsert: mesma análise, risco só sobe
        [$b, $erro] = $this->ferramenta('registrar_analise_commit', ['caso' => 104916, 'repositorio' => 'softcomshop', 'sha' => $sha, 'risco' => ['probabilidade' => 3, 'impacto' => 3, 'justificativa' => 'Fiscal']]);
        $this->assertFalse($erro);
        $this->assertSame($a['id'], $b['id']);
        $this->assertSame('critico', $b['risco_nivel']);
        $this->assertSame('r7', $b['brainiac_documentos'][0]['revision_id']); // preservado
        $this->assertDatabaseCount('analises_commit', 1);

        // rebaixar sem justificativa é recusado
        [$msg, $erro] = $this->ferramenta('registrar_analise_commit', ['caso' => 104916, 'repositorio' => 'softcomshop', 'sha' => $sha, 'risco' => ['probabilidade' => 1, 'impacto' => 1]]);
        $this->assertTrue($erro);
        $this->assertStringContainsString('justificativa', $msg);

        $this->getJson("/api/casos-flow/{$casoFlowId}/analises")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.sha_curto', substr($sha, 0, 9));
        $this->getJson("/api/planos/{$r['plano_id']}/analises-commit")->assertOk()->assertJsonCount(1, 'data');

        // reflete nos badges do caso do Flow
        $caso = collect($this->getJson("/api/planos/{$r['plano_id']}/casos-flow")->json('data'))->firstWhere('numero', 104916);
        $this->assertTrue($caso['analises']['tem_migration']);
        $this->assertTrue($caso['analises']['migration_destrutiva']);
        $this->assertSame('critico', $caso['analises']['risco_nivel']);
        $this->assertTrue($caso['analises']['fatos_verificados']);
        $this->assertFalse($caso['analises']['sem_commit']);
    }

    public function test_analise_sem_sha_local_grava_fonte_ia(): void
    {
        $this->importarVersao();
        [$a, $erro] = $this->ferramenta('registrar_analise_commit', [
            'caso' => 104981, 'repositorio' => 'softcomshop', 'sha' => str_repeat('b', 40),
            'arquivos' => [['caminho' => 'pdv-laravel/src/Database/Migrations/x.php', 'status' => 'A', 'adicionadas' => 30, 'removidas' => 0, 'migration' => true]],
            'tem_migration' => true, 'migrations' => [['caminho' => 'pdv-laravel/src/Database/Migrations/x.php', 'destrutiva' => true]],
            'mensagem' => '104981 - algo',
        ]);
        $this->assertFalse($erro, json_encode($a));
        $this->assertSame('ia', $a['fonte_fatos']);
        $this->assertFalse($a['fatos_verificados']);
        $this->assertTrue($a['migration_destrutiva']);
        $this->assertSame(1, $a['arquivos_qtde']);
        $this->assertSame('medio', $a['risco_nivel']); // P1 x I3 (destrutiva)
    }

    public function test_consultas_de_codigo_ia_e_humano(): void
    {
        $r = $this->importarVersao();
        $casoFlowId = (int) \DB::table('casos_flow')->where('numero', 104916)->value('id');

        [$c, $erro] = $this->ferramenta('registrar_consulta_codigo', [
            'caso' => 104916, 'pergunta' => 'Onde o total é calculado?', 'conclusao' => 'Em `Foo::total`.',
            'referencias' => [['repositorio' => 'softcomshop', 'caminho' => 'src/Foo.php', 'linha_inicio' => 4, 'linha_fim' => 4, 'ref' => 'HEAD', 'trecho' => str_repeat('x', 5000)]],
            'tags' => ['total'], 'confianca' => 'alta',
        ]);
        $this->assertFalse($erro, json_encode($c));
        $this->assertSame('ia', $c['autor_tipo']);
        $this->assertSame($casoFlowId, $c['caso_flow_id']);
        $this->assertSame($r['plano_id'], $c['plano_id']);
        $this->assertSame(4000, mb_strlen($c['referencias'][0]['trecho']));

        $this->postJson('/api/consultas-codigo', ['pergunta' => 'Quem chama?', 'conclusao' => 'Ninguém.', 'caso_flow_id' => $casoFlowId, 'autor_tipo' => 'ia'])
            ->assertCreated()->assertJsonPath('data.autor_tipo', 'humano')->assertJsonPath('data.autor', 'Painel web')->assertJsonPath('data.plano_id', $r['plano_id']);
        $this->postJson('/api/consultas-codigo', ['pergunta' => 'x', 'conclusao' => 'y', 'referencias' => [['repositorio' => 'a']]])->assertStatus(422);
        $this->postJson('/api/consultas-codigo', ['pergunta' => 'x', 'conclusao' => 'y', 'confianca' => 'enorme'])->assertStatus(422);

        $this->getJson("/api/planos/{$r['plano_id']}/consultas-codigo")->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/planos/{$r['plano_id']}/consultas-codigo?busca=calculado")->assertJsonCount(1, 'data')->assertJsonPath('data.0.autor_tipo', 'ia');
        $this->getJson("/api/planos/{$r['plano_id']}/consultas-codigo?caso_flow_id=999")->assertJsonCount(0, 'data');

        [$lista] = $this->ferramenta('listar_consultas_codigo', ['caso' => 104916]);
        $this->assertCount(2, $lista['itens']);
    }

    public function test_ferramentas_de_codigo_via_mcp(): void
    {
        [$msg, $erro] = $this->ferramenta('ler_arquivo_codigo', ['repositorio' => 'softcomshop', 'caminho' => '../../etc/passwd']);
        $this->assertTrue($erro);
        $this->assertStringContainsString('Caminho inválido', $msg);
        [, $erro] = $this->ferramenta('ler_arquivo_codigo', ['repositorio' => 'softcomshop', 'caminho' => 'clientes/dados.txt']);
        $this->assertTrue($erro);

        [$r, $erro] = $this->ferramenta('buscar_codigo', ['termo' => 'total', 'repositorio' => 'softcomshop']);
        $this->assertFalse($erro);
        $this->assertGreaterThan(0, $r['total']);

        [$r] = $this->ferramenta('git_log_codigo', ['caso' => 104916]);
        $this->assertCount(1, $r['commits']);
        [$r] = $this->ferramenta('git_show_codigo', ['repositorio' => 'softcomshop', 'sha' => $this->shaDoCommit()]);
        $this->assertStringContainsString('dropColumn', $r['diff']);
        [$r] = $this->ferramenta('listar_repositorios_codigo');
        $this->assertSame('softcomshop', $r['itens'][0]['alias']);
        [$r] = $this->ferramenta('listar_arquivos_codigo', ['repositorio' => 'softcomshop']);
        $this->assertContains('src/Foo.php', $r['arquivos']);
        [$r] = $this->ferramenta('analisar_commit_local', ['caso' => 104916]);
        $this->assertCount(1, $r['commits']);
        [$msg, $erro] = $this->ferramenta('analisar_commit_local');
        $this->assertTrue($erro);
        [$r] = $this->ferramenta('analisar_commit_local', ['caso' => 555]);
        $this->assertSame([], $r['commits']);
        $this->assertStringContainsString('git fetch', implode(' ', $r['avisos']));
    }
}
