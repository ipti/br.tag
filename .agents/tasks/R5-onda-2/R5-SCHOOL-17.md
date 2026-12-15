---
id: R5-SCHOOL-17
title: "school (testes E2E): fluxos da escola e das salas no navegador e baseline visual (inclusive os relatórios de impressão), antes de migrar o JS e o CSS"
release: R5
module: school
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-e2e-env, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-05]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, rede antes da migração) e seção 8.6 (onda 2, pacotes JS e CSS)"
write_scope:
  - tests/e2e/specs/school.spec.ts
  - tests/e2e/specs/school-flows.spec.ts
  - tests/e2e/specs/__snapshots__/school-*
  - tests/e2e/jqmigrate/jqmigrate.spec.ts
  - tests/e2e/seed/generate-fixtures.mjs
  - tests/e2e/seed/fixtures.sql
  - tests/e2e/seed/ids.json
read_only:
  - tests/e2e/specs/classroom-flows.spec.ts
  - tests/e2e/specs/macete-flows.spec.ts
  - tests/e2e/specs/auth.spec.ts
  - tests/e2e/support/**
  - app/modules/school/views/school/**
  - app/modules/school/resources/js/form/**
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
  - "cd tests/e2e && npx playwright test --project=smoke school   (com URL, credenciais e aprovação): telas e fluxos verdes contra o JS e o CSS atuais"
  - "cd tests/e2e && npx playwright test --project=visual school   (snapshots-base gerados com o código atual, duas execuções seguidas sem diferença)"
  - "cd tests/e2e && npm run typecheck"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-17 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-17: school (testes E2E): fluxos da escola e das salas no navegador e baseline visual (inclusive os relatórios de impressão), antes de migrar o JS e o CSS

## Contexto
Os cards de JS (18, 19 e 22) e de CSS (20, 21 e 23) mexem em telas que o E2E de hoje quase não cobre: `tests/e2e/specs/school.spec.ts` tem **uma** página (`school/school/update` com `ids.schoolInep`), só smoke de erros de JS e visual (`school-form.png`), e nenhum fluxo de escrita (o README do E2E diz o mesmo). Pela skill `tag-js-page-migration` (passo 2), a rede vem **antes** da migração; como são seis cards sobre as mesmas telas, ela vira um card próprio (assim os specs não entram no `write_scope` de cada um, só os snapshots, como mostrou a onda 1).

Depende do R5-SCHOOL-05 (último SEC): o spec envia os formulários como o navegador envia, com o token e com o papel do usuário do E2E (`teste_superuser`, que está nos grupos de escrita e de criação/exclusão propostos), então só passa depois do que os cards SEC mudaram (logo por POST, exclusão de sala por POST, `type` do relatório validado).

O que existe e serve de modelo: `tests/e2e/specs/classroom-flows.spec.ts` e `macete-flows.spec.ts` (fluxos pela tela, dados criados e apagados pelo próprio teste, `page.route` para o que o seed não alimenta), `tests/e2e/support/define-pages.ts` (`PageDef` com `route`, `query`, `mask`, `ready`, `awaitsResponse`) e o seed (escola `29999901`, ids em `seed/ids.json`).

Telas e pontos que dependem de JS e CSS (por onde os fluxos passam):
- **Lista** (`index.php`): ligações de editar e excluir do `CGridView`, o botão "Adicionar escola" e o flash de sucesso.
- **Formulário** (`_form.php`, criar e editar; 4652 linhas, cerca de dez abas em `.js-tab-school`): o botão "Próximo" e "Anterior" (`.next`, `.prev`, `.last`), a validação de campos obrigatórios do `.save-school-button` (mensagens agregadas em `.school-error`), máscara de CPF do gestor (`#ManagerIdentification_cpf`), data inicial e final do ano letivo, CEP que dispara `instructor/default/getCityByCep`, a cascata UF → cidade → distrito (POST `updateUfDependencies` e `updateCityDependencies`), cidades do gestor (POST `getmanagercities`), campos que aparecem e somem por checkbox (locais de funcionamento, internet, equipamentos), o `upload` do logo e a remoção.
- **Salas** (aba `#school-rooms`): o modal `#roomModal` aberto por `a.open-room-modal` (carregado por GET), o envio por AJAX e o `location.reload()`.
- **Relatórios** (layout `reports`, fora do `fullmenu`): resumo mensal, movimentação (3 tipos) e histórico (2 tipos); são páginas de impressão com `<style>` próprio.

## Objetivo
Specs que exercitam a lista, o formulário (criar e editar), as salas e as telas de impressão contra o JS e o CSS **de hoje**, com snapshots-base, para os cards 18 a 23 provarem que nada mudou.

## Passos
1. **Antes de rodar qualquer coisa**, siga `.agents/rules/e2e-testing.md`: peça URL, credenciais (`teste_superuser`, `teste_admin`) e a aprovação do plano de teste abaixo.
2. **Telas (`school.spec.ts`, `definePages`):** acrescente a lista (`school/school/index`), o formulário de criação (`school/school/create`) e os relatórios da escola do seed: `reports`, `reportsMonthlyTransaction` (`type` 1, 2 e 3) e `record` (`type` 1 e 2), todos com `id: ids.schoolInep`. Máscara para datas e contadores; os relatórios com `fullPage` e sem máscara de escola (são formulários em branco; confira se o cabeçalho traz algo variável). Registre as mesmas páginas em `jqmigrate.spec.ts` (ele repete a lista; ids iguais).
3. **Fluxos (`school-flows.spec.ts`, em série, dados próprios com INEP e nome únicos por execução, tudo apagado no fim):**
   - criar escola: preencher o mínimo obrigatório (identificação, UF/cidade/distrito, dependência administrativa, localização, ao menos um local de funcionamento, etapa, gestor), ver as mensagens de campo obrigatório vazio (`.school-error`), salvar e ver a escola na lista;
   - editar a escola criada: trocar nome, etapas (sai uma, entra outra), anexar um logo PNG de 1x1 (e conferir que `displayLogo` responde `image/png`), remover o logo, salvar;
   - salas: criar, editar e excluir uma sala pelo modal e conferir a grade (o spec usa a escola criada pelo próprio teste, não a do seed);
   - relatórios: cada tela abre sem erro de JS e com o título do tipo;
   - excluir a escola criada pela lista (aceitar a confirmação). **Escola com usuário, configuração ou estoque vinculados não é excluída pelo banco** (ver card 08): o spec **não** tenta excluir a escola do seed.
4. **Rotas que o seed não alimenta:** `page.route` só se necessário (UF, cidade e distrito de teste estão no seed? Conferir em `seed/generate-fixtures.mjs`; se faltar, ampliar o seed **só acrescentando linhas**, com aprovação).
5. **Dependa só de ids, classes `js-*`/de tela e texto**, nunca da forma do JS, para o mesmo spec valer depois da migração (padrão do MACETE e do classroom). Qualquer defeito que o spec revelar vira `knownIssue` com motivo e issue, não correção.
6. **Snapshots-base** com o código atual, na imagem oficial do Playwright, e duas execuções seguidas sem diferença; eles só mudam por decisão de uma pessoa. **Lição da onda 1:** criar, editar e excluir escola grava linhas no `log`, e a home lista as atividades recentes; o `home.png` já esconde o `.log-widget` (`auth.spec.ts`), mas confira que a suíte inteira continua verde com os fluxos novos (rode a suíte completa, não só `school`).
7. **Arquivos compartilhados:** `tests/e2e/seed/*` e `jqmigrate.spec.ts` são editados por outros épicos; **faça rebase antes do PR** e só acrescente linhas ao seed.

## Fora de escopo
- Alterar produção, JS ou CSS. O seed só pode ser ampliado com aprovação; precisando de mais dado, peça num card à parte.
- Corrigir os defeitos que os specs mostrarem.
- Excluir a escola do seed ou testar perfis diferentes (a matriz de papéis está no smoke do card 01).

## Critérios de aceite
- [ ] Os fluxos do passo 3 passam contra o código atual; os dados criados são apagados no fim; a suíte completa continua verde.
- [ ] As páginas novas têm smoke e visual, com snapshot-base reproduzível (duas execuções, diferença zero).
- [ ] O spec não referencia nome de função ou variável global do JS legado.
- [ ] `jqmigrate.spec.ts` lista as mesmas páginas.

## Como verificar
```bash
cd tests/e2e && npm ci && npm run typecheck && npx playwright test --list    # esperado: sem erro, com os testes novos
# Com URL, credenciais e aprovação (imagem oficial do Playwright, como no README do E2E):
npx playwright test --project=smoke school       # esperado: verde
npx playwright test --project=visual school      # esperado: verde, duas vezes
```
Relate por teste: passou ou falhou, o que ficou bloqueado e as capturas (`.agents/rules/e2e-testing.md`).

## Handoff
_Preenchido por quem executar._
