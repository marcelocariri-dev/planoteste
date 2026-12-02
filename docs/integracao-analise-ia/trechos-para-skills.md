# Trechos para colar nas skills existentes

Cole o bloco correspondente no fim de cada skill. Ambos dependem de `.agents/skills/plano-teste-correcao/SKILL.md` e do MCP `plano-teste`.

## Para `validar-report-softcomshop`

```markdown
## Registrar no Plano de Teste

Registre **somente** se o bug foi confirmado ou se o usuário pedir. Se o bug não foi confirmado, não registre.

1. Siga a skill `plano-teste-correcao` e chame `plano-teste` → `registrar_validacao_correcao` com `etapa: "report"`.
2. `ticket` = número do caso no SoftFlow/Painel Report (ex.: `#103073`), `origem: "softflow"`.
3. `parecer` = o parecer da triagem (ex.: "Bug confirmado para correção").
4. `criterios_aceite` = o(s) "critério observável de aceite da correção" desta análise (um item por critério, verificável).
5. `casos` = casos de reteste ligados aos critérios (`criterios: ["CA-01"]`), com passos numerados e resultado esperado.
6. `analise` = resumo da análise em markdown; `rastreabilidade` = ambiente, empresa, versao_ambiente, brainiac_documento, brainiac_revisao, relatorio (só o que souber).
7. Oculte dados de clientes, tokens e senhas, como esta skill já exige. Informe ao usuário o link retornado (`url`).
```

## Para `validar-correcao-softcomshop`

```markdown
## Registrar no Plano de Teste

Depois da análise e antes de executar os testes:

1. Siga a skill `plano-teste-correcao` e chame `plano-teste` → `registrar_validacao_correcao` com `etapa: "correcao"` (se já existir plano do ticket da triagem, ele é atualizado, sem duplicar).
2. `ticket` = número do SoftFlow (ex.: `#103073`), `origem: "softflow"`; critérios de aceite verificáveis e casos (positivos, negativos e regressão) ligados a eles.
3. `rastreabilidade`: ambiente, empresa, versao_prevista, versao_ambiente, brainiac_documento, brainiac_revisao, repositorio, sha_ou_pr, relatorio (caminho do relatorio.html).

Depois de executar os testes:

4. Para cada caso, `registrar_execucao` (passou | falhou | bloqueado; falha/bloqueio exigem observação).
5. `avaliar_criterios_correcao` com `atendido` true/false por critério e `evidencia` = link/caminho do relatorio.html ou artefato (e o resultado observado).
6. Registre o `parecer` final chamando `registrar_validacao_correcao` de novo com `parecer` (um de: "Aprovado no escopo testado", "Reprovado", "Inconclusivo para a entrega"), coerente com o veredito retornado.
7. Informe ao usuário o veredito, o resumo dos critérios e o link do plano. Oculte dados de clientes, tokens e senhas.
```
