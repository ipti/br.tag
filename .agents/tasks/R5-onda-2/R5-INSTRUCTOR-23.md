---
id: R5-INSTRUCTOR-23
title: "instructor (JS-4): migrar a validação e o envio do formulário do professor (validations.js) e apagar js/instructor/"
release: R5
module: instructor
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-22]
size: G
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página), seção 8.5 (remoção de arquivos com uma pessoa) e seção 8.6 (onda 2, JS-n)"
write_scope:
  - frontend/pages/instructor/form.js
  - frontend/pages/instructor/form.test.js
  - frontend/pages/instructor/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/instructor/views/default/_form.php
  - app/modules/instructor/views/default/create.php
  - app/modules/instructor/views/default/update.php
  - js/instructor/form/validations.js
  - js/instructor/**
  - metrics/baseline/instructor.json
  - eslint-suppressions.json
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
  - tests/Integration/Instructor/Security/InstructorWriteSecurityTest.php
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/instructor.js
  - frontend/pages/macete/**
  - frontend/pages/classroom/form.js
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/instructor.spec.ts
  - tests/e2e/specs/instructor-flows.spec.ts
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/instructor/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): criar e editar professor com as mensagens de validação, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=instructor   (zero js_toplevel, zero register_script_file e zero inline_script em _form.php; js/instructor/ sem arquivos)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile\" -- frontend/pages/instructor app/modules/instructor/views/default   (sem resultados)"
  - "ls js/instructor   (a pasta não existe mais)"
---

# R5-INSTRUCTOR-23: instructor (JS-4): migrar a validação e o envio do formulário do professor (validations.js) e apagar js/instructor/

## Contexto
Último card de JS do [R5-INSTRUCTOR](R5-INSTRUCTOR.md): a **validação e o envio** do formulário (`js/instructor/form/validations.js`, **690 linhas**, o maior arquivo de JS do módulo e a razão do card separado), depois do [card 22](R5-INSTRUCTOR-22.md) (abas, endereço, instituição e curso, turmas). Fecha o módulo no front: ao fim, `js/instructor/` **não existe mais**.

**O arquivo (3 `js_toplevel` na catraca):** handlers por campo (nome e filiação em maiúsculas no `focusout`, e-mail, data de nascimento com intervalo de ano, nacionalidade, deficiência e os sete tipos de deficiência que se excluem entre si, CPF, CEP, endereço, número, bairro, escolaridade e cursos superiores, ≈L1–L570) e o clique de `.save-instructor` (≈L571), que agrega os erros e envia. O arquivo usa as globais `formInstructorIdentification` e `formInstructorvariableData` (definidas pelo `<script>` inline do `_form.php`, que o card 22 remove: **confira que o card 22 deixou a ponte nomeada** até este card) e define `formDocumentsAndAddress` (≈L205). Ele consome da **ponte** legada (`frontend/legacy-bridge/`): `anoMinMax` (≈L305 e ≈L317; o R3-FRONT-02 deixou-o na ponte, ver `frontend/legacy-bridge/util-pure.js`), `validateBirthdayPerson`, `addError`/`removeError` e os validadores do Educacenso (`validateInstructorAddress*`, `validateEmail`, `validatePhone`, `validateCpf`, `validateCep` já em `frontend/validators/`). **Conferido em 2026-12-15:** nenhum teste nem script lê `js/instructor/**` (o `frontend/components/mask.test.js` lê uma **cópia congelada** do aluno, `testing/legacy/student-form-masks.legacy.txt`; a pegadinha do R4-STUDENT-31 **não** se repete aqui). O executor repete essa busca (`git grep -n "js/instructor" -- frontend tests scripts themes`) antes de apagar.

**Mensagens:** `addError`/`removeError` e os validadores legados escrevem HTML de erro por campo; a migração para `ui/form-errors` (`showFieldError`/`clearFieldError`, texto com `role="alert"`) **muda o marcado** das mensagens (pergunta 8 do épico, já aprovada no R4-CLASSROOM-19 para a turma): registre no Handoff.

## Objetivo
Toda a validação e o envio do formulário em `frontend/pages/instructor/`, usando `frontend/validators/` e `ui/form-errors`, e `js/instructor/` apagada, sem mudar nenhuma regra de validação.

## Passos
1. **Rede e mapa:** confirme verdes os fluxos do card 19. Liste, por campo, o validador legado, o equivalente em `frontend/validators/` e a mensagem, em tabela no Handoff. **Sem equivalente** no `validators/` (por exemplo `anoMinMax`, que só existe como ponte), **não** invente: use a função pura da ponte (`legacy-bridge/util-pure.js`) por import ou abra card de contrato para `frontend/validators/` (arquivo com dono do R3).
2. **Estrutura:** o validador de cada aba em `shared/validation-*.js` e o `submit` no `form.js`; a ponte nomeada do card 22 (`shared/legacy-bridge-form.js`) é removida aqui. Eventos **delegados**.
3. **View:** retire o último `registerScriptFile` (`validations.js`) de `_form.php`; confirme que `create.php` e `update.php` só têm o `registerEntry` e o `data-page`.
4. **Troque, uma categoria por vez** (rode o spec a cada uma): validadores legados por `frontend/validators/*`; `addError`/`removeError` por `ui/form-errors`; máscaras por `data-tag-mask` ou o preset do componente (**nunca** `data-mask`); `$.ajax` e `alert`/`confirm` por `core/http` e `ui/dialog`. **Preserve** (e registre) as regras que parecem defeito: o intervalo de ano de nascimento (≈L305 e ≈L317: 2002 e 1941 até o ano atual), o que cada campo exige e a ordem das mensagens agregadas.
5. **Funções legadas do arquivo** (`validateNamePerson`, `validateDate`, `validateYear`, `validateCEP`, `addError`, `removeError` e as máscaras): confira cada uma contra `LEGACY_GLOBALS` de `frontend/legacy-bridge/install.js` e contra `frontend/validators/`; as que só existirem na ponte entram por import da função pura, não por global.
6. **Testes (Vitest + jsdom):** um teste por regra relevante (nome, data de nascimento nos limites, CPF, CEP, endereço, e-mail, telefone, escolaridade 6 sem curso), as mensagens agregadas e o bloqueio do envio.
7. **Remova o legado** (`js/instructor/form/validations.js` e depois a **pasta inteira**, restando só o que ainda tiver um chamador: `git grep` por qualquer referência, inclusive `$.getScript` e caminhos concatenados), com o spec verde e a **aprovação humana registrada no Handoff** (remoção de arquivo; `human_review: obrigatoria` por isso). `eslint-suppressions.json`: `npm run lint:prune`.
8. **Catraca:** `composer front:metrics:update -- --module=instructor` e commite `metrics/baseline/instructor.json` (`js_toplevel`, `route_literal` e `jquery_legacy` em zero); **rebase antes do PR** (arquivos compartilhados com outros módulos).

## Fora de escopo
- Mudar regra de validação do Educacenso, mensagens de erro do servidor e o `Instructor*::rules()`.
- O servidor, o CSS, `style=` e Bootstrap 2 (cards 27 e 28).
- Substituir select2, jQuery UI ou o Bootstrap-JS.

## Critérios de aceite
- [ ] Criar e editar professor com cada mensagem de validação passam como antes (diferença só no marcado das mensagens, aprovada).
- [ ] `js/instructor/` não existe; nenhum `window.*`, `?r=`, `registerScriptFile` nem `<script>` inline no formulário.
- [ ] `npm test` verde, sem teste que leia o arquivo apagado.
- [ ] A catraca do módulo tem `js_toplevel`, `route_literal`, `register_script_file` e `inline_script` em zero no JS; a aprovação da remoção está registrada.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/instructor app/modules/instructor/views/default   # esperado: sem resultados
ls js/instructor    # esperado: não existe
php scripts/frontend-metrics --module=instructor
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-23 --base=origin/docs/plano-modernizacao
```
Testes de navegador: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
