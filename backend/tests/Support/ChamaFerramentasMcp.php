<?php

namespace Tests\Support;

trait ChamaFerramentasMcp
{
    private int $rpcId = 0;

    /** Chama uma ferramenta MCP e devolve [resultado estruturado|texto, isError]. */
    protected function ferramenta(string $nome, array $args = []): array
    {
        $r = $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => ++$this->rpcId, 'method' => 'tools/call',
            'params' => ['name' => $nome, 'arguments' => (object) $args]])->assertOk()->json('result');

        return [$r['structuredContent'] ?? $r['content'][0]['text'], $r['isError']];
    }

    protected function importarVersao(string $versao = '3.07.02', array $casos = null): array
    {
        [$r, $erro] = $this->ferramenta('importar_casos_flow', [
            'versao' => $versao,
            'casos' => $casos ?? [
                ['numero' => 104916, 'resumo' => 'Atualizando DANFE', 'status_flow' => 'Aguardando Teste', 'dev' => 'Vitorino', 'aberto_em' => '03/12/2026'],
                ['numero' => 104981, 'resumo' => 'Abrir PDV: erro 401', 'status_flow' => 'Aguardando Teste', 'tipo' => 'CASO'],
            ],
        ]);
        $this->assertFalse($erro, is_string($r) ? $r : json_encode($r));

        return $r;
    }

    /** Registra critérios e casos de teste do caso 104916 (3 casos de teste). */
    protected function registrarCasosDoCaso(int $caso = 104916, array $extra = []): array
    {
        [$r, $erro] = $this->ferramenta('registrar_casos_flow', $extra + [
            'caso' => $caso,
            'analise' => 'DANFE sem o CST correto',
            'parecer' => 'Pronto para teste',
            'criterios_aceite' => ['DANFE sai com o CST', 'Sem erro no log'],
            'casos' => [
                ['numero' => 'CT-01', 'titulo' => 'Emite DANFE', 'passos' => "1. Emitir", 'resultado_esperado' => 'CST correto',
                    'tipo_teste' => 'funcional', 'tecnica' => 'caso_de_uso', 'risco_probabilidade' => 2, 'risco_impacto' => 3, 'criterios' => ['CA-01']],
                ['numero' => 'CT-02', 'titulo' => 'Log limpo', 'passos' => "1. Ler log", 'resultado_esperado' => 'Sem erros', 'tipo_teste' => 'regressao', 'criterios' => ['CA-02']],
                ['numero' => 'CT-03', 'titulo' => 'Migra dados', 'passos' => "1. Rodar", 'resultado_esperado' => 'Dados ok', 'tipo_teste' => 'migracao_dados'],
            ],
        ]);
        $this->assertFalse($erro, is_string($r) ? $r : json_encode($r));

        return $r;
    }
}
