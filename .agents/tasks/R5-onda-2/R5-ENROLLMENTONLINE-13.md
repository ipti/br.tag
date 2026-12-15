---
id: R5-ENROLLMENTONLINE-13
title: "enrollmentonline (testes E2E): formulário público, lista de pedidos e confirmar/rejeitar no navegador, com baseline visual, antes de migrar o JS e o CSS"
release: R5
module: enrollmentonline
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-06, R5-ENROLLMENTONLINE-03]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, rede antes da migração) e seção 8.6 (onda 2, pacotes JS e CSS)"
write_scope:
  - tests/e2e/specs/enrollmentonline.spec.ts
  - tests/e2e/specs/enrollmentonline-flows.spec.ts
  - tests/e2e/specs/__snapshots__/enrollmentonline-*
  - tests/e2e/jqmigrate/jqmigrate.spec.ts
  - tests/e2e/seed/generate-fixtures.mjs
  - tests/e2e/seed/fixtures.sql
  - tests/e2e/seed/ids.json
read_only:
  - tests/e2e/specs/classroom-flows.spec.ts
  - tests/e2e/specs/macete-flows.spec.ts
  - tests/e2e/specs/schoolreport-portal.spec.ts
  - tests/e2e/specs/body-class.spec.ts
  - tests/e2e/specs/islands.spec.ts
  - tests/e2e/specs/legacy-bridge.spec.ts
  - tests/e2e/support/**
  - app/modules/enrollmentonline/**
  - frontend/**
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
  - "cd tests/e2e && npx playwright test --project=smoke enrollmentonline   (com URL, credenciais e aprovação): telas e fluxos verdes contra o JS e o CSS atuais"
  - "cd tests/e2e && npx playwright test --project=visual enrollmentonline   (snapshots-base gerados com o código atual, duas execuções seguidas sem diferença)"
  - "cd tests/e2e && npm run typecheck"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-13 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-13: enrollmentonline (testes E2E): formulário público, lista de pedidos e confirmar/rejeitar no navegador, com baseline visual, antes de migrar o JS e o CSS

## Contexto
Os cards de JS (14 e 15) e de CSS (16 a 18) mexem em telas que o E2E de hoje quase não cobre: **nenhum spec** exercita a pré-matrícula (a rota `enrollmentonline/default/index` só aparece como página-amostra do layout em `body-class.spec.ts`, `islands.spec.ts` e `legacy-bridge.spec.ts`), e **nenhum** roda o formulário público sem login (o README do E2E diz que fluxos de escrita ainda não são cobertos). Pela skill `tag-js-page-migration` (passo 2), a rede vem **antes** da migração; como os cinco cards compartilham telas e arquivos de spec, ela vira um card próprio (assim os specs não entram no `write_scope` de JS e CSS, que os leem).

Depende do [card 06](R5-ENROLLMENTONLINE-06.md) (e por transitividade 01 a 05): o fluxo público só passa com o token CSRF, o limite de tentativas e o campo-isca do SEC, e o vínculo por CPF muda o segundo envio com o mesmo CPF. Depende do [card 03](R5-ENROLLMENTONLINE-03.md) porque a tela de turmas passa a exigir papel (o `teste_superuser` tem papel).

**Armadilhas do ambiente (leia antes):**
- **Visitante:** o formulário público roda **sem** o `storageState` do TAG. Use `definePages(..., { unauthenticated: true })` como `auth.spec.ts` e `schoolreport-portal.spec.ts` (e `test.use({ storageState: ... })` vazio nos fluxos). O layout é o próprio do módulo (jQuery explícito, `bootstrap.min.css`, `template.css`, `template2.css`, `select2.css`, ponte legada), **sem** menu.
- **Limite de tentativas (card 05):** 3 envios por minuto por (IP + CPF) e 20 por IP. Use um **CPF válido distinto por execução** e, no máximo, um envio por CPF no fluxo feliz; o bloqueio tem seu próprio teste (4º envio responde 429).
- **Seed:** o `seed/ids.json` tem `guardianCpf` `52998224725` (com `guardianPassword`), escola `29999901`, ano 2026, turma `9001` e aluno `9001`. O seed **não** tem evento de pré-matrícula, etapa do evento, solicitação nem pedido: este card os **acrescenta** em `generate-fixtures.mjs` (regenerando `fixtures.sql`): um evento aberto o ano todo (`start_date`/`end_date` envolvendo a data de execução; **evite data fixa que expire**, use `CURDATE()` no SQL), a etapa 14 (a da turma `9001`, já em `school_stages` da escola `29999901`), um pedido com solicitação pendente para a escola do seed e outro já aceito. Só **acrescente** linhas.
- **Dados criados:** a tela não apaga pedido (a action `delete` foi removida no card 01). Use nome e CPF com sufixo único por execução e deixe os pedidos no banco descartável (a stack E2E é recriada); registre no Handoff que o teste **não** limpa (ou use o helper de SQL do E2E, se `tests/e2e/support` ou `scripts/e2e-seed.sh` tiver um).
- **Arquivos compartilhados:** `seed/generate-fixtures.mjs`, `fixtures.sql` e `ids.json` são editados também pelos E2E de outros módulos: **rebase antes do PR e serialize** (um por vez, só acrescentar). O snapshot `home.png` não deve mudar: se o `log` da home passar a listar atividade nova, trate como no R4-CLASSROOM-17 (mascarar `.log-widget`), sem editar `home.png` sem aprovação.

O que existe e serve de modelo: `classroom-flows.spec.ts` e `macete-flows.spec.ts` (fluxos pela tela, ids e classes `js-*`, `page.route` para o que o seed não alimenta, select2 com `selectOption(..., { force: true })`), `support/define-pages.ts` e `support/guard.ts` (falha por `pageerror`/`console.error`; allowlist em `noise-allowlist.ts`).

## Objetivo
Specs que exercitam o formulário público, a lista do responsável, a lista e a ficha de pedidos da gestão (com confirmar e rejeitar) e a lista de eventos contra o JS e o CSS **de hoje**, com snapshots-base, para os cards 14 a 18 provarem que nada mudou.

## Passos
1. **Antes de rodar qualquer coisa**, siga `.agents/rules/e2e-testing.md`: peça URL, credenciais (`teste_superuser`, `teste_admin`, o responsável do seed) e a aprovação do plano abaixo.
2. **Telas (`enrollmentonline.spec.ts`, `definePages`):** formulário público `enrollmentonline/enrollmentonlinestudentidentification/create` (`unauthenticated: true`); `StudentList` do responsável do seed; `index&eventId=<evento do seed>` e a ficha `update&id=<pedido do seed>` da gestão; `enrollmentonline/enrollmentonlinepreenrollmenteventonline/index` e o `create` do evento; `enrollmentonline/default/index`. Máscara para datas, CPFs e contadores. Registre as mesmas páginas em `jqmigrate.spec.ts` (ele repete a lista; ids iguais). O `enrollmentonline-index` de `islands.spec.ts` já cobre `default/index`: não duplique o nome do snapshot.
3. **Fluxos (`enrollmentonline-flows.spec.ts`, em série, dados próprios com sufixo único):**
   - **Visitante, pré-matrícula completa:** abas (`.next`/`.prev`), máscaras de CPF/telefone/CEP, nacionalidade (campo de país habilita só em "estrangeiro"), filiação, escolha de evento → etapa (POST `getPreEnrollmentStages`) → escolas (POST `getSchools`), UF → cidades (POST `getCities`), escolha repetida de escola recusada com `.js-alert`, senha curta e confirmação diferente recusadas, envio e redirect ao login com a mensagem de sucesso;
   - validação de campo obrigatório vazio (`.js-alert`);
   - **4º envio com o mesmo CPF** em menos de 60 s responde 429 com a mensagem do limite (SEC-5);
   - **Responsável do seed logado:** o `StudentList` mostra o pedido com a situação; abre o `update` do próprio pedido e salva;
   - **Gestão (`teste_admin` ou `teste_manager` da escola do seed):** a lista de pedidos do evento mostra o pedido; o filtro de situação (POST `renderStudentTable`) troca a tabela; abrir o pedido, **rejeitar** (confirma o `confirm()` do navegador) e ver a mensagem de sucesso e o desaparecimento dos botões; **confirmar** com a turma `9001` do seed e ver o link "Acesse a turma" (use o pedido pendente do seed; o aceite do seed fica só como leitura);
   - **Perfil sem papel:** `teste_instructor` não alcança `confirmEnrollment` (403) nem a lista de pedidos.
4. **Rotas que o seed não alimenta:** `page.route` com o formato real do controller (`<option>` para `getCities`/`getSchools`/`getPreEnrollmentStages`; JSON `{status, message, data}` para confirmar e rejeitar), conferido no código dos cards 01 e 11.
5. **Dependa só de ids, classes `js-*` e texto da tela**, nunca de função ou variável global do JS legado (para o mesmo spec valer depois da migração). Qualquer defeito que o spec revelar vira `knownIssue` com motivo e issue, não correção (por exemplo, o `ReferenceError` de `form` em `validations.js` ≈L78 e as mensagens de erro do 4xx sem tratamento).
6. **Snapshots-base** com o código atual, na imagem oficial do Playwright, duas execuções seguidas sem diferença; mascare o que varia (datas, protocolo, contador). Eles só mudam por decisão de uma pessoa (os cards 16 a 18 podem aprovar diferenças pontuais do Bootstrap 2).

## Fora de escopo
- Alterar produção, JS ou CSS; corrigir os defeitos que os specs mostrarem.
- Captcha e prova de posse do CPF (não existem).
- E2E de `getCities`/`getSchools` com dados reais do censo além do que o seed e o `page.route` entregam.

## Critérios de aceite
- [ ] Os fluxos do passo 3 passam contra o código atual; os dados criados são identificáveis e o Handoff diz como são limpos.
- [ ] As páginas novas têm smoke e visual, com snapshot-base reproduzível (duas execuções, diferença zero).
- [ ] O spec não referencia nome de função ou variável global do JS legado; `jqmigrate.spec.ts` lista as mesmas páginas.
- [ ] O seed só ganhou linhas (nada removido) e o Handoff lista os ids novos.

## Como verificar
```bash
cd tests/e2e && npm ci && npm run typecheck && npx playwright test --list    # esperado: sem erro, com os testes novos
# Com URL, credenciais e aprovação (imagem oficial do Playwright, como no README do E2E):
npx playwright test --project=smoke enrollmentonline       # esperado: verde
npx playwright test --project=visual enrollmentonline      # esperado: verde, duas vezes
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-13 --base=origin/docs/plano-modernizacao
```
Relate por teste: passou ou falhou, o que ficou bloqueado e as capturas (`.agents/rules/e2e-testing.md`). **Não rode contra instância com dados reais de alunos.**

## Handoff
_Preenchido por quem executar._
