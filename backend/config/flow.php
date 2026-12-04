<?php

return [
    // Link do caso no Flow (SoftFlow): url_casos + número
    'url_casos' => env('FLOW_URL_CASOS', 'https://softflow.hostsoftcom.cloud/casos/'),
    'produto' => env('FLOW_PRODUTO', 'SOFTCOMSHOP'),
    'produto_id' => (int) env('FLOW_PRODUTO_ID', 92),

    // manual (outbox "pendente no Flow" + anotação para copiar) | mcp (futuro: quando o Flow expuser ferramenta de escrita)
    'writer' => env('FLOW_STATUS_WRITER', 'manual'),
    'conexao_id' => env('FLOW_CONEXAO_MCP_ID'), // conexoes_mcp.id (futuro)
    'ferramentas' => [
        'listar_versoes' => 'softflow_buscar_opcoes',
        'listar_casos' => 'softflow_buscar_casos',
        'obter_caso' => 'softflow_consultar_caso',
        'alterar_status' => env('FLOW_TOOL_ALTERAR_STATUS'), // não existe hoje
        'anotar' => env('FLOW_TOOL_ANOTAR'),                 // não existe hoje
    ],

    // nome => id no Flow
    'status' => [
        'Aberto' => 1, 'Em Desenvolvimento' => 2, 'Aguardando Teste' => 3, 'Retorno' => 4,
        'Requisito Incompleto' => 8, 'Concluido' => 9, 'Suspenso' => 10,
    ],

    // status de QA local -> status do Flow (null = não muda o status, só anota)
    'mapa_status_qa' => [
        'aprovado' => env('FLOW_STATUS_APROVADO', 'Concluido'),
        'reprovado' => env('FLOW_STATUS_REPROVADO', 'Retorno'),
        'bloqueado' => env('FLOW_STATUS_BLOQUEADO', 'Requisito Incompleto'),
        'em_teste' => null,
    ],
];
