---
id: R5-TIMESHEET-15
title: "timesheet (testes E2E): fluxos do quadro e do substituto no navegador e baseline visual, antes de migrar o JS e o CSS"
release: R5
module: timesheet
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-e2e-env, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-04, R4-CLASSDIARY-05]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, rede antes da migração) e seção 8.6 (onda 2, pacotes JS e CSS)"
write_scope:
  - tests/e2e/specs/timesheet.spec.ts
  - tests/e2e/specs/timesheet-flows.spec.ts
  - tests/e2e/specs/__snapshots__/timesheet-*
  - tests/e2e/jqmigrate/jqmigrate.spec.ts
  - tests/e2e/seed/generate-fixtures.mjs
  - tests/e2e/seed/fixtures.sql
  - tests/e2e/seed/ids.json
read_only:
  - tests/e2e/specs/macete-flows.spec.ts
  - tests/e2e/specs/classroom-flows.spec.ts
  - tests/e2e/support/**
  - app/modules/timesheet/views/timesheet/**
  - app/modules/timesheet/resources/common/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - js/**
  - frontend/**
acceptance:
  - "cd tests/e2e && npx playwright test --project=smoke timesheet   (com URL, credenciais e aprovação): telas e fluxos verdes contra o JS e o CSS atuais"
  - "cd tests/e2e && npx playwright test --project=visual timesheet   (snapshots-base gerados com o código atual, duas execuções seguidas sem diferença)"
  - "cd tests/e2e && npm run typecheck"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-15 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-15: timesheet (testes E2E): fluxos do quadro e do substituto no navegador e baseline visual, antes de migrar o JS e o CSS

## Contexto
Os cards de JS (16 e 17) e CSS (18 e 19) mexem em duas telas (`timesheet/timesheet/index` e `timesheet/timesheet/substituteInstructor`) que o E2E de hoje **quase não cobre**: `tests/e2e/specs/timesheet.spec.ts` tem **uma** página (`timesheet-index`, só smoke de erros de JS e visual, sem nenhum fluxo de escrita) e o snapshot `timesheet-index.png`; a tela do substituto não está em nenhum spec. Pela skill `tag-js-page-migration` (passo 2), a rede vem **antes** da migração, e como os quatro cards dividem os mesmos specs, ela vira card próprio (assim os specs não ficam em `read_only` dos cards seguintes, **lição da onda 1**: eles entram também no `write_scope` dos cards 16 a 19 só para regravar snapshots aprovados).

Depende do [R5-TIMESHEET-04](R5-TIMESHEET-04.md) (as telas só funcionam com o SEC fechado e o `postOnly`) e do **R4-CLASSDIARY-05** (concluído: ampliou o seed da turma `9001` com calendário, quadro e vínculo de professor, e verificou que `timesheet-index.png` não mudou). **O seed** (`tests/e2e/seed/generate-fixtures.mjs`) tem hoje 16 aulas em março (dias 3, 5, 10, 12, 17, 19, 24 e 26, aulas 1 e 2, disciplina 3). **Arquivos compartilhados** com outros cards (`generate-fixtures.mjs`, `fixtures.sql`, `ids.json`, `jqmigrate.spec.ts`): **rebase antes do PR** e só **acrescente** ao seed.

**Telas e pontos que dependem de JS e CSS (por onde os fluxos passam):**
- **Quadro** (`index.php`): escolher a turma (`#classroom_fk`, POST `getTimesheet`), tabelas por mês, gerar o quadro (`.btn-generate-timesheet`), selecionar uma aula, adicionar (`.schedule-add`, modal de disciplina, `replicate`), remover (`.schedule-remove`), trocar duas (selecionar duas aulas, `changeSchedules`), marcar indisponibilidade (`changeUnavailableSchedule`), carga horária por disciplina (`calculateWorkload`), eventos do calendário nos ícones.
- **Substituto** (`substituteInstructor.php`): `#classrooms`, `#month`, `#instructor`, `#disciplines`; POST `getFrequency`, `getDisciplines`, `getInstructors`, `addSubstituteInstructorDay`, `deleteSubstituteInstructorDay`; `.table-frequency` com um checkbox por dia.

## Objetivo
Specs que exercitam o quadro e o substituto contra o JS e o CSS **de hoje**, com snapshots-base, para os cards 16 a 19 provarem que nada mudou.

## Passos
1. **Antes de rodar qualquer coisa**, siga `.agents/rules/e2e-testing.md`: peça URL, credenciais (`teste_superuser`, `teste_admin`) e a aprovação do plano de teste abaixo. Confirme com a pessoa que perfis de teste escrevem (card 02, pergunta 2 do épico).
2. **Seed** (só acrescentar, com aprovação): turma `9001` com `calendar_fk`, `week_days_*`, matriz curricular com créditos para a etapa dela, professor `9001` com `InstructorTeachingData` (`role = 9`) e um segundo professor (substituto). Se o seed do R4-CLASSDIARY-05 já cobre algo, não repita. Regenere `fixtures.sql` e registre em `ids.json`.
3. **Telas (`timesheet.spec.ts`, `definePages`):** mantenha `timesheet-index`; acrescente `timesheet-substitute-instructor` (`timesheet/timesheet/substituteInstructor`) e o quadro **com a turma selecionada** (`ready` aguardando a resposta de `getTimesheet`). Máscara para o que muda com a data. Registre as mesmas páginas em `jqmigrate.spec.ts`.
4. **Fluxos (`timesheet-flows.spec.ts`, em série, dados próprios com sufixo único, tudo desfeito no fim):** gerar o quadro de uma turma criada pelo teste (o sorteio é aleatório: **não compare as disciplinas por posição**, confira só contagens, datas e que a carga total confere); adicionar uma aula e ver na tela e a carga mudar; remover; trocar duas aulas; marcar e desmarcar indisponibilidade; recusa de gerar com frequência lançada (mensagem da tela); substituto: escolher turma, mês e professor, marcar um dia, ver o estado salvo, desmarcar. **Restaure** o quadro da `9001` no fim (ou não o altere: trabalhe numa turma criada).
5. **Dependa só de ids, classes `js-*`/de tela e texto**, nunca de nome de função ou global do JS legado. Qualquer defeito vira `knownIssue` com motivo e issue, não correção.
6. **Snapshots-base** com o código atual, na imagem oficial do Playwright, duas execuções seguidas sem diferença. Eles só mudam por decisão de uma pessoa.

## Fora de escopo
- Alterar produção, JS ou CSS; corrigir defeitos que o spec revelar.
- Cobrir a tela `instructors` (a action responde 500 e não tem link).

## Critérios de aceite
- [ ] Os fluxos do passo 4 passam contra o código atual; os dados criados são desfeitos.
- [ ] As duas telas têm smoke e visual com snapshot-base reproduzível (duas execuções, diferença zero).
- [ ] O spec não referencia função ou variável global do JS legado e não depende da ordem do sorteio.
- [ ] `jqmigrate.spec.ts` lista as mesmas páginas; o seed só foi acrescentado, com aprovação registrada.

## Como verificar
```bash
cd tests/e2e && npm ci && npm run typecheck && npx playwright test --list    # esperado: sem erro, com os testes novos
# Com URL, credenciais e aprovação (imagem oficial do Playwright, como no README do E2E):
npx playwright test --project=smoke timesheet       # esperado: verde
npx playwright test --project=visual timesheet      # esperado: verde, duas vezes
```
Relate por teste: passou ou falhou, o que ficou bloqueado e as capturas.
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
