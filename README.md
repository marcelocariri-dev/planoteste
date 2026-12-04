# Plano de Teste

Sistema de QA e produto:

- **Planos de teste** – painel com indicadores e gráficos (rosca de resultados, progresso por plano e por prioridade),
  casos com prioridade e módulo, execuções (passou / falhou / bloqueado).
- **Validação de regras de negócio (PM | PO)** – documento por módulo (melhoria ou novo módulo) com editor
  markdown, **tags que separam o texto em casos de teste**, anexos, aprovação de PM e PO e histórico de versões.
- **Cofre de documentos e normas técnicas** – arquivos por categoria, departamentalizados pela tag do módulo.
- **Gerador de product backlog** – orientações + regras + documentos → épicos, histórias e critérios de aceite (Claude).
- **Integração MCP** – consome os casos de teste oficiais da empresa e importa para os planos.

- **Backend:** Laravel 12 (PHP 8.3) em **DDD + arquitetura limpa**
- **Frontend:** React 19 + TypeScript + Vite
- **Banco:** MySQL 8 em container próprio
- **Docker:** 3 containers novos (`plano-teste-db`, `plano-teste-api`, `plano-teste-web`) rodando no mesmo
  Docker do SoftcomShop, sem mexer nos containers dele. Opcionalmente entram na rede do SoftcomShop.

## Subindo (WSL)

```bash
# copie/extraia a pasta para dentro do WSL (ex.: ~/projetos/plano-teste) — fica bem mais rápido que /mnt/c
cd ~/projetos/plano-teste
cp .env.example .env            # ajuste as portas se precisar
docker compose up -d --build    # ou: make up
```

| Serviço  | URL                              |
|----------|----------------------------------|
| Frontend | http://localhost:5180            |
| API      | http://localhost:8090/api/planos |
| MySQL    | localhost:3310 (plano_teste / plano_teste, db `plano_teste`) |

Na primeira subida o container da API roda `composer install`, gera a `APP_KEY`, executa as
**migrations** e o **seeder** (um plano de exemplo de NFC-e). Acompanhe com `docker compose logs -f plano-teste-api`.

Você conecta no banco pelo HeidiSQL em `127.0.0.1:3310`.

### Ligando à rede do docker do SoftcomShop

```bash
docker network ls                       # ache a rede do softcomshop (ex.: softcomshop_default)
# coloque o nome em SOFTCOMSHOP_NETWORK no .env
docker compose -f docker-compose.yml -f docker-compose.softcomshop.yml up -d --build
# ou: make up SOFTCOM=1
```

Assim `plano-teste-api` e `plano-teste-db` enxergam os containers do SoftcomShop pelo nome (e vice‑versa).

### Configurações opcionais (`.env` da raiz)

| Variável | Para quê |
|---|---|
| `ANTHROPIC_API_KEY` | Gera o product backlog direto pela API do Claude. Sem ela, o sistema monta o prompt para colar no Claude e importa a resposta. |
| `ANTHROPIC_MODEL` | Modelo usado (padrão `claude-sonnet-5-5`). |

Depois de alterar: `docker compose up -d --build plano-teste-api` (o rebuild também aplica o limite de upload de 25 MB).

### Servidor MCP de demonstração

Para testar a integração sem o sistema oficial:

```bash
docker compose --profile demo up -d
```

Em **Integração MCP → Nova conexão** use a URL `http://plano-teste-mcp-demo:8765/mcp`, ferramenta `listar_casos`
e argumentos `{"modulo": "PDV"}` (ou `FISCAL`).

### Comandos úteis

| Make          | Equivalente                                                          |
|---------------|----------------------------------------------------------------------|
| `make migrate`| `docker compose exec plano-teste-api php artisan migrate`            |
| `make fresh`  | `docker compose exec plano-teste-api php artisan migrate:fresh --seed` |
| `make test`   | `docker compose exec plano-teste-api php artisan test`               |
| `make db`     | cliente MySQL dentro do container                                     |
| `make down`   | `docker compose down` (adicione `-v` para apagar o banco)             |

Nova migration: `docker compose exec plano-teste-api php artisan make:migration create_xxx_table`

## Usar o sistema pelo Claude (servidor MCP)

O sistema expõe um servidor MCP em **`http://localhost:8090/api/mcp`** (transporte Streamable HTTP).
> A tela **Conectar Claude** do sistema gera a configuração pronta (copiar e colar) para Claude Code, Claude Desktop,
> claude.ai (web/celular), API da Anthropic e outros clientes. Para claude.ai o servidor também aceita o token na URL
> (`/api/mcp/t/{MCP_TOKEN}`), já que o formulário de conectores não envia cabeçalhos; é preciso uma URL pública HTTPS (túnel).

Com ele, o Claude consulta e alimenta o sistema direto pela conversa: "como está a qualidade da versão 3.8?",
"escreva os casos da regra 4 e coloque no plano de regressão", "registre que o caso 12 falhou por timeout",
"leia a NT 2025.001 do cofre e monte o backlog do módulo FISCAL".

### Claude Code
Abra o Claude Code na pasta do projeto: o arquivo `.mcp.json` já registra o servidor (aprove quando ele perguntar).
Ou, em qualquer pasta:
```bash
claude mcp add --transport http plano-teste http://localhost:8090/api/mcp
```

### Claude Desktop (Windows)
Precisa do Node.js instalado no Windows (usa a ponte `mcp-remote`).
1. Claude Desktop → **Configurações → Desenvolvedor → Editar configuração** (abre `%APPDATA%\Claude\claude_desktop_config.json`).
2. Cole o conteúdo de [`docs/mcp/claude_desktop_config.json`](docs/mcp/claude_desktop_config.json)
   (se já houver outros servidores, acrescente só o bloco `"plano-teste"` dentro de `mcpServers`).
3. Feche o Claude Desktop pela bandeja do sistema (fechar a janela não basta) e abra de novo.
4. O "plano-teste" aparece no menu de ferramentas da conversa.

O Docker do WSL publica a porta 8090 no Windows, então `localhost:8090` funciona dos dois lados.

### Ferramentas disponíveis (25)
| Área | Ferramentas |
|---|---|
| Visão geral | `resumo_qualidade` |
| Planos | `listar_planos`, `obter_plano`, `criar_plano`, `atualizar_plano`, `alterar_status_plano` |
| Casos e execuções | `adicionar_casos` (vários de uma vez), `atualizar_caso`, `registrar_execucao`, `listar_execucoes` |
| Regras de negócio | `listar_modulos`, `listar_regras`, `obter_regra`, `criar_regra`, `atualizar_regra`, `gerar_plano_da_regra` |
| Cofre | `buscar_documentos`, `ler_documento` (texto de .txt/.md/.csv/.json/.xml/.docx) |
| Backlog | `listar_backlogs`, `obter_backlog`, `salvar_backlog`, `gerar_plano_do_backlog` |
| Validação de correção | `registrar_validacao_correcao`, `avaliar_criterios_correcao`, `obter_correcao` |

Também há 5 **prompts** prontos (atalhos `/` no Claude): `casos_da_regra`, `analisar_falhas`, `gerar_backlog`, `validar_correcao` e `analisar_report`.

Nenhuma ferramenta apaga dados. Todas passam pelas mesmas regras de negócio da tela: plano concluído não muda,
falha exige observação, regra em validação não é editada etc. Quando o Claude erra um argumento, o erro volta
para ele corrigir. Execuções registradas pelo Claude ficam com "Claude (MCP)" em *executado por*.

**Segurança:** sem `MCP_TOKEN` o servidor aceita qualquer chamada que chegue à porta 8090 (adequado só para uso
na sua máquina). Requisições vindas de páginas de outros sites são recusadas. Se expuser a API na rede, defina
`MCP_TOKEN` no `.env` da raiz e use [`docs/mcp/claude_desktop_config.com-token.json`](docs/mcp/claude_desktop_config.com-token.json)
(no Claude Code: `claude mcp add --transport http plano-teste http://localhost:8090/api/mcp --header "Authorization: Bearer SEU_TOKEN"`).

> O Claude no navegador (claude.ai) só conecta a servidores MCP com endereço público HTTPS; para ele seria
> preciso publicar a API (ex.: túnel) e usar `MCP_TOKEN`.

## Validação de correção (integração com o projeto de análise de IA)

A IA do projeto de análise (Codex ou Claude Code, já autorizada no Brainiac e no SoftFlow) grava aqui, pelo MCP, o plano de
uma correção: **critérios de aceite** (CA-01...), **casos** ligados a eles, análise, parecer e rastreabilidade. O plano é
idempotente por ticket; depois dos testes a IA registra as execuções e avalia os critérios, e a tela mostra o **veredito**
(Aprovado no escopo testado | Reprovado | Inconclusivo / pendente). O Plano de Teste não recebe nem guarda credenciais do Brainiac.
Passo a passo, skill e config do MCP em [`docs/integracao-analise-ia/`](docs/integracao-analise-ia/README.md).

Rotas: `POST /api/planos/correcao` (registrar), `PUT /api/planos/{id}/criterios` (avaliar), `GET /api/planos?tipo=correcao`.

## Releases e hotfixes do Flow

Planeja e acompanha o teste de uma **versão do Flow** (ex.: `3.08.00` = release, `3.07.02` = hotfix) com parâmetros profissionais de QA
(ISTQB / IEEE 829): objetivo, escopo, critérios de entrada e saída, metas de execução e aprovação, limite de defeitos, risco (probabilidade x impacto),
severidade do defeito, métricas calculadas e **Go/No-Go** (sugerido pelas métricas, decisão sempre humana). Pseudo-versões (BUG, MELHORIA…) viram releases do tipo `outro`, ocultas por padrão na tela.

**Fluxo**

1. No Claude (com os MCPs `plano-teste`, `softflow` e Brainiac), rode o prompt **`/planejar_release 3.07.02`**. Ele lê no SoftFlow os casos *Aguardando Teste* da versão,
   importa a release (`importar_casos_flow`, idempotente), analisa o commit de cada caso (git local do SoftcomShop + Brainiac + leitura de código) e registra critérios de aceite,
   casos de teste e consultas de código.
2. Em **Releases** (`http://localhost:5180/releases`) escolha a versão. O detalhe do plano tem as abas *Visão geral* (parâmetros de QA, métricas, Go/No-Go e decisão),
   *Casos do Flow*, *Análise de commit*, *Código*, *Sincronização Flow* e *Critérios*.
3. Execute os casos de teste (falha exige **severidade**; casos com *evidência obrigatória* exigem evidência) e mude o **status de QA** de cada caso do Flow
   (em teste, aprovado, reprovado, bloqueado). Cada mudança gera uma anotação pronta para colar no Flow.
4. Ao terminar, rode **`/fechar_release 3.07.02`**: resume o resultado, aplica o status de QA dos casos avaliados e lista as anotações a aplicar no Flow.

**Sincronização com o Flow (outbox, aplicação manual).** O SoftFlow ainda não expõe ferramenta de escrita (alterar status/anotar). Por isso cada mudança de status de QA vira uma linha
*pendente no Flow* (aba *Sincronização Flow*) com a anotação. Copie a anotação, abra o caso no Flow, aplique o status e clique em **Marcar como aplicado no Flow**
(ou **Descartar**). Com `FLOW_STATUS_WRITER=manual` (padrão) o aviso "aplique manualmente" é esperado, não é erro. Quando a Softcom expuser a escrita, configure
`FLOW_TOOL_ALTERAR_STATUS`/`FLOW_TOOL_ANOTAR` e `FLOW_STATUS_WRITER=mcp`. O mapa de status é configurável: `FLOW_STATUS_APROVADO` (Concluido), `FLOW_STATUS_REPROVADO` (Retorno), `FLOW_STATUS_BLOQUEADO` (Requisito Incompleto).

**Código do SoftcomShop (somente leitura).** O container da API monta `SOFTCOMSHOP_HOST_PATH` (padrão `/var/www/softcomshop`) em `/softcomshop:ro` e consulta `git grep/log/show`
em `softcomshop` e nos pacotes `vendor/softcomtecnologia/*`. Arquivos sensíveis (`.env`, `clientes/`, certificados) são bloqueados e trechos passam por mascaramento.

> **Atenção: rode `git fetch --all` no host**, em `/var/www/softcomshop` e em `/var/www/softcomshop/vendor/softcomtecnologia/softcom-laravel` (e nos demais pacotes que quiser analisar).
> O container é somente leitura e não consegue fazer fetch; commits de casos recentes só aparecem na análise local depois do fetch. Sem o commit local, a análise usa
> dados informados pela IA e a tela mostra o aviso **"fatos não verificados no git"**.

Ferramentas MCP novas (18): `listar_releases`, `importar_casos_flow`, `obter_release`, `analisar_commit_local`, `registrar_analise_commit`, `registrar_casos_flow`, `avaliar_criterios_caso_flow`,
`alterar_status_caso_flow`, `listar_sincronizacoes_flow`, `marcar_sincronizacao_flow`, `listar_repositorios_codigo`, `buscar_codigo`, `ler_arquivo_codigo`, `listar_arquivos_codigo`,
`git_log_codigo`, `git_show_codigo`, `registrar_consulta_codigo`, `listar_consultas_codigo`; e os prompts `planejar_release` e `fechar_release`. Reinicie a sessão do Claude para vê-las.

Rotas REST: `GET /api/releases`, `GET /api/releases/{id}`, `POST /api/releases/importar`, `PUT /api/planos/{id}/parametros-qa`, `POST /api/planos/{id}/decisao`, `GET /api/planos/{id}/metricas`,
`GET /api/planos/{id}/casos-flow`, `PUT /api/casos-flow/{id}/status`, `PUT /api/casos-flow/{id}/criterios`, `GET /api/planos/{id}/analises-commit`, `GET /api/codigo/{repositorios|buscar|arquivo|arquivos|log|commit}`,
`GET /api/planos/{id}/consultas-codigo`, `POST /api/consultas-codigo`, `GET /api/flow/sincronizacoes`, `POST /api/flow/sincronizacoes/processar`, `POST /api/flow/sincronizacoes/{id}/marcar`, `PUT /api/execucoes/{id}/defeito-resolvido`.

## Funcionalidades novas em detalhe

### Validação de regras de negócio (PM | PO)
- Cada regra pertence a um **módulo** (a tag do módulo é o "departamento") e é do tipo *melhoria* ou *novo módulo*.
- **Editor**: markdown com visualização lado a lado, botão **Modelo** (Contexto, Objetivo, Escopo, Regras, Critérios,
  Casos, Exceções, Dúvidas), atalho **Ctrl+S**, painel de marcadores (clique para ir à linha) e checklist de qualidade do documento.
- **Tags**: selecione um trecho e clique em *Caso*, *Regra*, *Critério*, *Exceção* ou *Dúvida*. O trecho vira um bloco:

  ```
  ::: caso [alta] Desconto acima do limite exige gerente
  Pré-condições: operador com limite de 5%
  Passos:
  1. Aplicar 10% de desconto
  Resultado esperado: sistema pede a senha do gerente
  :::
  ```
  Também aceita Gherkin (Dado / Quando / Então). Cada bloco **caso** vira um caso de teste na aba *Casos marcados*,
  que gera um plano novo ou alimenta um plano existente (sem duplicar).
- **Número do caso**: `::: caso #CT-01 [alta] Título`. Ao marcar um caso o editor já numera (CT-01, CT-02...) e o botão
  *Numerar casos* completa os que estão sem número. No plano o caso fica "CT-01 - Título" e regerar não duplica,
  mesmo que o título mude.
- **Tags dentro do caso**: Regra, Critério, Exceção e Dúvida podem ficar dentro de um caso (antes do `:::` que fecha o caso):

  ```
  ::: caso #CT-02 [critica] Desconto acima do limite exige gerente
  Passos:
  1. Aplicar 10% de desconto
  Resultado esperado: pede a senha do gerente

  ::: criterio Auditoria
  O log registra quem autorizou
  :::
  ::: excecao Contingência offline
  A senha é validada localmente
  :::
  :::
  ```
  No plano de teste: **regra** entra nas pré-condições, **critério** no resultado esperado, **exceção** nos passos e
  **dúvida** fica como alerta na aba *Casos marcados* (não vai para o plano).
- **XML / JSON:** use `::: xml Título` ... `:::` (ou `::: json`) para colar uma estrutura. O conteúdo fica exatamente como colado
  (indentação, `<` e `>` preservados, sem interpretar markdown nem tags). O bloco pode ficar solto ou dentro de caso, regra, critério
  ou exceção; no plano de teste ele entra no caso como bloco de código. No preview há botão **Copiar** em cada bloco.
- **Data de entrega**: prevista para a melhoria/módulo; pode ser alterada em qualquer status. A lista destaca as
  atrasadas e as dos próximos 7 dias, com filtro e ordenação por data.
- **Anexos**: os arquivos vão para o cofre, no módulo da regra.
- **Validação PM | PO**: `rascunho → em validação → aprovada | reprovada`. Precisa da aprovação dos dois; reprovar exige parecer.
  Regra reprovada volta para rascunho ao ser editada; aprovada só muda se for reaberta (nova versão).
- **Versões**: cada alteração de texto gera uma versão, com comparação (diff) com a atual.

### Cofre de documentos e normas técnicas
- Menu lateral **Cofre**: documentos agrupados por módulo (tag), filtro por categoria e busca (título, arquivo, descrição, tags).
- Upload avulso da máquina (arrastar e soltar, vários arquivos) ou pela aba *Anexos* de uma regra.
- Categorias gerenciáveis (Regra de negócio, Norma técnica, Legislação, Especificação técnica, Manual, Evidência de teste, Outros).
- Arquivos ficam em `backend/storage/app/private/cofre/<TAG>/` (até 25 MB cada).

### Product backlog
- Escolha o **padrão** (template de prompt editável com `{{modulo}}`, `{{orientacoes}}`, `{{regras}}`, `{{documentos}}`),
  escreva as orientações e selecione regras e documentos do cofre.
- PDF, imagens, `.docx` e textos são enviados ao Claude; o resultado (épicos → histórias Como/Quero/Para → critérios Gherkin,
  MoSCoW e story points) é salvo e pode ser exportado em **Markdown** ou **CSV** (Excel/Jira).
- **Gerar plano de teste**: cada história vira um caso (Quando → passos, Então → resultado esperado).

### Agentes de IA (qualquer IA com acesso a MCP)
Tela **Agentes de IA**: cadastre um provedor (Claude/Anthropic ou GPT/compatível com a Responses API; chave criptografada),
escolha uma ou mais conexões MCP e faça um pedido. A **IA** conecta no MCP por conta própria (conector MCP da Anthropic,
`mcp-client-2025-11-20`, ou tool `mcp` da OpenAI), usando o token/login OAuth da conexão, então só funciona com servidores
públicos em HTTPS. Com "casos estruturados" marcado, a resposta vira casos candidatos e é importada no plano como qualquer
caso MCP (sem duplicar).

### Integração MCP
- Cadastre o servidor MCP oficial (transporte *Streamable HTTP*): URL, token Bearer e cabeçalhos (guardados **criptografados**).
- **Login OAuth (ex.: Brainiac):** servidores que respondem `401` mesmo com token usam OAuth 2.1. Na conexão, use
  **Entrar com login (OAuth)**: o sistema descobre os endpoints (`/.well-known/oauth-protected-resource`), abre o login do
  servidor (authorization code + PKCE S256), guarda os tokens criptografados e renova com o refresh token. Se o servidor não
  tiver registro automático de cliente, informe o *Client ID* e cadastre o redirect `http://localhost:5180/api/mcp/oauth/callback`.
- *Testar conexão* faz o handshake e lista as ferramentas; o formulário de argumentos é montado a partir do schema da ferramenta.
- *Buscar casos oficiais* mostra a prévia; os escolhidos são importados para um plano novo/existente,
  guardando o ID oficial (`referencia`) para não duplicar em importações futuras.
- Dentro de um plano de teste, o botão **Importar casos oficiais (MCP)** traz os casos direto para aquele plano.
- O mapeamento aceita campos em português ou inglês (`titulo/title`, `passos/steps`, `resultado_esperado/expected_result`…)
  e listas em `casos`, `test_cases`, `items`, `data`… ou em `structuredContent`.

## Arquitetura (backend)

```
backend/src/
├── Domain/                      # regras de negócio puras (sem Laravel)
│   ├── Shared/Exceptions/       # DomainException (422) e EntidadeNaoEncontradaException (404)
│   ├── PlanoTeste/
│   │   ├── Entities/PlanoTeste.php          # agregado raiz: status, edição, concluir/reabrir
│   │   ├── Enums/StatusPlano.php            # rascunho → em_execucao → concluido
│   │   ├── ValueObjects/ResumoExecucao.php  # totais e percentuais
│   │   └── Repositories/PlanoTesteRepositoryInterface.php
│   ├── CasoTeste/  (Entities, Enums/Prioridade|OrigemCaso, Repositories)
│   ├── Execucao/   (Entities, Enums/ResultadoExecucao, Repositories)
│   ├── Modulo/          # módulo + tag de departamento
│   ├── RegraNegocio/    # regra, fluxo PM/PO, ExtratorMarcadores (tags -> casos)
│   ├── Cofre/           # Documento, Categoria, Arquivo
│   ├── Backlog/         # Backlog, PadraoBacklog, Montador de prompt, Interpretador da resposta
│   └── IntegracaoMcp/   # ConexaoMcp, MapeadorCasosExternos
├── Application/                 # casos de uso (orquestram domínio + repositórios)
│   ├── Shared/TransactionManagerInterface.php
│   ├── PlanoTeste/  DTOs, Services/ResultadosDoPlano, UseCases/{Criar,Atualizar,Obter,Listar,Excluir,AlterarStatus}
│   ├── CasoTeste/   DTOs, UseCases/{Adicionar,Atualizar,Remover}CasoTeste
│   ├── Execucao/    DTOs, UseCases/{RegistrarExecucao,ListarExecucoesDoCaso}
│   ├── CasoTeste/Services/CriadorCasosEmPlano.php  # regra/MCP/backlog -> casos (sem duplicar)
│   ├── Modulo, RegraNegocio, Cofre, Backlog, IntegracaoMcp/UseCases
│   ├── Backlog/Ports/GeradorBacklogInterface.php     # porta da IA
│   └── IntegracaoMcp/Ports/ClienteMcpInterface.php   # porta do MCP
├── Infrastructure/              # detalhes técnicos
│   ├── Persistence/Eloquent/Models/        # models Eloquent (só persistência)
│   ├── Persistence/Eloquent/Repositories/  # implementações dos repositórios + mapeamento ↔ entidades
│   ├── Persistence/LaravelTransactionManager.php
│   ├── Storage/ArmazenamentoLocal.php        # arquivos do cofre
│   ├── IA/ClaudeGeradorBacklog.php           # Messages API do Claude
│   ├── Mcp/ClienteMcpHttp.php                # cliente MCP Streamable HTTP (JSON e SSE)
│   └── Providers/DomainServiceProvider.php  # bind interface → implementação
└── Interfaces/                  # entradas
    ├── Mcp/                     # servidor MCP para o Claude: ServidorMcp (JSON-RPC), RegistroFerramentas, McpController
    └── Http/                    # API REST usada pelo frontend
        ├── Controllers/         # finos: Request → DTO → caso de uso → JSON
        └── Requests/            # validação de formato (FormRequest)
```

Dependências só apontam para dentro: `Interfaces → Application → Domain` e `Infrastructure → Domain/Application`.
O domínio não conhece Laravel nem Eloquent (os testes unitários dele rodam sem o framework).

**Regras de negócio no domínio**
- Plano nasce como *rascunho*; a primeira execução registrada muda para *em execução*.
- Plano *concluído* não aceita edição, novos casos, remoção de casos nem execuções — é preciso reabrir.
- Execução *falhou* ou *bloqueado* exige observação.
- O resultado atual de um caso é o da última execução; o histórico completo fica guardado.

**Tabelas (migrations em `backend/database/migrations`)**
- `planos_teste` 1─N `casos_teste` (+ `origem`, `referencia`) 1─N `execucoes_teste`
- `modulos` 1─N `regras_negocio` 1─N `regras_negocio_versoes`
- `categorias_documento` 1─N `documentos` N─1 `modulos` / `regras_negocio`
- `padroes_backlog` 1─N `backlogs` · `conexoes_mcp`

## API

| Método | Rota                              | Descrição                         |
|--------|-----------------------------------|-----------------------------------|
| GET    | /api/planos?busca=&status=        | lista planos com resumo           |
| POST   | /api/planos                       | cria plano                        |
| GET    | /api/planos/{id}                  | plano + casos + resumo            |
| PUT    | /api/planos/{id}                  | atualiza plano                    |
| DELETE | /api/planos/{id}                  | exclui plano (cascata)            |
| POST   | /api/planos/{id}/concluir         | conclui                           |
| POST   | /api/planos/{id}/reabrir          | reabre                            |
| POST   | /api/planos/{id}/casos            | adiciona caso                     |
| PUT    | /api/casos/{id}                   | atualiza caso                     |
| DELETE | /api/casos/{id}                   | remove caso                       |
| GET    | /api/casos/{id}/execucoes         | histórico de execuções            |
| POST   | /api/casos/{id}/execucoes         | registra execução                 |

### Novas rotas da API

| Recurso | Rotas |
|---|---|
| Módulos | `GET/POST /api/modulos`, `PUT/DELETE /api/modulos/{id}` |
| Regras | `GET/POST /api/regras`, `GET/PUT/DELETE /api/regras/{id}`, `POST /api/regras/analisar`, `POST /api/regras/{id}/fluxo/{enviar\|retornar\|reabrir}`, `POST /api/regras/{id}/parecer`, `GET /api/regras/{id}/versoes`, `POST /api/regras/{id}/gerar-plano` |
| Cofre | `GET/POST/PUT/DELETE /api/cofre/categorias`, `GET/POST /api/cofre/documentos` (multipart), `PUT/DELETE /api/cofre/documentos/{id}`, `GET /api/cofre/documentos/{id}/download` |
| Backlog | `GET /api/backlog/configuracao`, `GET/POST/PUT/DELETE /api/backlog/padroes`, `GET/POST /api/backlogs`, `GET/DELETE /api/backlogs/{id}`, `POST /api/backlogs/{id}/resposta`, `POST /api/backlogs/{id}/gerar-plano` |
| MCP | `GET/POST /api/mcp/conexoes`, `PUT/DELETE /api/mcp/conexoes/{id}`, `POST /api/mcp/conexoes/{id}/testar`, `POST /api/mcp/conexoes/{id}/casos`, `POST /api/mcp/conexoes/{id}/importar` |

## Frontend

```
frontend/src/
├── api/          # client fetch + planoTesteApi (todas as chamadas)
├── types/        # tipos espelhando a API
├── lib/          # markdown (render das tags), utilidades (diff, export)
├── components/   # Modal, abas, upload, destino de plano, ImportadorMcp, editor da regra…
└── pages/        # Planos, Releases, Regras/Regra, Cofre, Backlogs/BacklogNovo/BacklogDetalhe, IntegracaoMcp, Modulos
    (components/release/: abas do plano de release: visão geral, casos do Flow, análise de commit, código, sincronização, critérios)
```

O Vite faz proxy de `/api` para o container da API, então não há configuração de CORS.

## Rodando sem Docker (opcional)

```bash
cd backend && cp .env.example .env   # ajuste DB_HOST=127.0.0.1 e DB_PORT=3310
composer install && php artisan key:generate && php artisan migrate --seed && php artisan serve --port=8090
cd ../frontend && npm install && npm run dev
```
