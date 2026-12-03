---
id: R4-STUDENT-20
title: "student: migrar o JS da transferência de aluno (escola e turma de destino, data) para frontend/pages/student"
release: R4
module: student
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R4-STUDENT-19]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, um card por página) e seção 8.6 (onda 1, pacote JS)"
write_scope:
  - frontend/pages/student/transfer.js
  - frontend/pages/student/transfer.test.js
  - app/modules/student/views/student/transfer.php
  - app/modules/student/resources/js/transfer/**
  - tests/e2e/specs/student-transfer-flows.spec.ts
  - tests/e2e/specs/__snapshots__/student-*
  - metrics/baseline/student.json
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/routes/student.js
  - frontend/legacy-bridge/form-messages.js
  - app/modules/student/controllers/StudentController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/student/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "php scripts/frontend-metrics --module=student   (transfer: route_literal 1 -> 0 e jquery_legacy 1 -> 0; nenhuma métrica sobe)"
  - "Playwright: smoke e visual da transferência e os fluxos de student-transfer-flows.spec.ts passam antes e depois"
  - "git grep -nE \"\\?r=|registerScriptFile|decodeHtml\" -- app/modules/student/views/student/transfer.php frontend/pages/student/transfer.js   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-20 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-20: student: migrar o JS da transferência de aluno (escola e turma de destino, data) para frontend/pages/student

## Contexto
Tela pequena, mas é o formulário de transferência de matrícula (regra crítica; o service é o R4-STUDENT-16). Migra o JS por inteiro sem mudar o comportamento. Skill `tag-js-page-migration`; referência: R3-MACETE-01.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: a transferência e os arquivos deste card não mudaram; só os números de linha do controller):
- `app/modules/student/views/student/transfer.php` registra **três** arquivos por `assetManager->publish` e `registerScriptFile` (≈L20–27): `resources/js/transfer/_initialization.js` (2 linhas), `functions.js` (14) e `validations.js` (**0 linhas**, vazio).
- `_initialization.js`: `$(function(){ initDateFieldMaskAndValidation("#StudentEnrollment_transfer_date"); })`, um **global da ponte legada** (`frontend/legacy-bridge/form-messages.js` ≈L256: máscara de data e validação no `focusout`, erro por `addError`/`removeError` se a data for inválida ou o ano estiver fora de 1900 até hoje).
- `functions.js`: ao mudar a escola de destino (`.js-select-school-classroom`), `$.ajax({url: "?r=student/student/getTransferClassrooms", type: "POST", data: {inep_id}}).success(...)` (`jquery_legacy` e `route_literal` na catraca) e `$("#StudentEnrollment_classroom_fk").empty().html(decodeHtml(response)).prop("disabled", false)`. O servidor devolve `<option>` com o **texto já escapado** (`htmlspecialchars`, `StudentController` ≈L747); o `decodeHtml` global da ponte (`<textarea>`, decodifica as entidades) desfaz o escape e o `.html()` reinterpreta: um nome de turma com `<` ou `&` vira marcação.
- Globais que a página define: **nenhum** (tudo é handler); globais da ponte que consome: `initDateFieldMaskAndValidation`, `decodeHtml`, `addError`/`removeError`. Usuários dos arquivos: só `transfer.php` (`git grep -n "js/transfer" -- app themes js frontend`).
- Defeito de comportamento que **fica**: a action usa a turma e a escola do POST sem validar lotação e ano (R4-STUDENT-16, pergunta 7).
- Catraca de hoje: `resources/js/transfer/functions.js` com `jquery_legacy` 1 e `route_literal` 1; `views/student/transfer.php` com `register_script_file` 3.

## Objetivo
O JS da transferência vive em `frontend/pages/student/transfer.js`, sem `?r=`, sem `.success()` e sem `decodeHtml`, com a mesma tela e o mesmo envio.

## Passos
1. **Inventário** no Handoff (arquivos, handlers, globais da ponte consumidos).
2. **Spec antes** (`tag-qa`): `tests/e2e/specs/student-transfer-flows.spec.ts` contra o JS **atual**: abre `student/student/transfer` com o aluno do seed, escolhe a escola de destino e confere que o select de turmas é preenchido e habilitado (com `selectOption(..., { force: true })`, porque o select2 esconde o `<select>` e copia as classes para o container), digita uma data inválida e confere o erro, e (sem enviar) confere o estado do formulário. **Não** envie a transferência no spec: ela grava; o fluxo de gravação é coberto pelo golden master do R4-STUDENT-07. Confirme o snapshot-base da página (R4-STUDENT-19).
3. **Entry** `frontend/pages/student/transfer.js`: `onPage('student/transfer', ...)`; máscara e validação da data com `components/mask` (`data-tag-mask="date"` no campo, na view) e `validators/date` + `showFieldError`/`clearFieldError` (mesma regra e mesma mensagem da ponte); a troca de escola usa `core/http` com `url(STUDENT_GETTRANSFERCLASSROOMS)` de `routes/student.js`, corpo urlencoded `inep_id`, e preenche o select **sem `decodeHtml`**: interprete a resposta com `DOMParser` (ou `new Option` a partir das `<option>`) e use o texto como texto. Registre a diferença (nome com `<` ou `&` agora aparece como texto) no Handoff. Vitest ao lado: troca de escola, resposta vazia, erro de rede (toast), data inválida.
4. **View:** `TFrontend::registerEntry('pages/student/transfer.js')`, `data-page="student/transfer"` no `<form>` (`htmlOptions`) e o `data-tag-mask` no campo da data; remova os três `registerScriptFile` e **apague** `resources/js/transfer/*` (com **aprovação humana** e `git grep` provando que ninguém mais os carrega).
5. Rode os gates e o spec **depois**; confira o visual. Atualize a catraca (`php scripts/frontend-metrics --module=student --update`) e commite `metrics/baseline/student.json`.
6. No Handoff: o que foi mantido de propósito, as diferenças e o rollback (voltar os três `registerScriptFile` e restaurar os arquivos).

## Fora de escopo
- O `StudentController::actionTransfer` e `actionGetTransferClassrooms` (R4-STUDENT-07 e 16).
- Validar lotação e ano do destino, e o sucesso exibido com destino inválido (decisão de produto).
- O select2 3 e o layout.
- O CSS da view (R4-STUDENT-29; a view não tem `style=` nem Bootstrap 2 hoje).

## Critérios de aceite
- [ ] A view usa `registerEntry`; os três `registerScriptFile` e `resources/js/transfer/` saíram (com aprovação).
- [ ] Zero `?r=`, `.success()` e `decodeHtml` na página; nenhum global novo.
- [ ] O spec de fluxos passa antes e depois; o visual da página não mudou.
- [ ] A catraca do módulo não subiu e as duas métricas do arquivo caíram para 0.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|registerScriptFile|decodeHtml" -- app/modules/student/views/student/transfer.php frontend/pages/student/transfer.js   # sem resultados
php scripts/frontend-metrics --module=student                                                                                          # sem violação
php scripts/check-task-scope --branch=task/R4-STUDENT-20 --base=origin/docs/plano-modernizacao
```
Playwright (na imagem oficial, `cd tests/e2e && npx playwright test student-transfer`) segue `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano de testes.

## Handoff
_Preenchido por quem executar._
