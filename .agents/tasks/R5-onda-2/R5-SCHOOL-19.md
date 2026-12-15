---
id: R5-SCHOOL-19
title: "school (JS-2): migrar o modal de salas da escola (abrir, enviar e recarregar) para frontend/pages/school/rooms"
release: R5
module: school
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-18]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/school/rooms.js
  - frontend/pages/school/rooms.test.js
  - app/modules/school/views/school/_form.php
  - app/modules/school/views/school/_roomForm.php
  - frontend/types/plugins.d.ts
  - metrics/baseline/school.json
  - eslint-suppressions.json
  - tests/Integration/School/Security/SchoolViewContractTest.php
  - tests/e2e/specs/__snapshots__/school-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/school.js
  - frontend/routes/student.js
  - frontend/routes/instructor.js
  - frontend/pages/macete/**
  - frontend/pages/classroom/**
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/school.spec.ts
  - tests/e2e/specs/school-flows.spec.ts
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/school/controllers/SchoolController.php
  - js/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): criar, editar e excluir sala pelo modal como antes, sem pageerror nem console.error"
  - "php scripts/frontend-metrics --module=school   (inline_script e js_toplevel de _form.php em zero)"
  - "git grep -nE '<script' -- app/modules/school/views/school/_form.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-19 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-19: school (JS-2): migrar o modal de salas da escola (abrir, enviar e recarregar) para frontend/pages/school/rooms

## Contexto
**Pré-condição:** o card de testes E2E (R5-SCHOOL-17) está mesclado: ele grava os snapshots-base e os fluxos que provam que a migração não mudou o comportamento. As linhas e os números são da árvore de 2026-12-15 (`php scripts/frontend-metrics --module=school`); **confira** antes de começar cada card e guarde o antes e o depois, por métrica e por arquivo, no Handoff.

Segundo card de JS do [R5-SCHOOL](R5-SCHOOL.md): o JS das salas, que **não está em arquivo**, e sim num `<script>` inline no fim de `_form.php` (L4607–4653), depois do card 18 ter tirado os dados e os scripts do formulário. O `_roomForm.php` (parcial do modal) é o HTML carregado por ele.

O que o inline faz hoje: (1) em `a.open-room-modal` (o botão "Adicionar Sala" e o nome e o ícone de editar da grade, L4419–4423, L4454–4458, L4479) cancela o clique, e faz `$('#room-modal-container').load(url, ...)` por GET e `modal('show')` (Bootstrap 2, `data-dismiss`); (2) no `submit` do `#room-form` faz `$.ajax` POST com `form.serialize()` e, se a resposta é JSON com `status === 'success'`, esconde o modal e `location.reload()`; se não, é HTML com os erros do formulário e o recoloca no `#room-modal-container` (erro de rede: `alert('Erro ao processar requisição.')`). `e.stopImmediatePropagation()` e o `return false` **existem para evitar que os handlers de `pagination.js` e `validations.js` capturem o clique** (que o card 18 acabou de migrar: o entry deve cuidar da ordem).

A exclusão da sala (`CButtonColumn` de `_form.php` L4481–4485) **não é JS do módulo**: é o script do `CGridView` do Yii, que o card 04 conferiu; fica como está.

## Objetivo
O modal de salas roda de `frontend/pages/school/rooms.js`, sem `<script>` em `_form.php`, e se comporta como antes.

## Passos
1. **Meça antes** (`php scripts/frontend-metrics --module=school`) e confirme que os fluxos de sala do card 17 passam.
2. **Entry** `frontend/pages/school/rooms.js` (`onPage`, delegação em `document` como hoje, `core/http` para o GET do parcial e o POST, `JSON.parse` com tratamento do HTML de erro). O entry é carregado por `TFrontend::registerEntry('pages/school/rooms.js')` no `_form.php` (junto do `form.js` do card 18 ou dentro dele: escolha o que preserva a ordem dos handlers e registre no Handoff).
3. **`_form.php` e `_roomForm.php`:** tire o `<script>` inline e preserve `#room-modal-container`, `#roomModal`, `#room-form`, `a.open-room-modal` e o `data-dismiss`. O parcial não muda além do necessário.
4. **Teste Vitest** do tratamento de resposta (JSON de sucesso, HTML de erro, erro de rede).
5. **Catraca e supressões:** `composer front:metrics:update -- --module=school`. **Arquivos compartilhados:** `metrics/baseline/school.json` (editado por todos os cards de JS e CSS, em série pela `depends_on`), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (também editados por cards de outros módulos): **faça merge da base antes do PR** e não deixe a baseline divergir.
6. **Testes de texto e snapshots:** `SchoolViewContractTest` (sem `<script>` em `_form.php`; os ids do modal preservados) e os snapshots `school-*` (só mudam por decisão de uma pessoa).

## Fora de escopo
- O restante do formulário (card 18) e o botão de excluir da grade (script do Yii).
- A regra de salas no servidor (cards 04 e 14).

## Critérios de aceite
- [ ] Criar, editar e excluir sala pelo modal funcionam como antes (spec do card 17).
- [ ] `_form.php` não tem mais nenhum `<script>`; `inline_script` e `js_toplevel` do arquivo em zero na catraca.
- [ ] `npm run lint && npm run typecheck && npm test && npm run build` e `npm run entries:check` verdes; visual sem diferença.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=school          # esperado: sem violação
git grep -n "<script" -- app/modules/school/views/school/_form.php   # esperado: sem resultados
```
Playwright: `.agents/rules/e2e-testing.md` (URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
