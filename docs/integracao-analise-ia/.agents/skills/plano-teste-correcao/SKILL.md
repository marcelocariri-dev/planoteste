---
name: plano-teste-correcao
description: Registra no Plano de Teste (MCP plano-teste) os critérios de aceite e os casos de teste de um report ou de uma correção do SoftFlow/Painel Report, e depois avalia os critérios com evidência. Use ao final da validação de report (bug confirmado ou a pedido do usuário) e ao validar uma correção.
---

# Plano de Teste: critérios de aceite e casos da correção

Use o MCP `plano-teste` (servidor local do Plano de Teste). Ele não acessa o Brainiac nem o SoftFlow: você leva até ele só o resultado da sua análise.

## Quando usar

- **Validação de correção**: depois de analisar o ticket conforme a skill `validar-correcao-softcomshop`, registre o plano (`etapa: "correcao"`).
- **Análise de report**: só registre se o bug foi confirmado ou se o usuário pedir (`etapa: "report"`). Caso contrário, apenas analise.

## Regras

1. `ticket` = número do caso no SoftFlow/Painel Report (`obter_caso`), ex.: `#103073`. `origem` = `softflow` (ou `flow`, `brainiac`, `outro`).
2. **Nunca envie** tokens, senhas, chaves, CPF/CNPJ, nomes ou outros dados pessoais de clientes. Oculte/anonimize como as skills de validação já exigem.
3. Critérios de aceite devem ser **observáveis e verificáveis** (algo que dá para marcar como atendido ou não): "O total da venda exibe 110,00 com desconto de 10%", não "o desconto funciona".
4. Escreva casos positivos, negativos e de regressão, com passos numerados (um por linha) e resultado esperado verificável. Ligue cada caso aos critérios que cobre (`criterios: ["CA-01"]`). Dê um `numero` (CT-01...) a cada caso.
5. O registro é idempotente por ticket: pode chamar de novo para ajustar; critérios já avaliados e casos já criados são preservados.

## Fluxo

1. Analise (SoftFlow `obter_caso`, Brainiac, repositório, ambiente) conforme a skill de validação.
2. `registrar_validacao_correcao` com ticket, titulo, origem, etapa, parecer, analise (markdown), rastreabilidade e os critérios/casos.
3. Execute os testes. Para cada caso: `registrar_execucao` (`passou` | `falhou` | `bloqueado`; falha/bloqueio exigem observação).
4. `avaliar_criterios_correcao` (`plano_id`, `avaliacoes: [{codigo, atendido, evidencia}]`); evidência = resultado observado + link/caminho do `relatorio.html` ou artefato.
5. Se necessário, use `obter_correcao` (por ticket) para ver critérios, casos e veredito. Registre o parecer final repetindo `registrar_validacao_correcao` com `parecer`.
6. Informe ao usuário o **link** (`url`) e o **veredito**: *Aprovado no escopo testado*, *Reprovado* ou *Inconclusivo para a entrega*.

Veredito: Reprovado se algum critério não for atendido ou algum caso falhar; Aprovado no escopo testado só se todos os critérios forem atendidos e todos os casos passarem (bloqueado ou não executado = inconclusivo).

## Campos

- `etapa`: `report` | `correcao`. `parecer`: texto livre do parecer da IA.
- `rastreabilidade` (opcional, só o que souber): `ambiente`, `empresa`, `versao_prevista`, `versao_ambiente`, `brainiac_documento`, `brainiac_revisao`, `repositorio`, `sha_ou_pr`, `relatorio`.
- `criterios_aceite`: lista de textos, ou objetos `{codigo?, descricao}`. Sem código, são numerados CA-01, CA-02...

## Exemplo de payload

```json
{
  "ticket": "#103073",
  "titulo": "Total do PDV ignora desconto por item",
  "origem": "softflow",
  "etapa": "correcao",
  "parecer": "Aprovado no escopo testado",
  "modulo": "PDV",
  "analise": "## Causa\nO desconto por item não era somado ao total.\n\n## Correção\nAjuste no cálculo do total (PR #482).",
  "rastreabilidade": {
    "ambiente": "Homologação",
    "versao_prevista": "03.08.01",
    "versao_ambiente": "03.08.01",
    "brainiac_documento": "pdv/calculo-total",
    "sha_ou_pr": "PR #482",
    "relatorio": "relatorios/103073/relatorio.html"
  },
  "criterios_aceite": [
    "O total da venda reflete o desconto por item",
    { "codigo": "CA-02", "descricao": "Venda sem desconto mantém o total anterior" }
  ],
  "casos": [
    {
      "numero": "CT-01",
      "titulo": "Venda com desconto por item",
      "pre_condicoes": "Produto com preço 100,00",
      "passos": "1. Incluir o produto\n2. Aplicar 10% de desconto no item\n3. Finalizar a venda",
      "resultado_esperado": "Total exibido 90,00",
      "prioridade": "alta",
      "criterios": ["CA-01"]
    },
    {
      "numero": "CT-02",
      "titulo": "Regressão: venda sem desconto",
      "passos": "1. Incluir o produto\n2. Finalizar a venda",
      "resultado_esperado": "Total exibido 100,00",
      "criterios": ["CA-02"]
    }
  ]
}
```

Avaliação:

```json
{
  "plano_id": 12,
  "avaliacoes": [
    { "codigo": "CA-01", "atendido": true, "evidencia": "Total 90,00 exibido; relatorios/103073/relatorio.html#ct-01" },
    { "codigo": "CA-02", "atendido": true, "evidencia": "Total 100,00; relatorios/103073/relatorio.html#ct-02" }
  ]
}
```
