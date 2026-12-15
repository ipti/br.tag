---
id: R5-COURSEPLAN-12
title: "courseplan (testes E2E): fluxos do plano de curso no navegador e baseline visual das telas, antes de migrar o JS e o CSS"
release: R5
module: courseplan
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-03]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, rede antes da migração) e seção 8.6 (onda 2, pacotes JS e CSS)"
write_scope:
  - tests/e2e/specs/courseplan.spec.ts
  - tests/e2e/specs/courseplan-flows.spec.ts
  - tests/e2e/specs/__snapshots__/courseplan-*
  - tests/e2e/jqmigrate/jqmigrate.spec.ts
  - tests/e2e/seed/generate-fixtures.mjs
  - tests/e2e/seed/fixtures.sql
  - tests/e2e/seed/ids.json
read_only:
  - tests/e2e/specs/macete-flows.spec.ts
  - tests/e2e/specs/classroom-flows.spec.ts
  - tests/e2e/specs/datatable.spec.ts
  - tests/e2e/support/**
  - tests/e2e/README.md
  - app/modules/courseplan/views/courseplan/**
  - app/modules/courseplan/resources/**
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
  - "cd tests/e2e && npx playwright test --project=smoke courseplan   (com URL, credenciais e aprovação): telas e fluxos verdes contra o JS e o CSS atuais"
  - "cd tests/e2e && npx playwright test --project=visual courseplan   (snapshots-base gerados com o código atual, duas execuções seguidas sem diferença)"
  - "cd tests/e2e && npm run typecheck"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-12 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-12: courseplan (testes E2E): fluxos do plano de curso no navegador e baseline visual das telas, antes de migrar o JS e o CSS

## Contexto
Os cards de JS (13 a 15) e de CSS (16 a 18) mexem em quatro telas que o E2E de hoje quase não cobre: `tests/e2e/specs/courseplan.spec.ts` tem **uma** página (`courseplan-list`, rota `courseplan/courseplan/index`, snapshot `courseplan-list.png`), só smoke de erros de JS e visual, e nenhum fluxo de escrita (o README do E2E diz o mesmo). `tests/e2e/specs/datatable.spec.ts` (≈L261) e `jqmigrate.spec.ts` (≈L60) também listam só a lista. Pela skill `tag-js-page-migration` (passo 2), a rede vem **antes** da migração; como são seis cards que dividem as mesmas telas e os mesmos specs, ela vira um card próprio, e os specs não entram no `write_scope` dos cards de JS e de CSS (só os snapshots que o CSS aprovar).

Depende do SEC ([R5-COURSEPLAN-03](R5-COURSEPLAN-03.md), a última edição de segurança): excluir e liberar edição pela grade passam a ser POST por um handler (card 01), e o acesso por papel muda quem vê cada botão. O usuário padrão do E2E é `teste_superuser`; `teste_admin` existe. **Ambos estão nos grupos de escrita e de validação propostos no card 01**; confirme no seed (`tests/e2e/seed/generate-fixtures.mjs`, `docs/seed_usuarios_teste.md`) se há usuário instrutor e coordenador (para o ramo do instrutor), senão fique com o superusuário e registre a lacuna.

Modelo: `tests/e2e/specs/macete-flows.spec.ts` e `classroom-flows.spec.ts` (fluxos pela tela, dados criados e apagados pelo próprio teste, `page.route` para o que o seed não alimenta, select2 com `selectOption(..., { force: true })`), `tests/e2e/support/define-pages.ts` (`PageDef` com `route`, `query`, `mask`, `ready`, `awaitsResponse`).

Telas e pontos que dependem de JS e CSS:
- **Lista** (`index.php`): filtro por etapa (`#stage`) e disciplina (`#discipline`) recarrega a tabela por POST em `index`; botões de excluir e de liberar/bloquear edição na grade (card 01).
- **Pendentes** (`pendingPlans.php`): filtros `#stage`, `#instructor`, `#discipline` e a tabela `_table_pendingPlans`.
- **Formulário** (`_form.php`, criar e editar): duas abas (`#tab-create-plan` e `#tab-class`), campos do plano (etapa `#CoursePlan_modality_fk` carrega disciplinas por POST; disciplina `#CoursePlan_discipline_fk`; data `#courseplan_start_date` com máscara), tabela de aulas (`#course-classes`, DataTables com `ajax` em `getCourseClasses`, linha expansível `td.details-control` com metodologia, habilidades e recursos), painel de habilidades (estrutura em árvore por `getAbilitiesInitialStructure` e `...NextStructure`, busca por código em `getAbilities`), recursos (adicionar do catálogo, criar novo recurso com `checkResourceExists` e `addResources`), `#save` (envio por `XMLHttpRequest` com `FormData` e o token no header) e `#print`.
- **Validação** (`formValidate.php`): mesma tabela de aulas em modo leitura (`format_validate`), `#approved_field`, `.validate-description` e `#save-approval` (POST em `validatePlan` e volta a `pendingPlans`).

## Objetivo
Specs que exercitam a lista, os pendentes, o formulário e a validação contra o JS e o CSS **de hoje**, com snapshots-base, para os cards 13 a 18 provarem que nada mudou.

## Passos
1. **Antes de rodar qualquer coisa**, siga `.agents/rules/e2e-testing.md`: peça URL, credenciais (`teste_superuser`, `teste_admin`) e a aprovação do plano de teste abaixo.
2. **Telas (`courseplan.spec.ts`, `definePages`):** acrescente `courseplan-pending` (`pendingPlans`), `courseplan-create` (`create`), `courseplan-edit` (`update` com o `id` do plano de seed) e `courseplan-validate` (`validatePlan` com o `id`). Máscara para datas e contadores. Registre as mesmas páginas em `jqmigrate.spec.ts` (ele repete a lista; ids iguais). O `courseplan-list.png` existente **não** muda.
3. **Dados:** o seed hoje não traz plano de curso nem habilidades. Dois caminhos, nesta ordem: (a) o próprio spec cria o plano pela tela e o apaga no fim (padrão do MACETE e do classroom), com `page.route` para as consultas de habilidade (`getAbilitiesInitialStructure`, `getAbilitiesNextStructure`, `getAbilities`) no formato real do controller (`{selectTitle, options: [{id, code, description}]}`, conferido no golden master do card 07); (b) só se o plano pela tela for inviável, **peça aprovação** para acrescentar ao seed (`generate-fixtures.mjs`, `npm run seed:generate`, `fixtures.sql` e `ids.json` regenerados e commitados) um plano com 2 aulas, 1 habilidade e 1 recurso, **só acrescentando linhas**. O seed é compartilhado com outros épicos da onda: rebase antes do PR e não regrave snapshot alheio.
4. **Fluxos (`courseplan-flows.spec.ts`, em série, nome do plano com sufixo único por execução, tudo apagado no fim):**
   - criar plano: etapa e disciplina, data, duas aulas com conteúdo e metodologia, uma habilidade (pela rota simulada) e um recurso do catálogo; salvar e ver o plano na lista; as mensagens de campo vazio (`validateSave`) antes do envio;
   - criar um recurso novo (nome inédito, `checkResourceExists` valida) e vê-lo no select;
   - editar: remover uma aula, trocar a ordem e salvar; reabrir e conferir;
   - filtros da lista e dos pendentes (etapa, disciplina, professor);
   - validar: devolver com observação (continua pendente) e aprovar; aprovado, o formulário fica `readonly`; liberar edição pela grade e ver o plano editável de novo;
   - excluir o plano criado pela grade (e a recusa de excluir um plano com conteúdo ministrado só se o seed permitir sem criar dado novo no `classdiary`: senão, `knownIssue` com motivo).
5. **Dependa só de ids, classes `js-*` e texto da tela**, nunca da forma do JS, para o mesmo spec valer depois da migração. Qualquer defeito que o spec revelar vira `knownIssue` com motivo e issue, não correção.
6. **Snapshots-base** com o código atual, na imagem oficial do Playwright, e duas execuções seguidas sem diferença. Eles só mudam por decisão de uma pessoa (os cards de CSS podem aprovar diferenças pontuais do Bootstrap 2).
7. **Lembrete de isolamento:** os dados criados aparecem em "Atividades Recentes" da home (log de auditoria); se o `home.png` oscilar, siga a correção do R4-CLASSROOM-17 (mascarar o `.log-widget`), sem regravar o `home.png` neste card sem aprovação.

## Fora de escopo
- Alterar produção, JS ou CSS. O seed só é ampliado com aprovação.
- Corrigir os defeitos que os specs mostrarem.

## Critérios de aceite
- [ ] Os fluxos do passo 4 passam contra o código atual; os dados criados são apagados no fim.
- [ ] As páginas novas têm smoke e visual, com snapshot-base reproduzível (duas execuções, diferença zero).
- [ ] O spec não referencia nome de função ou variável global do JS legado.
- [ ] `jqmigrate.spec.ts` lista as mesmas páginas.

## Como verificar
```bash
cd tests/e2e && npm ci && npm run typecheck && npx playwright test --list    # esperado: sem erro, com os testes novos
# Com URL, credenciais e aprovação (imagem oficial do Playwright, como no README do E2E):
npx playwright test --project=smoke courseplan       # esperado: verde
npx playwright test --project=visual courseplan      # esperado: verde, duas vezes
```
Relate por teste: passou ou falhou, o que ficou bloqueado e as capturas (`.agents/rules/e2e-testing.md`).

## Handoff
_Preenchido por quem executar._
