---
id: R5-GRADES-25
title: "grades (JS-3): migrar o JS inline do fechamento de turma em lote (batchclose) para frontend/pages/grades/batch-close"
release: R5
module: grades
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-24, R5-GRADES-21]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/grades/batch-close.js
  - frontend/pages/grades/batch-close.test.js
  - app/modules/grades/views/default/batchclose.php
  - tests/Integration/Grades/Security/GradesAccessRulesTest.php
  - tests/e2e/specs/grades-batch-close-flows.spec.ts
  - tests/e2e/specs/__snapshots__/grades-batch-close*
  - metrics/baseline/grades.json
  - eslint-suppressions.json
  - frontend/types/plugins.d.ts
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/grades.js
  - frontend/pages/macete/**
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/grades-screen-flows.spec.ts
  - tests/e2e/specs/grades-structure-flows.spec.ts
  - tests/e2e/specs/grades-concept-flows.spec.ts
  - app/modules/grades/controllers/DefaultController.php
  - app/src/Grades/Application/CloseClassroomService.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/grades/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): os fluxos do card de E2E correspondente passam como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=grades   (route_literal, register_script_file e inline_script nos arquivos do card zerados; js_toplevel em queda)"
  - "git grep -nE '\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile' -- frontend/pages/grades/batch-close.js app/modules/grades/views/default/batchclose.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-25 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-25: grades (JS-3): migrar o JS inline do fechamento de turma em lote (batchclose) para frontend/pages/grades/batch-close

## Contexto
Terceiro card de JS do [R5-GRADES](R5-GRADES.md). `app/modules/grades/views/default/batchclose.php` (56 linhas, rota `grades/default/batchClassClose`) é a tela de **fechamento de turma em lote**: lista as turmas abertas e fecha uma a uma. O JS é um `<script>` inline (≈L28–55): `fetch('?r=grades/default/ClassClosureList')` (GET) monta uma `<li id=...>` com um `<button onclick="closeClassroom(id)">` por turma, e `closeClassroom` (função global) faz `fetch('?r=grades/default/ClassClosure&classroomId=...')` com `POST` e o token no header `X-CSRF-Token`, e remove o item se a resposta tiver a chave `success`. A catraca conta: `inline_script` 1, `inline_handler` 1, `js_toplevel` 1, `route_literal` 2, `inline_style` 1.

Defeitos do JS atual (preservar a regra, mas dois são de segurança e entram no card):
- **XSS armazenado:** `element.name` entra no HTML de cada item da lista (template string) **sem escape**; o nome da turma é digitado pelo usuário. A migração monta o HTML com `html`/`sanitize`.
- Em erro (4xx ou 5xx, por exemplo 403 depois do SEC-1), o item **não** sai e o texto "Loading..." fica para sempre; a mensagem do servidor não aparece (`.alert-error-export` existe e nunca é usada). O R2-GRADES-07 sugeriu tratar `!response.ok`: **faça, é só no caminho de erro** (mostre `message` do JSON em `.alert-error-export`, limpe o "Loading..."), e registre como diferença.
- O corpo de sucesso `{success: true}` e o 403/404 do guarda do SEC-1 são o contrato.

## Objetivo
A tela de fechamento em lote roda por `frontend/pages/grades/batch-close.js`, sem `<script>` inline, sem `onclick`, sem global e com o nome da turma escapado.

## Passos
1. Confirme o spec do card 21 (fechamento) **antes** de mexer; meça a catraca.
2. **Entry:** `onPage('grades/batch-close')`; lista por `core/http` (GET em `DEFAULT_CLASSCLOSURELIST`), botões com `data-classroom-id` e evento delegado a partir do `root`; fechamento por POST em `DEFAULT_CLASSCLOSURE` com `classroomId` (rotas geradas, token de CSRF no header); item removido só em sucesso (`success`).
3. **Erro:** mensagem em `.alert-error-export` e fim do "Loading..." quando `!response.ok`; nada mais muda.
4. **View:** troque o `<script>` por `TFrontend::registerEntry('pages/grades/batch-close.js')` e `data-page`; **o `<style>`/`style=` e o `css/sagres.css` ficam para o card 28.** O teste de segurança que lê a view acompanha.
5. **Vitest:** montagem da lista com nome hostil (`<img onerror>`), sucesso, erro com mensagem.
6. **Catraca:** `php scripts/frontend-metrics --module=grades` antes e depois; `composer front:metrics:update -- --module=grades` só sem violação; `npx eslint --prune-suppressions` para as supressões dos arquivos apagados. **Rebase antes do PR:** `metrics/baseline/grades.json`, `eslint-suppressions.json` e `frontend/types/plugins.d.ts` são compartilhados com os outros cards de JS de `grades`.
7. **Handoff:** os globais que o arquivo definia e quem os usava (tabela), a catraca por arquivo (antes → depois), as diferenças de comportamento, o que ficou de propósito e o rollback (reverter o commit; os arquivos apagados voltam do histórico).

## Fora de escopo
- Mudar a regra de fechamento (R2-GRADES-07) ou o JSON de `classClosureList` (pergunta 5).
- O CSS da view (card 28).

## Critérios de aceite
- [ ] Zero `?r=`, `onclick`, `<script>` inline e global em `batchclose.php`; nome de turma com HTML não vira marcação.
- [ ] Fechar uma turma funciona como antes; falha mostra a mensagem do servidor.
- [ ] O fluxo do card 21 passa; o visual não mudou.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=grades
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/grades/batch-close.js app/modules/grades/views/default/batchclose.php      # esperado: sem resultados
cd tests/e2e && npx playwright test grades          # esperado: verde (com URL, credenciais e aprovação)
```
O `entries:check` confere que cada `TFrontend::registerEntry('pages/grades/<página>.js')` aponta para um entry que existe. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
