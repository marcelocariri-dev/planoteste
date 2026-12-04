# Integração com o projeto de análise de IA

Permite que a IA do projeto de análise (Codex no WSL, ou Claude Code) grave no Plano de Teste os **casos** e os
**critérios de aceite** de uma correção e, depois, avalie esses critérios.

## Como funciona

```
SoftFlow / Painel Report ─┐
                          ├─> IA do projeto de análise (Codex)  ──MCP──>  plano-teste (localhost:8090/api/mcp)
Brainiac (vault)  ────────┘   (já autorizada nos dois)                      └─> plano de correção + critérios + veredito
                                                                                 (tela: http://localhost:5180/planos/{id})
```

- **Report** (triagem): se o bug for confirmado (ou se você pedir), a IA registra com `etapa: "report"`: critérios pendentes + casos de reteste e o parecer (ex.: "Bug confirmado para correção").
- **Correção** (homologação): a IA registra com `etapa: "correcao"`, executa os testes, chama `registrar_execucao` e `avaliar_criterios_correcao`.
- Veredito: `reprovada` (Reprovado) se algum critério não for atendido ou algum caso falhar; `aprovada` (Aprovado no escopo testado) só se todos os critérios forem atendidos e todos os casos passarem; senão `pendente` (Inconclusivo).
- O registro é idempotente por ticket (ex.: `#103073`): repetir não duplica casos nem critérios e preserva avaliações já feitas.

## Instalação

1. Copie a skill para o projeto de análise: `.agents/skills/plano-teste-correcao/SKILL.md` (está nesta pasta em `.agents/skills/plano-teste-correcao/`). Para Claude Code, use `.claude/skills/plano-teste-correcao/SKILL.md`.
2. Cole o bloco "Registrar no Plano de Teste" de [`trechos-para-skills.md`](trechos-para-skills.md) no fim de `validar-report-softcomshop` e `validar-correcao-softcomshop`.
3. Adicione o MCP.
   - **Codex** (`~/.codex/config.toml`), ver [`codex-config.toml`](codex-config.toml):
     ```toml
     [mcp_servers.plano-teste]
     url = "http://localhost:8090/api/mcp"
     # se MCP_TOKEN estiver definido no .env do Plano de Teste:
     # bearer_token_env_var = "PLANO_TESTE_MCP_TOKEN"
     ```
     Com token, exporte `PLANO_TESTE_MCP_TOKEN` no shell em que o Codex roda.
   - **Claude Code**: `claude mcp add --transport http --scope user plano-teste http://localhost:8090/api/mcp`, ou use o [`mcp.json`](mcp.json) no projeto. Com `MCP_TOKEN`, acrescente `--header "Authorization: Bearer SEU_TOKEN"` (ou o campo `headers` do `mcp.json`).
4. Abra uma sessão nova e confira com `/mcp`: devem aparecer `plano-teste` e o Brainiac.
5. Teste: "valide a correção do ticket #103073".

O Codex rodando no WSL alcança `localhost:8090` porque o Docker publica a porta da API no WSL e no Windows.

## Releases e hotfixes do Flow (planejar e fechar uma versão)

Além da validação de correção por ticket, a IA pode planejar **uma versão inteira** do Flow. Com os MCPs `plano-teste`, `softflow` e Brainiac conectados:

- **`/planejar_release 3.07.02`**: lê no SoftFlow (`softflow_buscar_casos` / `softflow_consultar_caso`) os casos *Aguardando Teste* da versão, importa com `importar_casos_flow`
  (idempotente; até 200 casos por chamada), analisa o commit de cada caso com `analisar_commit_local` (git local, fatos verificados) e complementa com o Brainiac (nota `casos/<numero>.md`,
  regras críticas, critérios sugeridos, áreas de regressão) em `registrar_analise_commit`. Depois grava critérios de aceite e casos de teste por caso do Flow com `registrar_casos_flow`.
  Dúvidas sobre o código viram `buscar_codigo` / `ler_arquivo_codigo` / `git_log_codigo` / `git_show_codigo` e conclusões em `registrar_consulta_codigo` (aparecem na aba *Código*).
- **`/fechar_release 3.07.02`**: resume métricas e Go/No-Go sugerido (`obter_release`), aplica o status de QA dos casos avaliados com `alterar_status_caso_flow` e lista as anotações prontas.
  A decisão Go/No-Go é humana, registrada na tela.

**Escrita no Flow é manual.** O SoftFlow ainda não expõe ferramenta para alterar status nem anotar. `alterar_status_caso_flow` muda o status de QA no plano e cria uma pendência (outbox)
com a anotação; a pessoa aplica no Flow e marca como aplicada na aba *Sincronização Flow* (ou a IA usa `marcar_sincronizacao_flow` quando a pessoa confirmar). O aviso "aplique manualmente" é esperado.

**Código e git local.** A API lê o SoftcomShop em modo somente leitura (`/softcomshop`, montagem `:ro`). Rode **`git fetch --all` no host** em `/var/www/softcomshop` e em
`/var/www/softcomshop/vendor/softcomtecnologia/softcom-laravel` antes de planejar: commits ainda não buscados não são encontrados e a análise fica marcada como
**"fatos não verificados no git"** (sha e contagens vindos da IA). Nunca envie ao plano dados de clientes, tokens ou conteúdo de `.env`.

Telas: `http://localhost:5180/releases` (lista, métricas e Go/No-Go) e, no detalhe do plano da release, as abas de casos do Flow, análise de commit, código, sincronização e critérios.

## Autorização e dados sensíveis

- O Plano de Teste **não fala com o Brainiac** e não recebe nem guarda tokens dele. A autorização do Brainiac continua sendo a do Codex (cliente `brainiac-codex`); nada disso passa para o Plano de Teste.
- Nunca envie ao plano tokens, senhas ou dados de clientes: oculte como a skill de validação já exige (a skill `plano-teste-correcao` repete a regra).
- Ligação direta Plano de Teste → Brainiac (opcional, futura): o administrador do Brainiac precisa cadastrar um cliente público próprio (ex.: `brainiac-plano-teste`) com redirect `http://localhost:5180/api/mcp/oauth/callback`; então use o login OAuth já existente na tela *Integração MCP*. Não reutilize o `client_id` de outro aplicativo (como `brainiac-codex`).

## Arquivos desta pasta

| Arquivo | Para quê |
|---|---|
| `.agents/skills/plano-teste-correcao/SKILL.md` | skill que ensina a IA a registrar e avaliar |
| `trechos-para-skills.md` | bloco para colar no fim das skills de report e de correção |
| `codex-config.toml` | config do MCP para o Codex |
| `mcp.json` | config do MCP para o Claude Code (projeto) |
