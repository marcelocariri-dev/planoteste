# Plano de implementação: Releases do Flow, Análise de Commit (Brainiac + git local), Consulta de Código do SoftcomShop e Parâmetros de QA no "Plano de Teste"

Este plano é autocontido e foi feito para outro agente executar. Os caminhos são relativos a `/var/www/plano-teste/plano-teste` (repositório git, branch `master`, último commit `b836520`), salvo indicação em contrário.

---

## 0. O que foi verificado no ambiente

### 0.1 Plano de Teste: arquitetura atual

**Backend**
- Namespace raiz `Src\`, em `backend/src/{Domain,Application,Infrastructure,Interfaces}`.
- **Entidades** são classes `final` com construtor privado, `criar()`, `restaurar()`, `toArray()` e `definirId()`. Validação lança `Src\Domain\Shared\Exceptions\DomainException` (vira HTTP 422). Inexistência lança `EntidadeNaoEncontradaException::para('X', $id)` (vira 404); isso está configurado em `backend/bootstrap/app.php`.
- **Repositórios**:
  - interface em `Src\Domain\<Ctx>\Repositories\XRepositoryInterface`;
  - implementação em `Src\Infrastructure\Persistence\Eloquent\Repositories\EloquentXRepository`, com `paraEntidade()` privado;
  - models em `...\Eloquent\Models\XModel` (com `$table`, `$fillable` e `$casts`);
  - o binding fica no array `$bindings` de `backend/src/Infrastructure/Providers/DomainServiceProvider.php`.
- **Portas de integração**: a convenção do repositório é `Src\Application\<Ctx>\Ports\...Interface`. Exemplo: `Application/IntegracaoMcp/Ports/ClienteMcpInterface.php`, implementada por `Infrastructure/Mcp/ClienteMcpHttp.php`. Siga essa convenção para as novas portas, e não Domain.
- **Casos de uso**: `Src\Application\<Ctx>\UseCases\X` com método `executar(...)`, que devolve arrays. Transações usam `TransactionManagerInterface::executar(fn)`.
- **Controllers e requests**:
  - controllers em `Src\Interfaces\Http\Controllers\XController` devolvem `response()->json(['data' => ...])`;
  - FormRequests em `Src\Interfaces\Http\Requests`, com um método estático `regras()` que é reutilizado pelo MCP (veja `RegistrarCorrecaoRequest::regras()`);
  - rotas em `backend/routes/api.php`, com `->whereNumber('id')`.

**Servidor MCP**
- Arquivos em `backend/src/Interfaces/Mcp/`:
  - `McpController` (transporte);
  - `ServidorMcp` (JSON-RPC, com a constante `INSTRUCOES` e `chamarFerramenta` validando `$ferramenta->regras` via `Validator`);
  - `Ferramenta` (definição);
  - `RegistroFerramentas` (661 linhas).
- As ferramentas são criadas em `RegistroFerramentas::registrar()` com `$this->nova(nome, titulo, descricao, propriedades(JSON Schema), obrigatorios, regrasLaravel, somenteLeitura, closure)`. Use os auxiliares `self::texto()`, `self::inteiro()`, `self::opcoes()` e `self::valores(Enum::class)`.
- Os prompts ficam em `prompts()` (metadados) e `montarPrompt()` (um `match` com heredoc).
- Retornar um array vira `structuredContent`. Retornar uma string vira texto.
- Os testes do MCP estão em `backend/tests/Feature/ServidorMcpTest.php`, com os helpers `rpc()` e `ferramenta()`.
- Hoje são 25 ferramentas.

**Domínio já existente que vamos reaproveitar**
- `Domain/PlanoTeste/Entities/PlanoTeste.php`: tipo `geral|correcao`, critérios CA-xx em JSON (`mesclarCriterios`, `avaliarCriterio`, `normalizarCodigo`), `CAMPOS_RASTREABILIDADE`.
- `Domain/PlanoTeste/Enums/VeredictoCorrecao::calcular(array $criterios, array $resultadosCasos)`: o veredito é reutilizável por caso do Flow.
- `Application/Correcao/UseCases/RegistrarValidacaoCorrecao.php`: modelo de registro idempotente. Usa `CriadorCasosEmPlano` e a referência `correcao:{ticket}:{CT-xx}`, e grava os critérios cobertos em `pre_condicoes` como texto "Critérios cobertos: ...".
- `Domain/CasoTeste/Entities/CasoTeste.php`: campos origem, referencia e moduloId. `Domain/CasoTeste/Enums/OrigemCaso`.

**Cliente MCP e frontend**
- O cliente MCP OAuth PKCE fica em `Infrastructure/Mcp/OAuthMcp.php` e `ClienteMcpHttp.php`, e as conexões na tabela `conexoes_mcp`.
- Frontend: `frontend/src/App.tsx` (menu e rotas), `pages/PlanoDetalhePage.tsx` (293 linhas), `components/Abas.tsx` (componente genérico de abas), `components/CorrecaoCard.tsx`, `api/client.ts` (`request<T>(method,url,body)` devolve `json.data`), `api/planoTesteApi.ts`, `api/produtoApi.ts` e `types/index.ts`.

**Docker e testes**
- `docker-compose.yml`: plano-teste-api (php:8.3-cli, roda como root, `./backend:/var/www/html`, `artisan serve`), plano-teste-web (node, Vite com proxy `/api`) e plano-teste-db.
- `docker-compose.softcomshop.yml` liga à rede `${SOFTCOMSHOP_NETWORK:-softcomshop_default}`.
- `docker/php/Dockerfile` já instala `git`.
- `QUEUE_CONNECTION=sync`, não existe scheduler, e `routes/console.php` só tem `inspire`.

### 0.2 SoftcomShop (`/var/www/softcomshop`)

**Repositórios git** (confirmado)
- **Raiz**: é um repo git, branch `release/03.07.00`, dono `www-data`. O `.gitignore` ignora `/vendor`, então os módulos não são versionados pela raiz.
- **Módulos próprios** em `vendor/softcomtecnologia/` com `.git` próprio:

  | Módulo | Dono | Observação |
  |---|---|---|
  | `softcom-laravel` | cariri | branch `hotfix/03.07.02`; remoto `http://10.0.0.20:8080/r/softcom-laravel.git`; 643 MB; cerca de 55 submódulos `*-laravel` (pdv, vendas, nfenfce, financeiro…) |
  | `softcom-api-tools` | www-data | |
  | `softcom-frontend` | www-data | 800 MB |
  | `softcom-registro` | www-data | |
  | `softcompay-service` | www-data | |

- Os repositórios cujo dono é `www-data` dão `fatal: detected dubious ownership`, então é obrigatório configurar `safe.directory`.
- Os demais pacotes em `vendor/softcomtecnologia` (fractal, html, mpdf, nfephp…) não têm `.git`.

**Commits e migrations**
- Os commits começam pelo número do caso do Flow, por exemplo `c33b14425 104916 - Atualizando DANFE` e `d4c2fccb2 104671 Fiscal Analítico...`. Cerca de 40% dos últimos 300 têm esse padrão. Por isso, `git log --all --grep=^<numero>` encontra o commit.
- Ressalva: em testes com casos "Aguardando Teste" (104927, 104303), nada foi achado localmente. O repositório pode não estar atualizado: é preciso `git fetch` no host.
- Migrations ficam em `database/migrations/` (raiz) e em `softcom-laravel/<modulo>-laravel/src/Database/Migrations/`. Também existe `ta-em-ordem-componentes/src/database/migrations`.

**Regras de negócio e arquivos sensíveis**
- Regras de negócio escritas ficam em `softcom-laravel/{laravel,api-financeiro-laravel,vendas-laravel,producao-manipulacao-laravel}/regras-de-negocio/` (veja `softcom-laravel/AGENTS.md`).
- Arquivos sensíveis que precisam ser bloqueados: `/var/www/softcomshop/clientes/` (dados de clientes), `.env*`, `certs/` (nfephp), `storage/`, `*.pem|*.pfx|*.key`.
- Existe `graphify-out/` na raiz e em `softcom-laravel/graphify-out/` (GRAPH_REPORT.md e graph.json), útil como contexto.
- O git do host é a versão 2.53. A imagem php:8.3 (Debian bookworm) traz git 2.39, que suporta `GIT_CONFIG_COUNT`.

### 0.3 MCPs remotos (descoberto com as sessões autenticadas)

**SoftFlow**

Ferramentas disponíveis: `softflow_eu`, `softflow_buscar_opcoes`, `softflow_buscar_casos`, `softflow_consultar_caso`, `softflow_agenda`, `softflow_preparar_caso(s)` e `softflow_abrir_caso(s)`.
- `softflow_buscar_opcoes(tipo: produto|versao|modulo|projeto|pessoa|categoria|importancia|origem|status, busca, produto_id)`.
- `softflow_buscar_casos(produto_id, versao (texto ou id), status[] por nome ou id, dev_id, qa_id, modulo, setor, texto, tipo CASO|REPORT, aberto_de/ate, producao_de/ate, cursor)`, com 20 casos por página.
- `softflow_consultar_caso(registro, secoes[])`.

Limitações e dados de referência:
- **Não existe ferramenta para alterar status nem para anotar caso.**
- Status (id): Aberto(1), Em Desenvolvimento(2), Aguardando Teste(3), Retorno(4), Requisito Incompleto(8), Concluido(9), Suspenso(10).
- Produto SOFTCOMSHOP = 92 (SQUAD CLOUD).
- Versões (id): 3.09.00(4786), 3.08.03(4803), 3.08.02(4802), 3.08.01(4801), 3.08.00(4751), 3.07.03(4754), 3.07.02(4753). Pseudo-versões: BUG(4200), MELHORIA(4168), MIGRACAO(4341), GALCAI(4528), A.A.A(4063).
- 477 casos "Aguardando Teste" no produto 92, em 24 páginas.
- A saída vem em markdown, linha a linha:
  `- #104981 · SOFTCOMSHOP > Abrir PDV: erro 401 ... · SOFTCOMSHOP 3.07.02 · AGUARDANDO TESTE · dev Vitorino · aberto em 03/12/2026 · https://softflow.hostsoftcom.cloud/casos/104981`
  A próxima página vem em `cursor "..."`.
- O SoftFlow aceita registro dinâmico de cliente OAuth (`/api/oauth/register`, PKCE S256, escopo `softflow`). O `OAuthMcp` existente funcionaria, mas o coordenador definiu que **a IA (Claude Code) é a ponte com o Flow**: ela lê o Flow e envia os casos estruturados ao MCP plano-teste. O backend **não** chama o Flow nesta entrega. A porta já fica pronta para uma escrita futura.

**Brainiac**
- `brainiac_search(request:{query, vault: engenharia|operacao, product:'softcomshop', version, limit<=10})` e `brainiac_read(document_id, revision_id)`.
- Existem notas por caso, `casos/<numero>.md`, sob `engenharia/setores/squad-cloud/softcomshop/...`, e um `schema.md` por módulo, atualizado quando há migration.
- A análise precisa guardar `brainiac_documento` (path ou id) e `revision_id`.

### 0.4 Convenção de versão

| Versão | Tipo |
|---|---|
| `X.YY.00` | `release` |
| `X.YY.NN` com NN > 0 | `hotfix` |
| Qualquer outra (BUG, MELHORIA, MIGRACAO, GALCAI…) | `outro` |

Normalize para a forma do Flow, `3.07.02`, e guarde também a forma do branch git, `03.07.02`. Assim é possível achar `hotfix/03.07.02` e `release/03.07.00`.

---

## 1. Modelo de dados

### 1.1 Visão geral
- **Release** (versão do Flow) tem 1 **Plano de teste** do tipo `release`.
- O plano tem N **Casos do Flow** (os casos/tickets). Cada caso do Flow tem seus critérios CA-xx em JSON, N casos de teste, N análises de commit e N consultas de código.
- Mudança de status de um caso do Flow gera uma linha em **sincronizacoes_flow** (outbox).
- Um caso de teste ganha `caso_flow_id` e os parâmetros de QA. Uma execução ganha severidade, defeito e evidência.

### 1.2 Migrations a criar

Pasta `backend/database/migrations/`. Use classes anônimas `return new class extends Migration`, com `comment()` em português, como as existentes.

**1) `2026_12_03_000001_create_releases_table.php`**
```php
Schema::create('releases', function (Blueprint $t) {
    $t->id();
    $t->string('produto', 100)->default('SOFTCOMSHOP');
    $t->unsignedInteger('flow_produto_id')->nullable()->comment('Ex.: 92');
    $t->string('versao', 50)->comment('Forma do Flow: 3.07.02');
    $t->string('versao_git', 50)->nullable()->comment('Forma do branch: 03.07.02');
    $t->unsignedInteger('flow_versao_id')->nullable()->comment('Ex.: 4753');
    $t->string('tipo', 10)->comment('release | hotfix | outro');
    $t->string('branch', 120)->nullable()->comment('hotfix/03.07.02 | release/03.07.00');
    $t->string('status', 20)->default('planejada')->comment('planejada | em_teste | aprovada | reprovada | liberada | cancelada');
    $t->date('data_prevista')->nullable();
    $t->date('data_inicio_testes')->nullable();
    $t->date('data_fim_testes')->nullable();
    $t->date('data_liberacao')->nullable();
    $t->dateTime('ultima_importacao_em')->nullable();
    $t->text('observacoes')->nullable();
    $t->timestamps();
    $t->unique(['produto', 'versao']);
    $t->index(['tipo', 'status']);
});
```

**2) `2026_12_03_000002_add_release_e_parametros_qa_to_planos_teste_table.php`**: adiciona colunas em `planos_teste`.
- `release_id`: FK nullable para releases, `nullOnDelete`, `after('id')`, com `unique` (um plano por release).
- `objetivo` text nullable.
- `escopo` text nullable (markdown).
- `fora_escopo` text nullable.
- `abordagem` text nullable (estratégia, tipos e técnicas).
- `ambiente` string(150) nullable (ex.: "Homologação 3.07.02, base X").
- `criterios_entrada` json nullable: lista de `{descricao, atendido: bool|null}`.
- `criterios_saida` json nullable: lista de `{descricao, atendido: bool|null}`. Os critérios numéricos ficam nas colunas abaixo.
- `criterios_suspensao` text nullable (quando suspender ou retomar os testes).
- `meta_execucao` decimal(5,2) default 100.00 (%).
- `meta_aprovacao` decimal(5,2) default 95.00 (%).
- `limite_defeitos_criticos` unsignedTinyInteger default 0 (abertos permitidos).
- `limite_defeitos_altos` unsignedTinyInteger default 0.
- `data_inicio_testes` date nullable; `data_fim_testes` date nullable.
- `decisao_go_no_go` string(20) nullable (`go | no_go | go_com_ressalvas`): a decisão humana registrada.
- `decisao_justificativa` text nullable; `decisao_por` string(100) nullable; `decisao_em` dateTime nullable.

O `down()` remove a FK e as colunas.

**3) `2026_12_03_000003_create_casos_flow_table.php`**
```php
Schema::create('casos_flow', function (Blueprint $t) {
    $t->id();
    $t->foreignId('release_id')->constrained('releases')->cascadeOnDelete();
    $t->foreignId('plano_id')->nullable()->constrained('planos_teste')->nullOnDelete();
    $t->foreignId('modulo_id')->nullable()->constrained('modulos')->nullOnDelete();
    $t->unsignedInteger('numero')->comment('Número do caso no Flow, ex.: 104981');
    $t->string('resumo', 500);
    $t->string('tipo_abertura', 10)->nullable()->comment('CASO | REPORT');
    $t->string('modulo_flow', 120)->nullable();
    $t->string('versao_flow', 50)->nullable();
    $t->string('status_flow', 40)->comment('Último status lido do Flow (nome): Aguardando Teste...');
    $t->unsignedSmallInteger('status_flow_id')->nullable();
    $t->string('status_qa', 20)->default('pendente')->comment('pendente | em_teste | aprovado | reprovado | bloqueado');
    $t->string('status_sincronizacao', 20)->default('sincronizado')->comment('sincronizado | pendente | erro');
    $t->string('dev', 100)->nullable();
    $t->string('qa', 100)->nullable();
    $t->string('importancia', 20)->nullable();
    $t->date('aberto_em')->nullable();
    $t->string('url', 300)->nullable();
    $t->json('criterios_aceite')->nullable()->comment('Mesmo formato do plano de correção: [{codigo CA-01, descricao, status, evidencia, avaliado_em, avaliado_por}]');
    $t->longText('analise')->nullable()->comment('Resumo da IA (markdown)');
    $t->string('parecer', 500)->nullable();
    $t->dateTime('importado_em')->nullable();
    $t->dateTime('status_qa_em')->nullable();
    $t->string('status_qa_por', 100)->nullable();
    $t->timestamps();
    $t->unique(['release_id', 'numero']);
    $t->index('numero');
    $t->index(['plano_id', 'status_qa']);
});
```

**4) `2026_12_03_000004_add_parametros_qa_to_casos_teste_table.php`**: adiciona colunas em `casos_teste`.
- `caso_flow_id`: FK nullable para `casos_flow`, `nullOnDelete`, `after('plano_id')`.
- `numero` string(20) nullable (CT-01).
- `tipo_teste` string(20) default `funcional`. Valores: `funcional | regressao | smoke | integracao | migracao_dados | negativo | exploratorio | nao_funcional | aceitacao`.
- `tecnica` string(30) nullable. Valores: `particao_equivalencia | valor_limite | tabela_decisao | transicao_estado | caso_de_uso | exploratoria | suposicao_erro | baseada_checklist`.
- `risco_probabilidade` unsignedTinyInteger nullable (1–3); `risco_impacto` unsignedTinyInteger nullable (1–3).
- `evidencia_obrigatoria` boolean default false.
- `criterios` json nullable: códigos CA cobertos, ex. `["CA-01"]`. É a rastreabilidade estruturada; deixa de ser só texto em pre_condicoes.
- `requisito_ref` string(150) nullable (caso do Flow, regra ou história).
- `automatizado` boolean default false.

Índices: `index(['caso_flow_id'])` e `index(['plano_id','tipo_teste'])`.

**5) `2026_12_03_000005_add_severidade_to_execucoes_teste_table.php`**: adiciona colunas em `execucoes_teste`.
- `severidade` string(10) nullable (`critica|alta|media|baixa`; obrigatória quando o resultado for falhou).
- `defeito_ref` string(150) nullable (nº do caso de retorno no Flow ou link).
- `evidencia` text nullable (link ou caminho do relatório ou print; obrigatória se o caso tiver `evidencia_obrigatoria` e o resultado for passou ou falhou).
- `ambiente` string(150) nullable.
- `defeito_resolvido` boolean default false (para contar os defeitos abertos).

**6) `2026_12_03_000006_create_analises_commit_table.php`**
```php
Schema::create('analises_commit', function (Blueprint $t) {
    $t->id();
    $t->foreignId('caso_flow_id')->constrained('casos_flow')->cascadeOnDelete();
    $t->string('repositorio', 60)->comment('Alias: softcomshop | softcom-laravel | softcom-api-tools | softcom-frontend | softcom-registro | softcompay-service');
    $t->string('sha', 40)->nullable();
    $t->string('branch', 120)->nullable();
    $t->string('autor', 120)->nullable();
    $t->dateTime('data_commit')->nullable();
    $t->string('mensagem', 500)->nullable();
    $t->unsignedInteger('arquivos_qtde')->default(0);
    $t->unsignedInteger('linhas_adicionadas')->default(0);
    $t->unsignedInteger('linhas_removidas')->default(0);
    $t->json('arquivos')->nullable()->comment('[{caminho, status A|M|D|R, adicionadas, removidas, modulo, migration, critico}]');
    $t->json('modulos_afetados')->nullable()->comment('["pdv-laravel","nfenfce-laravel"]');
    $t->boolean('tem_migration')->default(false);
    $t->boolean('migration_destrutiva')->default(false)->comment('drop/rename/change detectado');
    $t->json('migrations')->nullable()->comment('[{caminho, operacoes:["addColumn",...], destrutiva}]');
    $t->boolean('altera_regra_critica')->default(false);
    $t->json('regras_criticas')->nullable()->comment('[{descricao, arquivo?, motivo, fonte: heuristica|ia|brainiac}]');
    $t->unsignedTinyInteger('risco_probabilidade')->default(1);
    $t->unsignedTinyInteger('risco_impacto')->default(1);
    $t->string('risco_nivel', 10)->default('baixo')->comment('baixo | medio | alto | critico (P x I)');
    $t->text('risco_justificativa')->nullable();
    $t->longText('resumo_brainiac')->nullable();
    $t->json('brainiac_documentos')->nullable()->comment('[{document_id, path, revision_id, titulo}]');
    $t->json('criterios_sugeridos')->nullable()->comment('Textos de critérios de aceite propostos');
    $t->json('areas_regressao')->nullable()->comment('Telas/rotinas que precisam de regressão');
    $t->string('fonte_fatos', 20)->default('git_local')->comment('git_local | ia | manual');
    $t->string('registrado_por', 100)->nullable();
    $t->timestamps();
    $t->unique(['caso_flow_id', 'repositorio', 'sha']);
    $t->index(['tem_migration', 'altera_regra_critica']);
});
```

**7) `2026_12_03_000007_create_consultas_codigo_table.php`**
```php
Schema::create('consultas_codigo', function (Blueprint $t) {
    $t->id();
    $t->foreignId('plano_id')->nullable()->constrained('planos_teste')->cascadeOnDelete();
    $t->foreignId('caso_flow_id')->nullable()->constrained('casos_flow')->cascadeOnDelete();
    $t->foreignId('caso_teste_id')->nullable()->constrained('casos_teste')->nullOnDelete();
    $t->string('pergunta', 1000);
    $t->longText('conclusao')->comment('O que foi dito sobre o código (markdown)');
    $t->json('referencias')->nullable()->comment('[{repositorio, caminho, linha_inicio, linha_fim, ref, trecho (máx. 4000 chars)}]');
    $t->json('tags')->nullable();
    $t->string('autor_tipo', 10)->default('ia')->comment('ia | humano');
    $t->string('autor', 100)->nullable();
    $t->string('confianca', 10)->nullable()->comment('alta | media | baixa');
    $t->timestamps();
    $t->index(['plano_id', 'created_at']);
    $t->index('caso_flow_id');
});
```

**8) `2026_12_03_000008_create_sincronizacoes_flow_table.php`** (a outbox)
```php
Schema::create('sincronizacoes_flow', function (Blueprint $t) {
    $t->id();
    $t->foreignId('caso_flow_id')->constrained('casos_flow')->cascadeOnDelete();
    $t->unsignedInteger('numero_caso');
    $t->string('operacao', 20)->default('alterar_status')->comment('alterar_status | anotar');
    $t->string('status_qa', 20)->comment('Status local que originou: aprovado | reprovado | bloqueado | em_teste');
    $t->string('status_flow_destino', 40)->nullable()->comment('Nome no Flow: Concluido | Retorno | Requisito Incompleto');
    $t->unsignedSmallInteger('status_flow_destino_id')->nullable();
    $t->text('anotacao')->comment('Texto pronto para colar no Flow');
    $t->string('situacao', 20)->default('pendente')->comment('pendente | processando | sincronizado | erro | descartado | manual');
    $t->unsignedSmallInteger('tentativas')->default(0);
    $t->text('ultimo_erro')->nullable();
    $t->string('chave_idempotencia', 120)->unique();
    $t->string('solicitado_por', 100)->nullable();
    $t->string('sincronizado_por', 100)->nullable()->comment('adapter | ia | humano');
    $t->dateTime('sincronizado_em')->nullable();
    $t->timestamps();
    $t->index(['situacao', 'created_at']);
});
```

### 1.3 Enums e domínio

**Enum alterado**
- `Domain/PlanoTeste/Enums/TipoPlano`: incluir `case RELEASE = 'release'`, rótulo "Release/Hotfix".

**Contexto `Release`**
- `Domain/Release/Enums/TipoRelease` (`release|hotfix|outro`) e `StatusRelease`.
- `Domain/Release/Services/ClassificadorVersao`: método estático `classificar(string $versao): array{versao, versao_git, tipo, branch}`.
  - Regex `^0?(\d+)\.(\d{2})\.(\d{2})$`: patch `00` vira release; qualquer outro patch vira hotfix; o resto vira `outro`.
  - `branch` = `release/0X.YY.00` ou `hotfix/0X.YY.NN`.
- `Domain/Release/Entities/Release.php`: `criar`, `restaurar`, `atualizarDatas`, `iniciarTestes`, `registrarImportacao`, `toArray`.
- `Domain/Release/Repositories/ReleaseRepositoryInterface`: `buscarPorId`, `buscarPorVersao(produto, versao)`, `listar(tipo?, status?)`, `salvar`.

**Contexto `Flow`**
- `Domain/Flow/Enums/StatusQaCaso` (`pendente|em_teste|aprovado|reprovado|bloqueado`) e `SituacaoSincronizacao`.
- `Domain/Flow/Entities/CasoFlow.php`. Reaproveita a lógica de critérios: **extrair** de `PlanoTeste` um Value Object `Domain/PlanoTeste/ValueObjects/CriteriosAceite` (imutável), com `mesclar(array)`, `avaliar(codigo, atendido, evidencia, por, em)`, `possui`, `codigos`, `resumo`, `toArray` e o estático `normalizarCodigo`.
  - `PlanoTeste` passa a delegar para esse VO, mantendo a mesma API pública e o mesmo formato JSON, para não quebrar `tests/Unit/Domain/CorrecaoTest.php`.
  - Se a refatoração ficar arriscada, duplique a lógica num trait `Domain/PlanoTeste/Concerns/GerenciaCriterios`, mas prefira o VO.
  - `CasoFlow::alterarStatusQa(StatusQaCaso, por)` muda o status, carimba `status_qa_em` e marca `status_sincronizacao=pendente`.
- `Domain/Flow/Entities/SincronizacaoFlow.php`: `criar(...)`, `marcarSincronizada(por)`, `marcarErro(msg)`, `descartar()` e `marcarManual(por)`.
- Repositórios: `CasoFlowRepositoryInterface` (`buscarPorId`, `buscarPorNumero(int, ?releaseId)`, `listarPorPlano`, `salvar`) e `SincronizacaoFlowRepositoryInterface` (`listar(situacao?)`, `pendentesDoCaso`, `salvar`, `buscarPorId`).
- `Domain/Flow/Services/MapeadorStatusFlow`: recebe o mapa vindo de config e devolve `{nome, id}` do Flow para cada `StatusQaCaso`.

**Contexto `Codigo`**
- `Domain/Codigo/Entities/AnaliseCommit.php` e `ConsultaCodigo.php`, com os respectivos repositórios.
- `Domain/Codigo/Services/ClassificadorArquivosCommit`: puro, testável, recebe as regras de config no construtor.
  - `ehMigration(caminho)`: regex `#(^|/)(database|Database)/(migrations|Migrations)/[^/]+\.php$#`, ou `\.sql$`.
  - `operacoesMigration(conteudo)`: detecta `Schema::create|table|drop|dropIfExists|dropColumn|renameColumn|->change()|DB::statement|DB::update`. Destrutiva = drop, rename, change ou update em massa.
  - `moduloDoCaminho(caminho)`: primeiro segmento `*-laravel`, ou o alias do repositório.
  - `ehCritico(caminho)`: true se o caminho contém `regras-de-negocio/`, OU se o módulo está na lista `modulos_criticos`, OU se o nome do arquivo casa com `termos_criticos`. Devolve o motivo.
  - `risco(arquivos, linhas, temMigration, destrutiva, critico)`:
    - **Impacto** = 3 se crítico ou destrutiva; 2 se tem migration ou mais de 10 arquivos; senão 1.
    - **Probabilidade** = 3 se mais de 20 arquivos ou mais de 500 linhas; 2 se 5 a 20 arquivos ou mais de 100 linhas; senão 1.
    - **Nível** = P×I: 1–2 baixo, 3–4 médio, 6 alto, 9 crítico.
- `Domain/Codigo/ValueObjects/{ArquivoAlterado, FatosCommit, TrechoCodigo, ResultadoBusca}`.

**Portas e adaptadores** (convenção do repositório: portas em Application)
- `Application/Codigo/Ports/RepositorioCodigoInterface`:
  - `repositorios(): array` (alias, caminho, branch, existe);
  - `buscar(termo, ?repo, ?pathspec, bool regex, int limite): ResultadoBusca[]`;
  - `lerArquivo(repo, caminho, ?ref, inicio, fim): TrechoCodigo`;
  - `listarArquivos(repo, ?caminho, ?padrao, limite)`;
  - `log(repo, ?grep, ?caminho, ?desde, limite, ?ref)`;
  - `commitsDoCaso(int numero): array` (varre todos os repositórios);
  - `fatosCommit(repo, sha): FatosCommit`;
  - `diffArquivo(repo, sha, caminho, maxLinhas)`.
- `Infrastructure/Codigo/RepositorioCodigoGit.php` implementa a porta (detalhes na seção 5).
- `Application/Flow/Ports/FlowStatusWriterInterface`:
  - `suportaEscrita(): bool`;
  - `aplicar(SincronizacaoFlow $s): void` (lança `FlowEscritaIndisponivelException` ou `RuntimeException`).
- `Infrastructure/Flow/FlowStatusWriterManual.php`: implementação inicial. `suportaEscrita()=false`, e `aplicar()` lança "O SoftFlow ainda não expõe ferramenta de alteração de status; aplique manualmente e marque como sincronizado."
- `Infrastructure/Flow/FlowStatusWriterMcp.php`: deixar o esqueleto **para o futuro**. Usaria `ClienteMcpInterface` com a conexão `config('flow.conexao_id')` e as ferramentas `config('flow.ferramentas.alterar_status')` e `anotar`. Ativado quando `FLOW_STATUS_WRITER=mcp` e o nome da ferramenta estiver configurado.
- Binding em `DomainServiceProvider::register()`: `FlowStatusWriterInterface` resolve para `Mcp` se `config('flow.writer')==='mcp' && config('flow.ferramentas.alterar_status')`, senão para `Manual`. Adicionar também os 5 repositórios novos e `RepositorioCodigoInterface => RepositorioCodigoGit`.

### 1.4 Config nova

**`backend/config/flow.php`**
```php
return [
  'url_casos' => env('FLOW_URL_CASOS', 'https://softflow.hostsoftcom.cloud/casos/'),
  'produto' => env('FLOW_PRODUTO', 'SOFTCOMSHOP'),
  'produto_id' => (int) env('FLOW_PRODUTO_ID', 92),
  'writer' => env('FLOW_STATUS_WRITER', 'manual'),        // manual | mcp
  'conexao_id' => env('FLOW_CONEXAO_MCP_ID'),             // conexoes_mcp.id (futuro)
  'ferramentas' => [                                      // DEPENDE DE DESCOBERTA: hoje só as de leitura existem
    'listar_versoes' => 'softflow_buscar_opcoes',
    'listar_casos' => 'softflow_buscar_casos',
    'obter_caso' => 'softflow_consultar_caso',
    'alterar_status' => env('FLOW_TOOL_ALTERAR_STATUS'),   // inexistente hoje
    'anotar' => env('FLOW_TOOL_ANOTAR'),                   // inexistente hoje
  ],
  'status' => [ // nome => id no Flow
    'Aberto' => 1, 'Em Desenvolvimento' => 2, 'Aguardando Teste' => 3, 'Retorno' => 4,
    'Requisito Incompleto' => 8, 'Concluido' => 9, 'Suspenso' => 10,
  ],
  'mapa_status_qa' => [ // status QA local -> status do Flow (null = não muda o status, só anota)
    'aprovado' => env('FLOW_STATUS_APROVADO', 'Concluido'),
    'reprovado' => env('FLOW_STATUS_REPROVADO', 'Retorno'),
    'bloqueado' => env('FLOW_STATUS_BLOQUEADO', 'Requisito Incompleto'),
    'em_teste' => null,
  ],
];
```

**`backend/config/softcomshop.php`**
```php
return [
  'caminho' => env('SOFTCOMSHOP_PATH', '/softcomshop'),
  'repositorios' => [ // alias => caminho relativo
    'softcomshop' => '.',
    'softcom-laravel' => 'vendor/softcomtecnologia/softcom-laravel',
    'softcom-api-tools' => 'vendor/softcomtecnologia/softcom-api-tools',
    'softcom-frontend' => 'vendor/softcomtecnologia/softcom-frontend',
    'softcom-registro' => 'vendor/softcomtecnologia/softcom-registro',
    'softcompay-service' => 'vendor/softcomtecnologia/softcompay-service',
  ],
  'bloqueados' => ['clientes/', '.env', '.git/', 'storage/', 'certs/', 'node_modules/', '*.pem', '*.pfx', '*.p12', '*.key', '*.crt', 'auth.json'],
  'modulos_criticos' => ['nfenfce-laravel','nfenfce2-laravel','nfse-laravel','cte-laravel','mdfe-laravel','sped-laravel','financeiro-laravel',
     'api-financeiro-laravel','recebimento-laravel','cobranca-laravel','pdv-laravel','vendas-laravel','movimentacao-laravel',
     'softcompay-laravel','integracao-bancaria-laravel','auth-laravel','softauth-laravel','softcompay-service'],
  'termos_criticos' => '/(Fiscal|Tribut|Imposto|Icms|Ipi|Pis|Cofins|Cfop|Ncm|Cst|Danfe|Nfe|Nfce|Calculo|Preco|Desconto|Estoque|Caixa|Financeiro|Titulo|Boleto|Pagamento|Comissao|Permiss|Acl)/i',
  'limites' => ['timeout' => 20, 'max_resultados' => 200, 'max_linhas_arquivo' => 400, 'max_bytes_arquivo' => 1048576, 'max_linhas_diff' => 600],
];
```

---

## 2. Parâmetros profissionais de QA (ISTQB, IEEE 829 / ISO 29119-3)

### 2.1 Viram coluna
**No plano** (migration 2):
- objetivo, escopo, fora de escopo, abordagem (estratégia), ambiente;
- critérios de entrada e de saída (listas com check);
- critérios de suspensão e retomada;
- metas numéricas: % de execução, % de aprovação, limite de defeitos críticos e altos abertos;
- janela de teste;
- decisão de go/no-go humana, com justificativa e responsável.

**No caso de teste** (migration 4):
- tipo de teste, técnica de design;
- risco (probabilidade e impacto, de 1 a 3);
- evidência obrigatória;
- critérios cobertos (rastreabilidade com CA);
- requisito de referência;
- se é automatizado.

A prioridade já existe e continua sendo "ordem de execução".

**Na execução** (migration 5):
- severidade, atributo do **defeito**, e não do caso (correto pelo ISTQB);
- referência do defeito, evidência, ambiente, defeito resolvido.

### 2.2 Valores padrão aplicados ao criar o plano de release
O caso de uso `CriarPlanoDaRelease` preenche:
- **Critérios de entrada padrão**:
  - "Build da versão {versao} implantada no ambiente de homologação";
  - "Casos do Flow em Aguardando Teste importados";
  - "Análise de commit registrada para cada caso";
  - "Massa de dados disponível";
  - "Migrations da versão aplicadas na base de homologação".
- **Critérios de saída padrão**:
  - "100% dos casos de teste de risco alto/crítico executados";
  - "≥ meta_execucao% executados";
  - "≥ meta_aprovacao% aprovados";
  - "0 defeitos críticos e 0 altos abertos";
  - "Todos os critérios de aceite avaliados";
  - "Toda migration validada por caso do tipo migracao_dados";
  - "Regressão das áreas afetadas executada".
- **Suspensão**: "Ambiente indisponível, build quebrada ou defeito bloqueante em fluxo crítico (PDV/NF-e/Financeiro)".
- **Metas**: execução 100, aprovação 95 para release; para hotfix, aprovação 100, porque o escopo é pequeno. Defeitos críticos 0 e altos 0.

### 2.3 Calculado (serviço `Application/Release/Services/MetricasQualidadeRelease`)
Nada disso é gravado no banco.

| Métrica | Cálculo |
|---|---|
| Taxa de execução | (passou + falhou + bloqueado) / total de casos de teste |
| Taxa de aprovação | passou / executados |
| Taxa de bloqueio | bloqueados / total |
| Cobertura de critérios | CA com ≥ 1 caso de teste ligado / total de CA, por caso do Flow e geral |
| Cobertura de risco | casos alto/crítico executados / casos alto/crítico |
| Cobertura de casos do Flow | casos do Flow com ≥ 1 caso de teste e ≥ 1 análise de commit / total |
| Densidade de defeitos (por caso do Flow) | execuções falhou com defeito distinto / nº de casos do Flow |
| Densidade de defeitos (por 10 arquivos) | defeitos / (Σ arquivos_qtde / 10) |
| Defeitos abertos por severidade | última execução falhou e `defeito_resolvido=false` |
| Taxa de retorno | casos do Flow reprovados / casos avaliados |
| Veredito por caso do Flow | `VeredictoCorrecao::calcular(criterios do caso, resultados dos casos de teste dele)` |
| Migrações sem validação | análises com tem_migration cujo caso do Flow não tem caso de teste `migracao_dados` que passou |

Nível de risco de cada caso de teste = P×I, com a mesma faixa da análise de commit.

**Go/No-Go sugerido** (`AvaliadorGoNoGo`): devolve `{sugestao: go|no_go|go_com_ressalvas, motivos[], criterios_saida[{descricao, atendido}]}`.
- **NO_GO** se: defeitos críticos abertos > limite; OU altos abertos > limite; OU algum caso do Flow reprovado; OU migration destrutiva sem validação.
- **GO_COM_RESSALVAS** se: metas atingidas, mas sobram critérios pendentes, bloqueios ou risco médio não coberto.
- **GO** se todos os critérios de saída forem atendidos.

A decisão final é humana e fica gravada nas colunas `decisao_*`.

---

## 3. Casos de uso (Application)

### 3.1 Release
- `Application/Release/UseCases/ImportarCasosFlow.php`, chamado pelo MCP (a IA leu o Flow). Faz upsert idempotente.
  1. Classifica a versão.
  2. Faz upsert da release por (produto, versao).
  3. Garante o plano `tipo=release`: nome `"Release 3.08.00"` ou `"Hotfix 3.07.02"`, `versao`, `projeto='SOFTCOMSHOP'`, `release_id`, com os parâmetros de QA padrão.
  4. Faz upsert de cada caso por (release_id, numero). Atualiza resumo, status_flow, dev e url; **não** sobrescreve `status_qa` nem critérios.
  5. Marca `ultima_importacao_em`.
  6. Opcionalmente marca como `fora_da_lista` (só informa) os casos que já não vieram.
  7. Devolve `{release, plano_id, casos_criados, casos_atualizados, url}`.
- `ObterRelease` (release + plano + casos do Flow com veredito, nº de análises, badges e métricas) e `ListarReleases` (com métricas resumidas por release).
- `AtualizarParametrosQa` (PUT dos campos do plano) e `RegistrarDecisaoGoNoGo`.

### 3.2 Flow
- `RegistrarCasosDoCasoFlow`: como `RegistrarValidacaoCorrecao`, mas para um caso do Flow dentro do plano da release.
  - Mescla os critérios no `CasoFlow`.
  - Cria os casos de teste com `caso_flow_id`, `numero`, `tipo_teste`, `tecnica`, risco, `criterios` e `evidencia_obrigatoria`, com `OrigemCaso::FLOW` (novo case `flow = 'Caso do Flow'`).
  - Usa a referência `flow:{versao}:{numero}:{CT-xx}` para deduplicar via `CasoTesteRepositoryInterface::referenciasDoPlano`.
  - Valida que os critérios referenciados existem.
  - Para isso, estender `CriadorCasosEmPlano` ou `CasoExtraido` com os campos novos. Alternativa mais simples: depois de criar, atualizar as colunas novas via repositório.
- `AvaliarCriteriosCasoFlow`.
- `AlterarStatusCasoFlow`: dentro de uma transação, faz duas coisas:
  1. `CasoFlow::alterarStatusQa`;
  2. cria `SincronizacaoFlow`, com `anotacao` gerada por `MontadorAnotacaoFlow` e `chave_idempotencia = "caso:{numero}:{status_qa}:" . sha1(anotacao)`. Antes, descarta (`descartado`) as pendentes anteriores do mesmo caso, para que só a última valha.
  - Depois do commit, chama `ProcessarSincronizacoesFlow` só para essa linha. Com o writer manual, ela continua `pendente` e o `ultimo_erro` explicativo fica gravado.
- `Application/Flow/Services/MontadorAnotacaoFlow`: texto pronto para colar no Flow. Formato:
  ```
  [QA - Plano de Teste] Caso #104981 – Release 3.07.02
  Resultado: APROVADO (Aprovado no escopo testado) | Status sugerido no Flow: Concluido
  Critérios: CA-01 atendido; CA-02 atendido
  Casos de teste: 4 executados (4 passou, 0 falhou, 0 bloqueado)
  Defeitos: nenhum | Evidências: <links>
  Ambiente: Homologação 3.07.02 | Avaliado por: <nome> em <data>
  Plano: http://localhost:5180/planos/{id}
  ```
  Sem dados pessoais de clientes.
- `ProcessarSincronizacoesFlow(?int $id = null)`:
  - Para cada sincronização pendente ou com erro: se `writer->suportaEscrita()`, aplica e marca sincronizado; senão, mantém pendente, sem contar tentativa.
  - Em erro: `tentativas++` e `ultimo_erro`.
- `MarcarSincronizacaoFlow(id, resultado: sincronizado|erro|descartado|manual, por, detalhe)`.
  - Ao marcar sincronizado ou manual, atualiza `casos_flow.status_flow` para o destino e `status_sincronizacao=sincronizado`.

### 3.3 Código
- `ColetarFatosCommit(repo?, sha?, numeroCaso?)`:
  1. Se não houver sha, usa `commitsDoCaso(numero)` em todos os repositórios.
  2. Para cada commit, `fatosCommit` mais `ClassificadorArquivosCommit`.
  3. Lê o conteúdo das migrations (`lerArquivo` no sha) para detectar as operações.
  4. Calcula o risco sugerido.
  5. Devolve, sem gravar.
- `RegistrarAnaliseCommit(dados)`: upsert por (caso_flow_id, repositorio, sha).
  - **Se o sha existir localmente, os fatos (arquivos, migrations, quantidades) vêm do git e prevalecem.** A IA só complementa: `resumo_brainiac`, `brainiac_documentos`, `regras_criticas` (fonte `ia` ou `brainiac`), `criterios_sugeridos`, `areas_regressao` e um risco que pode **subir** o nível, nunca baixar sem justificativa.
  - Sem o sha local: grava `fonte_fatos='ia'`, com o que a IA informou.
- `RegistrarConsultaCodigo`, `ListarConsultasCodigo`, `ConsultarCodigo` (fachada de busca, leitura, log e show para REST e MCP, aplicando os limites).

---

## 4. Ferramentas MCP novas

Todas entram em `backend/src/Interfaces/Mcp/RegistroFerramentas.php`, num bloco `// ---------- releases / flow / código`, seguindo o padrão `$this->nova(...)`.
- As regras Laravel ficam em FormRequests novos, com `regras()` estático reutilizado pelas rotas REST.
- Atualizar `ServidorMcp::INSTRUCOES` com um parágrafo sobre Releases, Flow, análise de commit e consulta de código, e com a regra "o Plano de Teste não fala com o Flow nem com o Brainiac: a IA leva os dados".
- Ferramentas de código são `somenteLeitura=true`.

| # | Nome | Somente leitura | Parâmetros (JSON) | Ação |
|---|---|---|---|---|
| 1 | `listar_releases` | sim | `{tipo?: release\|hotfix\|outro, status?}` | Releases com plano_id, nº de casos e métricas resumidas |
| 2 | `importar_casos_flow` | não | `{versao (obrig.), flow_versao_id?, produto?='SOFTCOMSHOP', flow_produto_id?=92, data_prevista? (AAAA-MM-DD), casos (obrig., 1..500): [{numero (int, obrig.), resumo (obrig.), status_flow (obrig., ex. "Aguardando Teste"), status_flow_id?, tipo?: CASO\|REPORT, modulo?, dev?, qa?, importancia?, aberto_em? (AAAA-MM-DD ou DD/MM/AAAA), url?}]}` | `ImportarCasosFlow`; idempotente pela versão e pelo número |
| 3 | `obter_release` | sim | `{release_id?} \| {versao?}` (um dos dois) | Release, plano, parâmetros de QA, casos do Flow (status QA e Flow, veredito, critérios, nº de casos de teste, badges das análises), métricas e go/no-go sugerido |
| 4 | `analisar_commit_local` | sim | `{caso (int)?, repositorio? (enum dos aliases), sha? (^[0-9a-f]{7,40}$)}`; exige caso ou sha | `ColetarFatosCommit`: commits achados, arquivos (máx. 300), migrations, críticos e risco sugerido. Avisa "não encontrado localmente: rode git fetch no host" |
| 5 | `registrar_analise_commit` | não | `{caso (int, obrig.), versao?, repositorio (obrig.), sha?, resumo_brainiac?, brainiac_documentos?: [{document_id, path?, revision_id, titulo?}], regras_criticas?: [{descricao, arquivo?, motivo, fonte?: ia\|brainiac}], criterios_sugeridos?: string[], areas_regressao?: string[], risco?: {probabilidade 1-3, impacto 1-3, justificativa}, arquivos?/tem_migration?/migrations? (só usados se o sha não existir localmente)}` | `RegistrarAnaliseCommit` |
| 6 | `registrar_casos_flow` | não | `{caso (int, obrig.), versao?, analise?, parecer?, modulo?, criterios_aceite (obrig.): (string\|{codigo?, descricao})[], casos (obrig., 1..100): [{numero?, titulo, pre_condicoes?, passos, resultado_esperado, prioridade?, tipo_teste?, tecnica?, risco_probabilidade?, risco_impacto?, evidencia_obrigatoria?, criterios?: string[]}]}` | `RegistrarCasosDoCasoFlow` |
| 7 | `avaliar_criterios_caso_flow` | não | `{caso, avaliacoes: [{codigo, atendido, evidencia?}], avaliado_por?}` | Avalia os CA do caso do Flow |
| 8 | `alterar_status_caso_flow` | não | `{caso (int), versao?, status_qa: em_teste\|aprovado\|reprovado\|bloqueado, comentario?, por?}` | `AlterarStatusCasoFlow`; devolve a sincronização criada e a `anotacao` pronta |
| 9 | `listar_sincronizacoes_flow` | sim | `{situacao?: pendente\|erro\|sincronizado\|manual\|descartado (padrão pendente), caso?}` | Lista a outbox com anotação, status de destino (nome e id) e o link do caso |
| 10 | `marcar_sincronizacao_flow` | não | `{id (int), resultado: sincronizado\|erro\|descartado, detalhe?, por?}` | `MarcarSincronizacaoFlow` |
| 11 | `listar_repositorios_codigo` | sim | `{}` | Aliases, caminho, branch atual (`git rev-parse --abbrev-ref HEAD`), último commit e se está disponível |
| 12 | `buscar_codigo` | sim | `{termo (2..200), repositorio?, caminho? (pathspec, ex. "pdv-laravel/src"), regex?: bool, ignorar_caixa?: bool=true, limite?: 1..200=50}` | `git grep` em um ou todos os repositórios: `[{repositorio, caminho, linha, texto}]` |
| 13 | `ler_arquivo_codigo` | sim | `{repositorio, caminho, linha_inicio?=1, linha_fim? (máx. +400), ref? (sha ou branch)}` | Trecho numerado |
| 14 | `listar_arquivos_codigo` | sim | `{repositorio, caminho?, padrao? (glob), limite?=200}` | `git ls-files` |
| 15 | `git_log_codigo` | sim | `{repositorio?, caso? (int; vira --grep), caminho?, desde? (AAAA-MM-DD), ref?, limite?=30}` | Commits `{sha, autor, data, mensagem, branch(es)}` |
| 16 | `git_show_codigo` | sim | `{repositorio, sha, caminho?, max_linhas?=600}` | stat, name-status e diff (truncado) |
| 17 | `registrar_consulta_codigo` | não | `{pergunta (obrig.), conclusao (obrig., markdown), caso?, plano_id?, caso_teste_id?, referencias?: [{repositorio, caminho, linha_inicio?, linha_fim?, ref?, trecho?}], tags?: string[], confianca?: alta\|media\|baixa, autor?}` | Grava o "o que foi dito do código". `autor_tipo='ia'` por padrão no MCP |
| 18 | `listar_consultas_codigo` | sim | `{caso?, plano_id?, busca?}` | Lista as consultas |

**Prompts novos** em `prompts()` e `montarPrompt()`:

**`planejar_release`**, argumentos `versao` (obrigatório, ex. 3.07.02) e `produto` (opcional, padrão SOFTCOMSHOP). Texto:
1. No SoftFlow: `softflow_buscar_opcoes(tipo=produto, busca=softcomshop)` para o id (92). Depois `softflow_buscar_opcoes(tipo=versao, produto_id=92)` para confirmar a versão e o id. Classifique: X.YY.00 = release; NN > 0 = hotfix.
2. `softflow_buscar_casos(produto_id=92, versao="{versao}", status=["Aguardando Teste"])`, paginando por `cursor` até o fim. Extraia de cada linha: número, resumo, versão, status, dev, data de abertura e url.
3. Chame `plano-teste.importar_casos_flow` com a lista. É idempotente; em lotes de até 200 casos.
4. Para cada caso:
   - a) `softflow_consultar_caso(registro, secoes=[descricao, anotacoes, relacoes])`;
   - b) `brainiac_search({query:"caso <numero>", vault:"engenharia", product:"softcomshop"})` e `brainiac_read` da nota `casos/<numero>.md` e do `schema.md` do módulo (se houver migration), anotando `document_id`, `path` e `revision_id`;
   - c) `plano-teste.analisar_commit_local(caso=<numero>)`; se não achar, use o sha citado no Brainiac ou nas anotações e chame com `sha`;
   - d) investigue o código com `buscar_codigo`, `ler_arquivo_codigo` e `git_show_codigo`, e registre o que concluiu com `registrar_consulta_codigo` (pergunta, conclusão, referências com linhas);
   - e) `registrar_analise_commit`, com o resumo do Brainiac, as regras críticas alteradas e os critérios sugeridos;
   - f) `registrar_casos_flow`, com critérios de aceite observáveis e casos positivos, negativos e de regressão. Tipo `migracao_dados` obrigatório se houver migration; risco P×I coerente com a análise; `evidencia_obrigatoria=true` para risco alto ou crítico.
5. `obter_release(versao)` e um resumo: casos sem commit, casos com migration ou regra crítica, risco e cobertura.

Restrições do prompt: não altere status no Flow (não há ferramenta); nunca envie dados de clientes, tokens ou senhas; cite documento e revisão do Brainiac.

**`fechar_release`**, argumento `versao`:
- leia `obter_release`;
- para cada caso avaliado, use `alterar_status_caso_flow`;
- liste `listar_sincronizacoes_flow` e apresente as anotações prontas para o humano aplicar no Flow;
- peça confirmação antes de `marcar_sincronizacao_flow`.

---

## 5. Acesso ao código do SoftcomShop (segurança)

`Infrastructure/Codigo/RepositorioCodigoGit.php`:
- Usa `Symfony\Component\Process\Process` com **array de argumentos**, nunca shell, e timeout de `config('softcomshop.limites.timeout')`.
- Todo comando é `['git', '--no-optional-locks', '-C', $raizRepo, ...]`, com o ambiente `GIT_TERMINAL_PROMPT=0`, `GIT_OPTIONAL_LOCKS=0`, `GIT_CONFIG_COUNT=1`, `GIT_CONFIG_KEY_0=safe.directory`, `GIT_CONFIG_VALUE_0=*`. Isso vale também no compose; ver a seção 7.

**Validação de entradas**
- `repositorio`: somente aliases de `config('softcomshop.repositorios')`.
- `sha` e `ref`: regex `^(?!-)[A-Za-z0-9._/~^-]{1,120}$`, e depois `git rev-parse --verify --quiet <ref>^{commit}`. Sempre passar `--end-of-options` antes de refs e pathspecs.
- `caminho`:
  - rejeitar `..`, caminho absoluto, `\0` e `:` inicial (magic pathspec);
  - `realpath(raiz/caminho)` precisa começar com `realpath(raiz) . '/'`, o que bloqueia symlinks para fora da raiz;
  - aplicar a lista `bloqueados` (prefixo ou glob via `fnmatch`).
- Leitura com `ref`: `git show <ref>:<caminho>`, com o caminho validado pelas mesmas regras textuais.
- `termo` vai para `git grep` depois de `-e`. Com `regex=false`, usar `-F`. Com `-I`, binários são ignorados.

**Limites**
- `max_resultados`, `max_linhas_arquivo` e `max_bytes_arquivo`. Arquivos maiores retornam só o trecho pedido, lido com `SplFileObject`.
- Diff truncado em `max_linhas_diff`, com a marcação `[truncado]`.

**Comandos usados**
- `git grep -n -I --no-color [-i] [-F|-E] -e <termo> --end-of-options HEAD -- <pathspec>`. Usar `HEAD` evita ler arquivos não versionados, como node_modules.
- `git ls-files`.
- `git log --all --format=%H%x1f%an%x1f%aI%x1f%s --grep=^<numero>([^0-9]|$) -E -n N`.
- `git show --format= --numstat -M <sha>` e `--name-status`. Em merge, usar `git diff --numstat <sha>^1 <sha>`.
- `git branch -a --contains <sha>` (opcional, com limite).
- **Nunca** usar `status`, `fetch`, `checkout`, `config` (escrita) ou qualquer comando que escreva.

**Disponibilidade e higiene**
- Se `SOFTCOMSHOP_PATH` não existir ou estiver vazio, as ferramentas devolvem `DomainException` com "Código do SoftcomShop não montado no container (veja docker-compose)".
- Os trechos devolvidos passam por um mascaramento simples de segredos: regex para `password|senha|secret|token|api[_-]?key\s*[=:]\s*\S+`, substituindo o valor por `****`.

---

## 6. REST e telas React

### 6.1 Rotas novas
Adicionar em `backend/routes/api.php`, com os controllers `ReleaseController`, `CasoFlowController`, `CodigoController` e `SincronizacaoFlowController` em `Src\Interfaces\Http\Controllers`.
```
GET    /releases?tipo=&status=                 ReleaseController@index
GET    /releases/{id}                          ReleaseController@show   (inclui métricas e go/no-go)
POST   /releases/importar                      ReleaseController@importar (mesmo payload de importar_casos_flow; útil p/ colar JSON)
PUT    /planos/{id}/parametros-qa              ReleaseController@parametrosQa
POST   /planos/{id}/decisao                    ReleaseController@decisao  {decisao, justificativa, por}
GET    /planos/{id}/metricas                   ReleaseController@metricas
GET    /planos/{id}/casos-flow                 CasoFlowController@index
PUT    /casos-flow/{id}/status                 CasoFlowController@status   {status_qa, comentario, por}
PUT    /casos-flow/{id}/criterios              CasoFlowController@criterios
GET    /casos-flow/{id}/analises               CasoFlowController@analises
GET    /planos/{id}/analises-commit            CasoFlowController@analisesDoPlano
GET    /casos-flow/{id}/commit-local           CodigoController@fatosDoCaso   (ColetarFatosCommit ao vivo)
GET    /planos/{id}/consultas-codigo?caso_flow_id=&busca=   CodigoController@consultas
POST   /consultas-codigo                       CodigoController@registrarConsulta (autor_tipo=humano)
GET    /codigo/repositorios                    CodigoController@repositorios
GET    /codigo/buscar?termo=&repositorio=&caminho=&regex=&limite=   CodigoController@buscar
GET    /codigo/arquivo?repositorio=&caminho=&inicio=&fim=&ref=     CodigoController@arquivo
GET    /codigo/log?repositorio=&caso=&caminho=&limite=             CodigoController@log
GET    /codigo/commit?repositorio=&sha=&caminho=                   CodigoController@commit
GET    /flow/sincronizacoes?situacao=&plano_id=  SincronizacaoFlowController@index
POST   /flow/sincronizacoes/processar          SincronizacaoFlowController@processar
POST   /flow/sincronizacoes/{id}/marcar        SincronizacaoFlowController@marcar {resultado, detalhe, por}
```

Ajustes em rotas e casos de uso existentes:
- `GET /planos?tipo=release` já funciona via `listar(..., tipo)`.
- `ObterPlanoTeste` passa a incluir os campos de QA (via `toArray` do plano) e, para `tipo=release`, `release` e `casos_flow` resumidos.
- `CasoTesteRequest` e `RegistrarExecucaoRequest` ganham os campos novos, todos opcionais: tipo_teste, tecnica, risco_*, evidencia_obrigatoria, criterios, caso_flow_id; e, na execução, severidade, defeito_ref, evidencia e ambiente.
- `RegistrarExecucao` passa a validar: falhou exige severidade; `evidencia_obrigatoria` exige evidência quando o resultado é passou ou falhou.

### 6.2 Frontend
**Arquivos novos**
- `frontend/src/api/releaseApi.ts`: releases, casosFlow, codigo e sincronizacoes, todos via `request`.
- `frontend/src/types/index.ts`: incluir `Release`, `TipoRelease`, `CasoFlow`, `StatusQaCaso`, `AnaliseCommit`, `ConsultaCodigo`, `SincronizacaoFlow`, `MetricasRelease`, `ParametrosQa`, `ResultadoBuscaCodigo` e `TrechoCodigo`. Estender `Plano` com os campos de QA, `release_id` e `TipoPlano` com `'release'`. Estender `Caso` com tipo_teste, tecnica, risco_*, evidencia_obrigatoria, criterios e caso_flow_id.
- `frontend/src/pages/ReleasesPage.tsx` (rota `/releases`, menu "Qualidade" → "Releases e hotfixes", ícone `GitBranch` do lucide):
  - filtros por tipo (Release, Hotfix, Outro) e status;
  - cards ou tabela com versão, badge do tipo, nº de casos do Flow, % de execução, % de aprovação, badge de go/no-go sugerido e link para `/planos/{plano_id}`;
  - botão "Importar JSON" (modal para colar o payload de `importar_casos_flow`) e uma dica "Peça ao Claude: /planejar_release 3.07.02".
- `frontend/src/components/release/`:
  - `PlanoReleaseDetalhe.tsx`: usa `Abas`, ativado em `PlanoDetalhePage` quando `plano.tipo === 'release'`. Abas:
    1. **Visão geral** (`AbaVisaoGeral.tsx`): parâmetros de QA editáveis (objetivo, escopo, fora de escopo, abordagem, ambiente, critérios de entrada e saída com checkbox, suspensão, metas, datas); cartões de métricas (reusar `Graficos.tsx`: `Rosca`, `BarraEmpilhada`); painel de Go/No-Go com motivos e o botão "Registrar decisão".
    2. **Casos do Flow** (`AbaCasosFlow.tsx`): tabela com nº (link para a url do Flow), resumo, dev, status no Flow, status QA (select que chama `PUT /casos-flow/{id}/status`, com modal de comentário), veredito, badges da análise e o ícone "pendente de sincronização no Flow".
    3. **Casos de teste**: a lista existente de `PlanoDetalhePage`, extraída para o componente `ListaCasosTeste.tsx` e reutilizada, com agrupamento por caso do Flow e colunas de tipo, técnica e risco.
    4. **Critérios** (`AbaCriterios.tsx`): CA por caso do Flow, com Atendido / Não atendido e evidência (mesmo comportamento do `CorrecaoCard`) e a cobertura de cada CA pelos casos de teste.
    5. **Análise de commit** (`AbaAnaliseCommit.tsx`): por caso, um card com repositório, sha curto e badges:
       - `Migration` em vermelho se destrutiva, amarelo se não;
       - `Regra crítica`;
       - `N arquivos` e `+X/−Y`;
       - risco (baixo, médio, alto, crítico).
       Itens expansíveis: lista de arquivos (com marcação migration ou crítico), migrations e operações, regras críticas com a fonte, resumo do Brainiac (markdown via `lib/markdown.ts`) com links para os documentos e revisões, critérios sugeridos e áreas de regressão. Botão "Ver commit local" chama `/casos-flow/{id}/commit-local`.
    6. **Código** (`AbaCodigo.tsx`): duas metades.
       - **(a) "O que foi dito"**: linha do tempo de `consultas_codigo`, com filtro por caso do Flow e busca; cada item mostra pergunta, conclusão, referências clicáveis (abrem o trecho), autor IA ou humano, confiança e data.
       - **(b) "Buscar no código"**: select de repositório, campo de termo, pathspec e regex. Os resultados abrem o visualizador de arquivo (numerado, com a linha destacada). Botão "Registrar conclusão" abre um form que grava `POST /consultas-codigo` com as referências selecionadas.
    7. **Sincronização Flow** (`AbaSincronizacaoFlow.tsx`): a outbox do plano, com situação, status de destino e anotação. Botões "Copiar anotação" (`navigator.clipboard`), "Abrir caso no Flow", "Marcar como aplicado no Flow" e "Descartar"; botão "Processar agora". Aviso fixo: "O SoftFlow ainda não permite alterar status via integração; aplique manualmente e marque aqui."
- `CasoForm.tsx` e `ExecucaoPainel.tsx` ganham os campos novos: severidade obrigatória no falhou; evidência obrigatória conforme o caso.
- `frontend/src/styles.css`: classes de badge `badge-risco-baixo|medio|alto|critico`, `badge-migration`, `badge-critico`, `badge-hotfix` e `badge-release`, seguindo o padrão de `Badges.tsx`.
- `App.tsx`: import e rota `/releases`, mais o item de menu.

---

## 7. Docker

### `docker-compose.yml`, serviço `plano-teste-api`
```yaml
    environment:
      # ... existentes ...
      SOFTCOMSHOP_PATH: /softcomshop
      GIT_CONFIG_COUNT: "1"
      GIT_CONFIG_KEY_0: safe.directory
      GIT_CONFIG_VALUE_0: "*"
      GIT_OPTIONAL_LOCKS: "0"
      GIT_TERMINAL_PROMPT: "0"
      FLOW_STATUS_WRITER: ${FLOW_STATUS_WRITER:-manual}
      FLOW_PRODUTO_ID: ${FLOW_PRODUTO_ID:-92}
    volumes:
      - ./backend:/var/www/html
      - plano-teste-composer:/root/.composer/cache
      # código do SoftcomShop (somente leitura) para consulta nas validações
      - ${SOFTCOMSHOP_HOST_PATH:-/var/www/softcomshop}:/softcomshop:ro
```

### `docker/php/entrypoint.sh`
Redundância segura, caso as variáveis `GIT_CONFIG_*` não sejam herdadas por algum processo. Antes do `exec`:
`git config --global --add safe.directory '*' 2>/dev/null || true`. Isso escreve em `/root/.gitconfig` do container, e não no repositório.

### Demais arquivos
- `.env.example` na raiz (se existir; senão documentar no README) e `backend/.env.example`: `SOFTCOMSHOP_HOST_PATH=/var/www/softcomshop`, `FLOW_STATUS_WRITER=manual`, `FLOW_PRODUTO_ID=92`, `FLOW_STATUS_APROVADO=Concluido`, `FLOW_STATUS_REPROVADO=Retorno`, `FLOW_STATUS_BLOQUEADO="Requisito Incompleto"`, `FLOW_TOOL_ALTERAR_STATUS=` e `FLOW_TOOL_ANOTAR=`.
- `docker-compose.softcomshop.yml`: não muda. O mount é de arquivo, não de rede.

### Aplicar
`docker compose up -d plano-teste-api`. É obrigatório recriar o container, porque volumes e variáveis novos não entram com `restart`.

---

## 8. Ordem de implementação (passos pequenos e verificáveis)

Comandos são executados em `/var/www/plano-teste/plano-teste`. Crie um branch antes, por exemplo `git checkout -b feature/release-flow-brainiac`. Commit só a pedido do usuário.

**Fase 1 – Infra de código**
1. Ajustar `docker-compose.yml` e `entrypoint.sh` e rodar `docker compose up -d plano-teste-api`.
2. Verificar:
   - `docker compose exec plano-teste-api ls /softcomshop/vendor/softcomtecnologia`;
   - `docker compose exec plano-teste-api git -C /softcomshop/vendor/softcomtecnologia/softcom-api-tools log --oneline -1` (não pode dar "dubious ownership");
   - `docker compose exec plano-teste-api touch /softcomshop/x` (precisa **falhar**: Read-only).

**Fase 2 – Migrations e domínio**
3. Criar as 8 migrations e rodar `docker compose exec plano-teste-api php artisan migrate`. Depois `php artisan migrate:status`.
4. Criar `config/flow.php`, `config/softcomshop.php`, enums, entidades, VO `CriteriosAceite` (com a refatoração de `PlanoTeste`), models, repositórios Eloquent e bindings. Incluir `TipoPlano::RELEASE` e `OrigemCaso::FLOW`.
5. Testes unitários em `backend/tests/Unit/Domain/`:
   - `ClassificadorVersaoTest`: 3.08.00 → release; 3.07.02 → hotfix; BUG → outro; 03.07.02 → 3.07.02.
   - `ClassificadorArquivosCommitTest`: migration, destrutiva, crítico por módulo, termo e regras-de-negocio, faixas de risco.
   - `CasoFlowTest`.
   Rodar `docker compose exec plano-teste-api php artisan test`. `CorrecaoTest` e `PlanoTesteTest` precisam continuar verdes.

**Fase 3 – Casos de uso, código e MCP**
6. `RepositorioCodigoGit` com `tests/Feature/CodigoSoftcomshopTest.php`, que cria um repositório git temporário em `storage/framework/testing/repo`. Esse é o único lugar onde testes escrevem. Use `config(['softcomshop.caminho'=>...])`. Cobrir:
   - path traversal (`../../etc/passwd`, `/etc/passwd`, symlink para fora);
   - arquivo bloqueado (`.env`, `clientes/x`);
   - ref inválida (`--output=/tmp/x`);
   - grep, log por caso e show com migration.
7. Casos de uso de Release, Flow e Código. Registrar as 18 ferramentas e os 2 prompts em `RegistroFerramentas`. Atualizar `INSTRUCOES`.
8. Estender `tests/Feature/ServidorMcpTest.php`: `tools/list` contém as novas; `importar_casos_flow` é idempotente (chamar duas vezes resulta em 1 release, 1 plano e os mesmos casos); `registrar_casos_flow`; `alterar_status_caso_flow` cria a outbox pendente com a anotação; `marcar_sincronizacao_flow`; `ler_arquivo_codigo` com traversal resulta em `isError`.
9. Verificar ao vivo:
   ```bash
   curl -s -X POST http://localhost:8090/api/mcp -H 'Content-Type: application/json' \
     -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' | grep -o '"name":"[a-z_]*"' | wc -l   # esperado 43
   curl -s -X POST http://localhost:8090/api/mcp -H 'Content-Type: application/json' \
     -d '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"analisar_commit_local","arguments":{"caso":104916}}}'
   # esperado: softcom-laravel c33b14425…, 1 arquivo (SoftcomDanfe.php), tem_migration=false, crítico (Danfe/nfenfce)
   curl -s -X POST http://localhost:8090/api/mcp -H 'Content-Type: application/json' \
     -d '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"ler_arquivo_codigo","arguments":{"repositorio":"softcomshop","caminho":"../../etc/passwd"}}}'
   # esperado: isError true
   curl -s -X POST http://localhost:8090/api/mcp -H 'Content-Type: application/json' \
     -d '{"jsonrpc":"2.0","id":4,"method":"prompts/list"}' | grep planejar_release
   ```
   Se `MCP_TOKEN` estiver definido, acrescente `-H "Authorization: Bearer $MCP_TOKEN"`.

**Fase 4 – REST**
10. Controllers, Requests e rotas. Testes Feature `ReleaseApiTest`, `CasoFlowApiTest` e `CodigoApiTest`. Verificar com `curl -s http://localhost:8090/api/releases` e `curl -s "http://localhost:8090/api/codigo/buscar?termo=SoftcomDanfe&repositorio=softcom-laravel&limite=5"`.

**Fase 5 – Frontend**
11. Types e `releaseApi.ts`; depois `ReleasesPage` e o menu; depois `PlanoReleaseDetalhe` com as abas, na ordem Visão geral, Casos do Flow, Análise de commit, Código, Sincronização, Critérios; depois os campos novos em `CasoForm` e `ExecucaoPainel`.
12. `docker compose exec plano-teste-web npm run build`: o `tsc -b` precisa passar sem erros. Depois abrir `http://localhost:5180/releases`.

**Fase 6 – Ponta a ponta**
13. No Claude Code, reinicie a sessão para recarregar as ferramentas e rode `/planejar_release 3.07.02` (pouca quantidade de casos). Confira a release, o plano, a análise com badges e a aba Código com as consultas registradas.
14. Na UI, mude um caso para "Aprovado" e confira a aba de Sincronização: a linha fica pendente com a anotação. Em seguida, "Marcar como aplicado" atualiza o `status_flow` do caso para "Concluido".
15. Documentação: atualizar `README.md` (seção "Releases e hotfixes do Flow") e `docs/integracao-analise-ia/README.md`, com o fluxo, os prompts e o aviso sobre `git fetch` no host e sobre a escrita no Flow ser manual.

**Opcional, depois**
- Comando `php artisan flow:sincronizar` em `routes/console.php` (Artisan::command chamando `ProcessarSincronizacoesFlow`).
- `FlowStatusWriterMcp`, quando a Softcom expuser a ferramenta de escrita.
- Importação direta pelo backend via `OAuthMcp` (o SoftFlow aceita registro dinâmico), com parser das linhas markdown.

---

## 9. Arquivos

### Criar (backend, `backend/`)
- **Migrations**: `database/migrations/2026_12_03_00000{1..8}_*.php` (nomes na seção 1.2).
- **Config**: `config/flow.php`, `config/softcomshop.php`.
- **Domain**:
  - `src/Domain/Release/{Entities/Release.php, Enums/TipoRelease.php, Enums/StatusRelease.php, Repositories/ReleaseRepositoryInterface.php, Services/ClassificadorVersao.php}`;
  - `src/Domain/Flow/{Entities/CasoFlow.php, Entities/SincronizacaoFlow.php, Enums/StatusQaCaso.php, Enums/SituacaoSincronizacao.php, Repositories/CasoFlowRepositoryInterface.php, Repositories/SincronizacaoFlowRepositoryInterface.php, Services/MapeadorStatusFlow.php}`;
  - `src/Domain/Codigo/{Entities/AnaliseCommit.php, Entities/ConsultaCodigo.php, Repositories/AnaliseCommitRepositoryInterface.php, Repositories/ConsultaCodigoRepositoryInterface.php, Services/ClassificadorArquivosCommit.php, ValueObjects/{ArquivoAlterado,FatosCommit,TrechoCodigo,ResultadoBusca}.php}`;
  - `src/Domain/PlanoTeste/ValueObjects/CriteriosAceite.php`;
  - `src/Domain/CasoTeste/Enums/{TipoTeste.php, TecnicaTeste.php}`, `src/Domain/Execucao/Enums/Severidade.php`.
- **Application**:
  - `src/Application/Release/UseCases/{ImportarCasosFlow,ObterRelease,ListarReleases,AtualizarParametrosQa,RegistrarDecisaoGoNoGo}.php`;
  - `src/Application/Release/Services/{MetricasQualidadeRelease,AvaliadorGoNoGo,ParametrosQaPadrao}.php`;
  - `src/Application/Flow/Ports/FlowStatusWriterInterface.php`;
  - `src/Application/Flow/UseCases/{RegistrarCasosDoCasoFlow,AvaliarCriteriosCasoFlow,AlterarStatusCasoFlow,ProcessarSincronizacoesFlow,MarcarSincronizacaoFlow}.php`;
  - `src/Application/Flow/Services/MontadorAnotacaoFlow.php`;
  - `src/Application/Codigo/Ports/RepositorioCodigoInterface.php`;
  - `src/Application/Codigo/UseCases/{ColetarFatosCommit,RegistrarAnaliseCommit,RegistrarConsultaCodigo,ListarConsultasCodigo,ConsultarCodigo}.php`.
- **Infrastructure**:
  - `src/Infrastructure/Codigo/RepositorioCodigoGit.php`;
  - `src/Infrastructure/Flow/{FlowStatusWriterManual,FlowStatusWriterMcp,FlowEscritaIndisponivelException}.php`;
  - `src/Infrastructure/Persistence/Eloquent/Models/{ReleaseModel,CasoFlowModel,AnaliseCommitModel,ConsultaCodigoModel,SincronizacaoFlowModel}.php`;
  - `src/Infrastructure/Persistence/Eloquent/Repositories/Eloquent{Release,CasoFlow,AnaliseCommit,ConsultaCodigo,SincronizacaoFlow}Repository.php`.
- **Interfaces**:
  - `src/Interfaces/Http/Controllers/{ReleaseController,CasoFlowController,CodigoController,SincronizacaoFlowController}.php`;
  - `src/Interfaces/Http/Requests/{ImportarCasosFlowRequest,RegistrarCasosFlowRequest,RegistrarAnaliseCommitRequest,RegistrarConsultaCodigoRequest,AlterarStatusCasoFlowRequest,ParametrosQaRequest,DecisaoGoNoGoRequest}.php`.
- **Testes**: `tests/Unit/Domain/{ClassificadorVersaoTest,ClassificadorArquivosCommitTest,CasoFlowTest}.php`, `tests/Feature/{CodigoSoftcomshopTest,ReleaseApiTest,CasoFlowApiTest}.php`.

### Alterar (backend)
- `src/Domain/PlanoTeste/Entities/PlanoTeste.php` (release_id, parâmetros de QA, delegação para o VO, `toArray`), `src/Domain/PlanoTeste/Enums/TipoPlano.php`.
- `src/Domain/CasoTeste/Entities/CasoTeste.php` e `Enums/OrigemCaso.php`; `src/Domain/Execucao/Entities/Execucao.php`.
- `src/Infrastructure/Persistence/Eloquent/Models/{PlanoTesteModel,CasoTesteModel,ExecucaoModel}.php` (fillable e casts) e os repositórios Eloquent correspondentes.
- `src/Application/CasoTeste/Services/CriadorCasosEmPlano.php` e `src/Domain/RegraNegocio/ValueObjects/CasoExtraido.php` (campos opcionais novos).
- `src/Application/Execucao/UseCases/RegistrarExecucao.php`; `src/Application/PlanoTeste/UseCases/ObterPlanoTeste.php`.
- `src/Interfaces/Http/Requests/{CasoTesteRequest,RegistrarExecucaoRequest,PlanoTesteRequest}.php`.
- `src/Interfaces/Mcp/RegistroFerramentas.php` e `src/Interfaces/Mcp/ServidorMcp.php` (INSTRUCOES).
- `src/Infrastructure/Providers/DomainServiceProvider.php`; `routes/api.php`; `.env.example`; `tests/Feature/ServidorMcpTest.php`.

### Frontend (`frontend/src/`)
- **Criar**: `api/releaseApi.ts`, `pages/ReleasesPage.tsx`, `components/release/{PlanoReleaseDetalhe,AbaVisaoGeral,AbaCasosFlow,AbaCriterios,AbaAnaliseCommit,AbaCodigo,AbaSincronizacaoFlow,ListaCasosTeste,VisualizadorArquivo,BadgesAnalise}.tsx`.
- **Alterar**: `App.tsx`, `pages/PlanoDetalhePage.tsx`, `pages/PlanosPage.tsx` (badge do tipo release), `components/{CasoForm,ExecucaoPainel,Badges}.tsx`, `types/index.ts`, `styles.css`.

### Infra
- `docker-compose.yml`, `docker/php/entrypoint.sh`, `README.md`, `docs/integracao-analise-ia/README.md`.

---

## 10. Riscos e pendências

1. **Não dá para escrever no Flow (bloqueante para "persistir no Flow")**. O MCP SoftFlow não tem ferramenta de alterar status nem de anotar. Mitigação: outbox mais `FlowStatusWriterManual` mais a anotação pronta para copiar. Pendência: pedir à equipe do SoftFlow uma ferramenta como `softflow_alterar_status(registro, status_id, anotacao)`; aí basta configurar `FLOW_TOOL_ALTERAR_STATUS` e `FLOW_STATUS_WRITER=mcp`. Os nomes e argumentos dessa futura ferramenta **dependem de descoberta**.
2. **Mapa de status a confirmar com o QA e o usuário**: passou → Concluido, falhou → Retorno, bloqueado → Requisito Incompleto. Na Softcom, aprovado pode ir para outro status (ex.: "pronto para produção"). Está configurável via env.
3. **Repositório local desatualizado**: os commits dos casos "Aguardando Teste" (ex.: 104927, 104303) não foram encontrados localmente. É preciso `git fetch --all` no host, porque o container é somente leitura e não pode fazer fetch. Quando o commit não existe localmente, a análise usa `fonte_fatos='ia'` (sha e contagem vindos do Brainiac ou do Flow) e a UI mostra o badge "fatos não verificados no git".
4. **Commits sem o número do caso** (cerca de 60%): a IA precisa achar o sha pela nota `casos/<numero>.md` do Brainiac ou pelas anotações do Flow.
5. **Desempenho**: `git grep` em `softcom-laravel` (643 MB) e `softcom-frontend` (800 MB) pelo bind mount do WSL. Por isso: timeout de 20 s, `limite`, buscar em um repositório por padrão na UI e usar `HEAD` (só arquivos versionados).
6. **Dados sensíveis**: `clientes/`, certificados e `.env` ficam bloqueados; trechos passam por mascaramento; as instruções MCP reforçam "não enviar dados de clientes". O mount é somente leitura.
7. **Escala**: 477 casos aguardando teste. A importação é feita por versão, em lotes de até 200 por chamada. Pseudo-versões (BUG, MELHORIA) viram releases do tipo `outro`; a UI as filtra por padrão.
8. **Refatoração de critérios para o VO**: risco de regressão no plano de correção. Rode `CorrecaoTest` e `CorrecaoApiTest` antes e depois. Se houver problema, use o trait como alternativa.
9. **Brainiac fora do backend**: continua valendo a seção 2 de `/var/www/plano-teste/INTEGRACAO-PLANO-TESTE.md`. O backend não guarda tokens do Brainiac; só `document_id`, `path` e `revision_id`.
10. **Container recriado**: `restart` não aplica volumes novos; use `docker compose up -d plano-teste-api`. Clientes MCP (Claude Code ou Desktop) precisam reiniciar a sessão para ver as 18 ferramentas novas.
11. **Sem scheduler**: a outbox é processada na hora da mudança, pelo botão "Processar agora" ou pelo comando opcional `flow:sincronizar`.

### Arquivos mais críticos para a implementação
- /var/www/plano-teste/plano-teste/backend/src/Interfaces/Mcp/RegistroFerramentas.php
- /var/www/plano-teste/plano-teste/backend/src/Domain/PlanoTeste/Entities/PlanoTeste.php
- /var/www/plano-teste/plano-teste/backend/src/Application/Correcao/UseCases/RegistrarValidacaoCorrecao.php (modelo para `RegistrarCasosDoCasoFlow`)
- /var/www/plano-teste/plano-teste/backend/src/Infrastructure/Providers/DomainServiceProvider.php
- /var/www/plano-teste/plano-teste/frontend/src/pages/PlanoDetalhePage.tsx
- /var/www/plano-teste/plano-teste/docker-compose.yml