---
id: R4-CLASSROOM-17
title: "classroom (testes E2E): fluxos da turma no navegador e baseline visual das telas, antes de migrar o JS e o CSS"
release: R4
module: classroom
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-andamento
depends_on: [R4-CLASSROOM-04, R4-CLASSDIARY-05]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, rede antes da migração) e seção 8.6 (onda 1, pacotes JS e CSS)"
write_scope:
  - tests/e2e/specs/classroom.spec.ts
  - tests/e2e/specs/classroom-flows.spec.ts
  - tests/e2e/specs/__snapshots__/classroom-*
  - tests/e2e/jqmigrate/jqmigrate.spec.ts
  - tests/e2e/seed/generate-fixtures.mjs
  - tests/e2e/seed/fixtures.sql
  - tests/e2e/seed/ids.json
read_only:
  - tests/e2e/specs/macete-flows.spec.ts
  - tests/e2e/support/**
  - tests/e2e/seed/**
  - app/modules/classroom/views/default/**
  - js/classroom/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - js/**
acceptance:
  - "cd tests/e2e && npx playwright test --project=smoke classroom   (com URL, credenciais e aprovação): telas e fluxos verdes contra o JS e o CSS atuais"
  - "cd tests/e2e && npx playwright test --project=visual classroom   (snapshots-base gerados com o código atual, duas execuções seguidas sem diferença)"
  - "cd tests/e2e && npm run typecheck"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-17 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-17: classroom (testes E2E): fluxos da turma no navegador e baseline visual das telas, antes de migrar o JS e o CSS

## Contexto
Os cards de JS (19 e 20) e de CSS (21 e 22) mexem em telas que o E2E de hoje quase não cobre: `tests/e2e/specs/classroom.spec.ts` tem **duas** páginas (`classroom/default/index` e `classroom/default/create`), só smoke de erros de JS e visual, e nenhum fluxo de escrita (o README do E2E diz o mesmo). Pela skill `tag-js-page-migration` (passo 2), a rede vem **antes** da migração. Como são quatro cards que dividem as mesmas telas e os mesmos arquivos de spec, ela vira um card próprio, em vez de o primeiro card de JS escrevê-la e os outros reabrirem o arquivo; assim os specs não entram no `write_scope` dos cards de JS e CSS.

Também cobre a **provável regressão do CSRF** dos lotes ([R4-CLASSROOM-04](R4-CLASSROOM-04.md)): o spec de lote envia o formulário como o navegador envia, com o token, e só passa depois do SEC-4. É por isso que depende dele (e, por transitividade, dos cards 01 a 03: papéis, `postOnly` na exclusão e escola da sessão).

**Ordem com o diário de classe:** o [R4-CLASSDIARY-05](R4-CLASSDIARY-05.md) amplia o seed do E2E (a turma `9001` ganha calendário, quadro de horário e vínculo do professor) e **regrava** o snapshot `classroom-form.png`, que este card também gera. Por isso este card vem **depois** dele: os snapshots-base de turma têm de nascer sobre o seed final (e o `classroom-form.png` só é regravado por uma pessoa uma vez).

O que existe e serve de modelo: `tests/e2e/specs/macete-flows.spec.ts` (fluxos pela tela, dados criados e apagados pelo próprio teste, `page.route` para o que o seed não alimenta, select2 com `selectOption(..., { force: true })`), `tests/e2e/support/define-pages.ts` (`PageDef` com `route`, `query`, `mask`, `ready`, `awaitsResponse`) e o seed em `tests/e2e/seed/` (turma `9001` "1º Ano A", aluno, matrícula, professor `9001` e matriz curricular da etapa 14, ids em `seed/ids.json`). O usuário padrão é `teste_superuser`; `teste_admin` existe. **Os dois estão no grupo de escrita proposto no SEC.**

Telas e pontos que dependem de JS e CSS (por onde os fluxos passam):
- **Lista** (`index.php`): excluir pelo `CGridView` (confirmação do Yii e `afterDelete` que mostra o resultado em `.alert`). Depois da depreciação do SEDSP (PR #1354) a lista não tem mais JS de página nem coluna de sincronização.
- **Formulário** (`_form.php`, criar e editar): abas, validação de nome (maiúsculas, caracteres), horários com máscara e `Math.floor(min / 5) * 5`, dias da semana, tipo de atendimento (checkboxes `.js-assistance-types-container`), campos do Censo 2026 (`toggleCenso2026ProfessionalCourseFields`), troca de etapa (POST `updateDisciplinesAndCalendars`, preenche `#Disciplines` e `#Calendars`), diálogo de professor/componente (`#teachingdata-dialog-form`, jQuery UI), lista "com instrutores / sem instrutores", `.save-classroom` (mensagens agregadas em `.classroom-alert` e preenchimento de `#teachingData` e `#disciplines`), aba "Ordem diária" (`#js-alphabetic-order` e `sortupdate` do `#js-t-sortable`).
- **Lotes:** `batchupdatenrollment`, `batchupdatetransport`, `batchupdatetotal` (e `batchupdate`, se a pergunta 4 do épico mantiver) com o formulário `CActiveForm`.

## Objetivo
Specs que exercitam a lista, o formulário e as telas de lote contra o JS e o CSS **de hoje**, com snapshots-base, para os cards 19 a 22 provarem que nada mudou.

## Passos
1. **Antes de rodar qualquer coisa**, siga `.agents/rules/e2e-testing.md`: peça URL, credenciais (`teste_superuser`, `teste_admin`) e a aprovação do plano de teste abaixo.
2. **Telas (`classroom.spec.ts`, `definePages`):** acrescente a **edição** da turma de seed (`query: { id: 9001 }`, com `awaitsResponse` do POST de etapa, se disparar) e as telas de lote (`batchupdatenrollment`, `batchupdatetransport`, `batchupdatetotal`, com `id: 9001`; `batchupdate` só se for mantida). Máscara para datas e contadores. Registre as mesmas páginas em `jqmigrate.spec.ts` (ele repete a lista; ids iguais).
3. **Fluxos (`classroom-flows.spec.ts`, em série, dados próprios com sufixo único por execução, tudo apagado no fim):**
   - criar turma: preencher o necessário, ver as mensagens de campo obrigatório vazio (`.classroom-alert`), salvar e ver a turma na lista;
   - editar a turma criada: trocar nome (vira maiúsculo), horários (arredondamento de 5 em 5), etapa (a lista de componentes e o calendário mudam), tipo de atendimento (AEE desmarca os outros), salvar;
   - componente **sem** professor e com o professor de seed (`#teachingdata-dialog-form`), removê-los, e conferir que `#teachingData` e `#disciplines` saem no POST;
   - aba "Ordem diária" da turma `9001`: `#js-alphabetic-order` e a reordenação por arrastar (ou `dispatchEvent` de `sortupdate`), conferindo a lista devolvida; **restaure** a ordem original no fim;
   - lotes: enviar cada formulário de `9001` com os valores atuais (não muda dado) e ver a mesma tela sem erro;
   - excluir a turma criada pela lista (aceitar a confirmação) e ver a mensagem de sucesso; tentar excluir `9001` (tem matrícula) e ver a recusa.
4. **Rotas que o seed não alimenta** (calendário, etapa sem matriz): `page.route` com o formato real do controller (`{disciplines: [...], calendars: [...]}` etc., conferido nos cards 05 e 09).
5. **Dependa só de ids, classes `js-*` e texto da tela**, nunca da forma do JS, para o mesmo spec valer depois da migração (padrão do MACETE). Qualquer defeito que o spec revelar vira `knownIssue` com motivo e issue, não correção.
6. **Snapshots-base** com o código atual, na imagem oficial do Playwright, e duas execuções seguidas sem diferença. Eles só mudam por decisão de uma pessoa (card 21 e 22 podem aprovar diferenças pontuais do Bootstrap 2).

## Fora de escopo
- Alterar produção, JS, CSS ou seed (`tests/e2e/seed/**` é somente leitura; precisando de mais dado, peça num card à parte).
- Corrigir os defeitos que os specs mostrarem.

## Critérios de aceite
- [ ] Os fluxos do passo 3 passam contra o código atual; os dados criados são apagados no fim.
- [ ] As páginas novas têm smoke e visual, com snapshot-base reproduzível (duas execuções, diferença zero).
- [ ] O spec não referencia nome de função ou variável global do JS legado.
- [ ] `jqmigrate.spec.ts` lista as mesmas páginas.

## Como verificar
```bash
cd tests/e2e && npm ci && npm run typecheck && npx playwright test --list    # esperado: sem erro, com os testes novos
# Com URL, credenciais e aprovação (imagem oficial do Playwright, como no README do E2E):
npx playwright test --project=smoke classroom       # esperado: verde
npx playwright test --project=visual classroom      # esperado: verde, duas vezes
```
Relate por teste: passou ou falhou, o que ficou bloqueado e as capturas (`.agents/rules/e2e-testing.md`).

## Handoff
_Preenchido por quem executar._
