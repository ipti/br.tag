Achado durante a execução do card R4-CLASSDIARY-26 (PR #1538). **Falha pré-existente**, confirmada em múltiplas branches — não é regressão de PRs de outros módulos.

**Onde:** `tests/e2e/specs/student-enrollment-flows.spec.ts:57` (teste `modalidade->etapa, status 13, validações de envio e exclusão por POST na aba de matrícula @smoke`, do R4-STUDENT-22).

**O que acontece:** o teste falha por **timeout de 60s** em `await deleteHeader.click()`, esperando o locator:

```
#student-enrollment #accordion .ui-accordion-content
  .filter({ has: #student-enrollment #delete-enrollment })
  .locator('xpath=preceding-sibling::*[contains(@class, "ui-accordion-header")][1]')
```

O header do accordion de exclusão de matrícula não fica clicável a tempo. Os demais **228–229 testes passam** (incluindo todos os visuais de classdiary). A falha é consistente (3 execuções no PR #1538, incluindo re-run do job).

**Evidência de que é pré-existente (mesmo teste, mesmo locator, mesmo timeout):**
- `worktree-R4-CLASSDIARY-26` — runs 49395997259, 49397621600 (e re-run)
- `task/R4-STUDENT-23` — run 49398611047
- `task/R4-CLASSROOM-17` — runs 49382117603, 49377696199, 49376103910

**Proposta:** investigar a interação do accordion de exclusão na aba de matrícula do aluno (`#student-enrollment #accordion` / `#delete-enrollment`). Possíveis causas: o painel não expande como o teste espera, o seed não produz o cenário de exclusão, ou o locator XPath do header está frágil. Avaliar `waitFor`/expand explícito do painel antes do clique, ou ajustar o locator. Ver o trace `test-results/student-enrollment-flows-.../trace.zip` e o `error-context.md` do run.

**Por que não foi feito no card R4-CLASSDIARY-26:** o teste é do módulo **student** (R4-STUDENT-22), fora do `write_scope` do card de limpeza do classdiary (módulo student é `forbidden`). Registrado aqui para tratamento no escopo correto (R4-STUDENT).
