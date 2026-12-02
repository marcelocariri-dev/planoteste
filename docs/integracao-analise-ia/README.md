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
