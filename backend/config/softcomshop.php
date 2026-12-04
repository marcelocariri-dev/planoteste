<?php

return [
    // Código do SoftcomShop montado SOMENTE LEITURA no container (docker-compose: SOFTCOMSHOP_HOST_PATH -> /softcomshop)
    'caminho' => env('SOFTCOMSHOP_PATH', '/softcomshop'),

    // alias => caminho relativo à raiz
    'repositorios' => [
        'softcomshop' => '.',
        'softcom-laravel' => 'vendor/softcomtecnologia/softcom-laravel',
        'softcom-api-tools' => 'vendor/softcomtecnologia/softcom-api-tools',
        'softcom-frontend' => 'vendor/softcomtecnologia/softcom-frontend',
        'softcom-registro' => 'vendor/softcomtecnologia/softcom-registro',
        'softcompay-service' => 'vendor/softcomtecnologia/softcompay-service',
    ],

    // Caminhos que nunca são lidos. "/pasta/" = pasta na raiz do repositório; "pasta/" = pasta em qualquer nível;
    // "nome" = arquivo (".env" bloqueia também .env.*); "*.pem" = glob no nome do arquivo.
    'bloqueados' => ['/clientes/', '.env', '.git/', 'storage/', 'certs/', 'node_modules/', '*.pem', '*.pfx', '*.p12', '*.key', '*.crt', 'auth.json'],

    'modulos_criticos' => [
        'nfenfce-laravel', 'nfenfce2-laravel', 'nfse-laravel', 'cte-laravel', 'mdfe-laravel', 'sped-laravel', 'financeiro-laravel',
        'api-financeiro-laravel', 'recebimento-laravel', 'cobranca-laravel', 'pdv-laravel', 'vendas-laravel', 'movimentacao-laravel',
        'softcompay-laravel', 'integracao-bancaria-laravel', 'auth-laravel', 'softauth-laravel', 'softcompay-service',
    ],

    'termos_criticos' => '/(Fiscal|Tribut|Imposto|Icms|Ipi|Pis|Cofins|Cfop|Ncm|Cst|Danfe|Nfe|Nfce|Calculo|Preco|Desconto|Estoque|Caixa|Financeiro|Titulo|Boleto|Pagamento|Comissao|Permiss|Acl)/i',

    'limites' => [
        'timeout' => 20,
        'max_resultados' => 200,
        'max_linhas_arquivo' => 400,
        'max_bytes_arquivo' => 1048576,
        'max_linhas_diff' => 600,
        'max_arquivos_commit' => 300,
    ],
];
