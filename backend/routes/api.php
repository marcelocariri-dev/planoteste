<?php

use Illuminate\Support\Facades\Route;
use Src\Interfaces\Http\Controllers\BacklogController;
use Src\Interfaces\Http\Controllers\CasoFlowController;
use Src\Interfaces\Http\Controllers\CasoTesteController;
use Src\Interfaces\Http\Controllers\CodigoController;
use Src\Interfaces\Http\Controllers\CofreController;
use Src\Interfaces\Http\Controllers\CorrecaoController;
use Src\Interfaces\Http\Controllers\ExecucaoController;
use Src\Interfaces\Http\Controllers\IntegracaoMcpController;
use Src\Interfaces\Http\Controllers\ModuloController;
use Src\Interfaces\Http\Controllers\PlanoTesteController;
use Src\Interfaces\Http\Controllers\RegraNegocioController;
use Src\Interfaces\Http\Controllers\ReleaseController;
use Src\Interfaces\Http\Controllers\SincronizacaoFlowController;


Route::get('/planos', [PlanoTesteController::class, 'index']);
Route::post('/planos', [PlanoTesteController::class, 'store']);
Route::post('/planos/correcao', [CorrecaoController::class, 'registrar']);
Route::put('/planos/{id}/criterios', [CorrecaoController::class, 'avaliar'])->whereNumber('id');
Route::get('/planos/{id}', [PlanoTesteController::class, 'show'])->whereNumber('id');
Route::put('/planos/{id}', [PlanoTesteController::class, 'update'])->whereNumber('id');
Route::delete('/planos/{id}', [PlanoTesteController::class, 'destroy'])->whereNumber('id');
Route::post('/planos/{id}/concluir', [PlanoTesteController::class, 'concluir'])->whereNumber('id');
Route::post('/planos/{id}/reabrir', [PlanoTesteController::class, 'reabrir'])->whereNumber('id');

Route::post('/planos/{planoId}/casos', [CasoTesteController::class, 'store'])->whereNumber('planoId');
Route::put('/casos/{id}', [CasoTesteController::class, 'update'])->whereNumber('id');
Route::delete('/casos/{id}', [CasoTesteController::class, 'destroy'])->whereNumber('id');

Route::get('/casos/{casoId}/execucoes', [ExecucaoController::class, 'index'])->whereNumber('casoId');
Route::post('/casos/{casoId}/execucoes', [ExecucaoController::class, 'store'])->whereNumber('casoId');

Route::put('/execucoes/{id}/defeito-resolvido', [ExecucaoController::class, 'defeitoResolvido'])->whereNumber('id');

// ---------------- Releases e hotfixes do Flow (plano de teste da release, casos do Flow, parâmetros de QA)
Route::get('/releases', [ReleaseController::class, 'index']);
Route::post('/releases/importar', [ReleaseController::class, 'importar']);
Route::get('/releases/{id}', [ReleaseController::class, 'show'])->whereNumber('id');
Route::put('/planos/{id}/parametros-qa', [ReleaseController::class, 'parametrosQa'])->whereNumber('id');
Route::post('/planos/{id}/decisao', [ReleaseController::class, 'decisao'])->whereNumber('id');
Route::get('/planos/{id}/metricas', [ReleaseController::class, 'metricas'])->whereNumber('id');
Route::get('/planos/{planoId}/casos-flow', [CasoFlowController::class, 'index'])->whereNumber('planoId');
Route::get('/planos/{planoId}/analises-commit', [CasoFlowController::class, 'analisesDoPlano'])->whereNumber('planoId');
Route::put('/casos-flow/{id}/status', [CasoFlowController::class, 'status'])->whereNumber('id');
Route::put('/casos-flow/{id}/criterios', [CasoFlowController::class, 'criterios'])->whereNumber('id');
Route::get('/casos-flow/{id}/analises', [CasoFlowController::class, 'analises'])->whereNumber('id');
Route::get('/casos-flow/{id}/commit-local', [CodigoController::class, 'fatosDoCaso'])->whereNumber('id');

// ---------------- Consulta ao código do SoftcomShop (somente leitura) e "o que foi dito do código"
Route::get('/planos/{planoId}/consultas-codigo', [CodigoController::class, 'consultas'])->whereNumber('planoId');
Route::post('/consultas-codigo', [CodigoController::class, 'registrarConsulta']);
Route::get('/codigo/repositorios', [CodigoController::class, 'repositorios']);
Route::get('/codigo/buscar', [CodigoController::class, 'buscar']);
Route::get('/codigo/arquivo', [CodigoController::class, 'arquivo']);
Route::get('/codigo/arquivos', [CodigoController::class, 'arquivos']);
Route::get('/codigo/log', [CodigoController::class, 'log']);
Route::get('/codigo/commit', [CodigoController::class, 'commit']);

// ---------------- Sincronização com o Flow (outbox "pendente no Flow")
Route::get('/flow/sincronizacoes', [SincronizacaoFlowController::class, 'index']);
Route::post('/flow/sincronizacoes/processar', [SincronizacaoFlowController::class, 'processar']);
Route::post('/flow/sincronizacoes/{id}/marcar', [SincronizacaoFlowController::class, 'marcar'])->whereNumber('id');

// ---------------- Módulos (tag de departamento)

Route::get('/modulos', [ModuloController::class, 'index']);
Route::post('/modulos', [ModuloController::class, 'store']);
Route::put('/modulos/{id}', [ModuloController::class, 'update'])->whereNumber('id');
Route::delete('/modulos/{id}', [ModuloController::class, 'destroy'])->whereNumber('id');

// ---------------- Validação de regras de negócio (PM/PO)
Route::get('/regras', [RegraNegocioController::class, 'index']);
Route::post('/regras', [RegraNegocioController::class, 'store']);
Route::post('/regras/analisar', [RegraNegocioController::class, 'analisar']);
Route::get('/regras/{id}', [RegraNegocioController::class, 'show'])->whereNumber('id');
Route::put('/regras/{id}', [RegraNegocioController::class, 'update'])->whereNumber('id');
Route::delete('/regras/{id}', [RegraNegocioController::class, 'destroy'])->whereNumber('id');
Route::post('/regras/{id}/fluxo/{acao}', [RegraNegocioController::class, 'fluxo'])->whereNumber('id')->whereIn('acao', ['enviar', 'retornar', 'reabrir']);
Route::put('/regras/{id}/data-entrega', [RegraNegocioController::class, 'dataEntrega'])->whereNumber('id');
Route::post('/regras/{id}/parecer', [RegraNegocioController::class, 'parecer'])->whereNumber('id');
Route::get('/regras/{id}/versoes', [RegraNegocioController::class, 'versoes'])->whereNumber('id');
Route::post('/regras/{id}/gerar-plano', [RegraNegocioController::class, 'gerarPlano'])->whereNumber('id');

// ---------------- Cofre de documentos e normas técnicas
Route::get('/cofre/categorias', [CofreController::class, 'categorias']);
Route::post('/cofre/categorias', [CofreController::class, 'salvarCategoria']);
Route::put('/cofre/categorias/{id}', [CofreController::class, 'salvarCategoria'])->whereNumber('id');
Route::delete('/cofre/categorias/{id}', [CofreController::class, 'excluirCategoria'])->whereNumber('id');
Route::get('/cofre/documentos', [CofreController::class, 'index']);
Route::post('/cofre/documentos', [CofreController::class, 'store']);
Route::put('/cofre/documentos/{id}', [CofreController::class, 'update'])->whereNumber('id');
Route::delete('/cofre/documentos/{id}', [CofreController::class, 'destroy'])->whereNumber('id');
Route::get('/cofre/documentos/{id}/download', [CofreController::class, 'download'])->whereNumber('id');

// ---------------- Product backlog
Route::get('/backlog/configuracao', [BacklogController::class, 'configuracao']);
Route::get('/backlog/padroes', [BacklogController::class, 'padroes']);
Route::post('/backlog/padroes', [BacklogController::class, 'salvarPadrao']);
Route::put('/backlog/padroes/{id}', [BacklogController::class, 'salvarPadrao'])->whereNumber('id');
Route::delete('/backlog/padroes/{id}', [BacklogController::class, 'excluirPadrao'])->whereNumber('id');
Route::get('/backlogs', [BacklogController::class, 'index']);
Route::post('/backlogs', [BacklogController::class, 'store']);
Route::get('/backlogs/{id}', [BacklogController::class, 'show'])->whereNumber('id');
Route::delete('/backlogs/{id}', [BacklogController::class, 'destroy'])->whereNumber('id');
Route::post('/backlogs/{id}/resposta', [BacklogController::class, 'importarResposta'])->whereNumber('id');
Route::post('/backlogs/{id}/gerar-plano', [BacklogController::class, 'gerarPlano'])->whereNumber('id');

// ---------------- Integração MCP (casos oficiais da empresa)
Route::get('/mcp/conexoes', [IntegracaoMcpController::class, 'index']);
Route::post('/mcp/conexoes', [IntegracaoMcpController::class, 'store']);
Route::put('/mcp/conexoes/{id}', [IntegracaoMcpController::class, 'update'])->whereNumber('id');
Route::delete('/mcp/conexoes/{id}', [IntegracaoMcpController::class, 'destroy'])->whereNumber('id');
Route::post('/mcp/conexoes/{id}/oauth/iniciar', [IntegracaoMcpController::class, 'oauthIniciar'])->whereNumber('id');
Route::delete('/mcp/conexoes/{id}/oauth', [IntegracaoMcpController::class, 'oauthDesconectar'])->whereNumber('id');
Route::get('/mcp/oauth/callback', [IntegracaoMcpController::class, 'oauthCallback']);
Route::post('/mcp/conexoes/{id}/testar', [IntegracaoMcpController::class, 'testar'])->whereNumber('id');
Route::post('/mcp/conexoes/{id}/casos', [IntegracaoMcpController::class, 'buscarCasos'])->whereNumber('id');
Route::post('/mcp/conexoes/{id}/importar', [IntegracaoMcpController::class, 'importar'])->whereNumber('id');

// ---------------- Agentes de IA com acesso a MCP (Claude, GPT ou compatível)
Route::get('/ia/provedores', [Src\Interfaces\Http\Controllers\IaController::class, 'index']);
Route::post('/ia/provedores', [Src\Interfaces\Http\Controllers\IaController::class, 'store']);
Route::put('/ia/provedores/{id}', [Src\Interfaces\Http\Controllers\IaController::class, 'update'])->whereNumber('id');
Route::delete('/ia/provedores/{id}', [Src\Interfaces\Http\Controllers\IaController::class, 'destroy'])->whereNumber('id');
Route::post('/ia/consultar', [Src\Interfaces\Http\Controllers\IaController::class, 'consultar']);

// ---------------- Servidor MCP (Claude Desktop / Claude Code -> este sistema)
Route::post('/mcp', [Src\Interfaces\Mcp\McpController::class, 'post']);
Route::get('/mcp', [Src\Interfaces\Mcp\McpController::class, 'get']);
Route::delete('/mcp', [Src\Interfaces\Mcp\McpController::class, 'delete']);
Route::post('/mcp/t/{token}', [Src\Interfaces\Mcp\McpController::class, 'post']);
Route::get('/mcp/t/{token}', [Src\Interfaces\Mcp\McpController::class, 'get']);
Route::delete('/mcp/t/{token}', [Src\Interfaces\Mcp\McpController::class, 'delete']);
