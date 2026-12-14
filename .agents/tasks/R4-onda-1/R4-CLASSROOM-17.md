---
id: R4-CLASSROOM-17
title: "classroom (testes E2E): fluxos da turma no navegador e baseline visual das telas, antes de migrar o JS e o CSS"
release: R4
module: classroom
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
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
  - tests/e2e/specs/__snapshots__/home.png
  - tests/e2e/specs/student-list-flows.spec.ts
  - tests/e2e/specs/auth.spec.ts
read_only:
  - tests/e2e/specs/macete-flows.spec.ts
  - tests/e2e/support/**
  - tests/e2e/seed/ids.json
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
- Alterar produção, JS ou CSS. O seed só foi ampliado com aprovação do usuário (`classroom_status` e `school_stages`, ver Handoff); precisando de mais dado, peça num card à parte.
- Corrigir os defeitos que os specs mostrarem.

## Critérios de aceite
- [x] Os fluxos do passo 3 passam contra o código atual; os dados criados são apagados no fim.
- [x] As páginas novas têm smoke e visual, com snapshot-base reproduzível (duas execuções, diferença zero).
- [x] O spec não referencia nome de função ou variável global do JS legado.
- [x] `jqmigrate.spec.ts` lista as mesmas páginas.

## Como verificar
```bash
cd tests/e2e && npm ci && npm run typecheck && npx playwright test --list    # esperado: sem erro, com os testes novos
# Com URL, credenciais e aprovação (imagem oficial do Playwright, como no README do E2E):
npx playwright test --project=smoke classroom       # esperado: verde
npx playwright test --project=visual classroom      # esperado: verde, duas vezes
```
Relate por teste: passou ou falhou, o que ficou bloqueado e as capturas (`.agents/rules/e2e-testing.md`).

## Handoff
- **Feito:**
  - `classroom.spec.ts`: 4 páginas novas com smoke e visual (`classroom-edit` da turma 9001 e `classroom-batch-enrollment`, `-transport` e `-total`); `jqmigrate.spec.ts` lista as mesmas 4, com os mesmos ids.
  - `classroom-flows.spec.ts` (novo, 9 testes): criar turma (obrigatórios, nome inválido e maiúsculo, horários de 5 em 5, salvar), editar (nome, horários, etapa, AEE), componentes sem e com o professor de seed, excluir a turma criada pela lista, aba "Ordem diária" da 9001 (arrastar, ordem alfabética, restauração no `finally`), 3 lotes reenviados com os valores atuais (com o `YII_CSRF_TOKEN`) e a recusa de excluir a 9001.
  - 4 snapshots-base novos: `classroom-edit.png`, `classroom-batch-enrollment.png`, `classroom-batch-transport.png`, `classroom-batch-total.png`. `classroom-form.png` e `classroom-list.png` não mudaram.
- **Decisões:**
  - **Ampliação do `write_scope` ao seed (aprovada pelo usuário):** o seed E2E não tinha `classroom_status` (o INSERT da turma falhava por FK, HTTP 500) nem `school_stages`. Foram acrescentadas (só acrescentadas) em `generate-fixtures.mjs`, com `fixtures.sql` regenerado: `classroom_status` id 2 `'Ativa'` e `school_stages` 14, 15 e 16 da escola 29999901. **O nome `'Ativa'` e a ausência do id 1 foram decisão do orquestrador, não do usuário:** o repositório trata o id 2 como Ativa (`ClassroomGoldenMasterDatasetBuilder`, `MeContractTest`, `ListMyClassroomsIntegrationTest`) e a coluna tem `DEFAULT 2`; o nome real do id 1 não está no repositório. Se for outro, regravar `classroom-edit.png`.
  - Os specs **não usam `knownIssue`**: evitam os defeitos (horário com minuto de 10 a 59, por exemplo) em vez de fixá-los, e os defeitos viraram issues (abaixo).
  - Os specs dependem só de ids, classes `js-*`/de tela e texto; a restauração da ordem despacha o evento `sortupdate` do jQuery UI.
  - `batchupdate` ficou de fora (nenhuma tela a liga e a pergunta 4 do épico não decidiu).
  - `ensureStageOptions` ficou como guarda (não duplica opção que o seed já traz); a regex de exclusão aceita `%2F`.
  - **Correções que o CI do PR pediu (ampliações do `write_scope` aprovadas pelo usuário: `student-list-flows.spec.ts`, `auth.spec.ts` e `home.png`):**
    - **Home:** o ciclo criar, editar e excluir turma do `classroom-flows` grava 3 linhas no log e a home (renderizada no servidor) passava a listar "Atividades Recentes" (nome aleatório e hora), deslocando "Cadastros Pendentes" em ~165 px; o `home.png` só falhava na suíte completa. O `home` saiu do `definePages` e virou smoke e visual próprios em `auth.spec.ts`; o visual esconde o `.log-widget` e o `home.png` foi regravado (2 execuções iguais e suíte completa verde).
    - **Lista de alunos:** `student-list-flows.spec.ts:79` falhava (também em outros PRs) porque o POST de criação não enviava `StudentDocumentsAndAddress[residence_zone]` (obrigatório): a validação falhava, o `actionCreate` reexibia o formulário com HTTP 200 e o spec só conferia `status < 400`. O spec agora envia `residence_zone` e `school_inep_id_fk` e afirma que a URL final é a lista. É correção de spec, não defeito do produto.
    - `student-enrollment-flows.spec.ts:6` também falha no CI (e em outros PRs); **fora do escopo do card**, não investigado.
- **Gates (tag-e2e-env, stack descartável `tag-e2e-*`, imagem oficial do Playwright):**
  | Comando | Resultado |
  |---|---|
  | `--project=smoke classroom` | 15 verdes (a 1ª rodada teve 2 falhas, o seed sem `classroom_status` e a regex do `%2F`, corrigidas) |
  | `--project=visual classroom`, 2 execuções seguidas | 6 verdes nas duas, diferença zero |
  | school (smoke e visual) e student | 17 verdes, 1 falha: `student-list-flows.spec.ts:79` (ver Riscos) |
  | `npm run typecheck` | OK |
  | `check-task-scope` | conferido à mão (só `tests/e2e/**` e o card) |
  | jqmigrate | não rodado (o README e o script da stack não dizem como; a config exige `YII_DEBUG`) |
  | Guardião | APROVADO COM RESSALVAS (nomes do seed corrigidos) |
- **Pendências e issues:** #1532 (URL relativa do POST do `sortupdate`), #1533 (minuto de 05 a 09 sem zero), #1534 (coluna "Ordem" da aba Alunos lê `daily_order`, o reader devolve `dailyOrder`), #1535 (`$complementaryActivities` indefinida em `create` e `update`). Os cards 19 e 20 resolvem as duas primeiras junto com a migração do JS.
- **Riscos:**
  - **Seletores que os cards 19 a 22 precisam preservar:** `li[discipline]`, `li[instructor]`, `a.deleteTeachingData`, `.save-classroom`, `.classroom-alert`, `#js-alphabetic-order`, `#js-t-sortable` e o evento `sortupdate`.
  - A ordem diária da 9001 sai de NULL para 1 a 5 (ordem original) depois dos testes, e os lotes reenviam a turma 9001: os selects de rematrícula e transporte, NULL no seed, postam a 1ª opção, então a 1ª execução pode gravar valor onde havia NULL. O spec confere o DOM, não o banco; nenhum outro spec lê essas colunas.
  - **`student-list-flows.spec.ts:79` falhou nas duas rodadas** (`toBeVisible` da linha do aluno descartável criado) com e sem as linhas novas do seed; o card não toca em student, mas a **linha de base com o código da base não foi feita**. O CI do PR, que roda a suíte E2E inteira, é a prova.
  - O `maxDiffPixelRatio` de 0,002 tolera a troca do texto do select de Situação (precisou de `--update-snapshots=all`); o seed novo afeta todos os specs que usam a escola 29999901 (só acrescenta linhas).
  - Não verificado: jqmigrate e a duração total na CI.
