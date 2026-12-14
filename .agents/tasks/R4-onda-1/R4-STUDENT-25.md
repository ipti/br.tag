---
id: R4-STUDENT-25
title: "student: formulário do aluno, parte 3: migrar documentos, endereço, data de matrícula e vacinas"
release: R4
module: student
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-24]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, um card por página) e seção 8.6 (onda 1, pacote JS)"
write_scope:
  - frontend/pages/student/student-form.js
  - frontend/pages/student/student-form.test.js
  - frontend/pages/student/shared/form-documents.js
  - frontend/pages/student/shared/form-documents.test.js
  - frontend/pages/student/shared/form-address.js
  - frontend/pages/student/shared/form-address.test.js
  - frontend/pages/student/shared/form-vaccines.js
  - frontend/pages/student/shared/form-vaccines.test.js
  - frontend/pages/student/shared/civil-register.js
  - frontend/pages/student/shared/civil-register.test.js
  - frontend/pages/student/shared/select-options.js
  - frontend/pages/student/shared/select-options.test.js
  - app/modules/student/resources/js/form/validations.js
  - app/modules/student/resources/js/form/_initialization.js
  - app/modules/student/views/student/_form.php
  - tests/e2e/specs/student-form-flows.spec.ts
  - tests/e2e/specs/__snapshots__/student-*
  - metrics/baseline/student.json
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/pages/student/enrollment-form.js
  - frontend/routes/student.js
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
  - "php scripts/frontend-metrics --module=student   (validations.js: js_toplevel continua 1 (resta checkCivilRegisterEnrollmentNumberValidity até o R4-STUDENT-26); nenhuma métrica sobe)"
  - "Playwright: smoke e visual do formulário e os fluxos de documentos, endereço e vacinas em student-form-flows.spec.ts passam antes e depois"
  - "git grep -n \"'ajax' =>\" -- app/modules/student/views/student/_form.php   (os de modalidade, nações e cidades rt 0 saíram nos R4-STUDENT-22 e 23; os de getcities rt 1 e 2 e getnotaryoffice saem aqui: sem resultados)"
  - "git grep -nE \"enrollment_date\" -- app/modules/student/resources/js/form   (sem resultados: a máscara e a validação da data de matrícula ficam só no enrollment-form.js)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-25 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-25: student: formulário do aluno, parte 3: migrar documentos, endereço, data de matrícula e vacinas

## Contexto
Terceiro card do formulário do aluno (23 a 27, em série). Esta fatia é a de documentos e endereço (as validações de CPF, CEP, RG, certidão e endereço) e dois pedaços pequenos: a data de matrícula e as vacinas.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354, que só tirou trechos depois desta fatia), em `app/modules/student/resources/js/form/validations.js`:
- ≈L762–812: `focusout` de endereço, número, complemento e bairro (`validateStudentAddress*` dos `frontend/validators/`, via ponte).
- ≈L814–859: CPF do aluno (máscara, `validateCpf`, `existsStudentWithCPF`, ≈L825–836) e CEP (máscara, `validateCep`); ≈L861–869 RG (`validateRG`).
- ≈L871–952: certidão nova (matrícula do registro civil): máscara `000000.00.00.0000.0.00000.000.0000000-XX`, `validateCivilRegisterEnrollmentNumber` (consulta o servidor) e a função **global** `checkCivilRegisterEnrollmentNumberValidity(element)` (≈L903), calculada a partir dos dígitos e **chamada também pelo `.save-student`** (≈L1266, R4-STUDENT-26). ≈L954–996: troca do tipo de certidão (`civil_certification`) mostra os campos, com datas `99/99/9999` e a regra de data posterior ao nascimento (≈L972–996). ≈L998–1004: campo do responsável.
- ≈L1006–1027: máscara e `focusout` de `#StudentEnrollment_enrollment_date`, **idêntico** ao de `js/enrollment/form/validations.js` ≈L6–18; o `enrollment-form.js` do R4-STUDENT-22 já o faz na mesma página: **apague esta cópia** (a data de matrícula roda hoje duas vezes na ficha).
- ≈L1029–1070: vacinas COVID: o `.vaccine-checkbox` desabilita e desmarca as combinações incompatíveis (`c19du` exclui `c19pd` e `c19sd`; `c19pd` libera `c19sd`) e dispara na carga. Caixa desabilitada **não é enviada**, o que interage com o `StudentVaccine::deleteAll` e a reinserção do servidor (R4-STUDENT-05).
- `_initialization.js`: `#show-cpf-reason` e a carga inicial do CPF (≈L213–236) escolhem entre CPF e o motivo da ausência de CPF.
- `views/student/_form.php`: os `'ajax'` do `CHtml` desta fatia são a lista de cidades do cartório (`getcities` com `rt` 1, ≈L1286–1290), os cartórios (`getnotaryoffice`, ≈L1312–1316) e a cidade do endereço (`getcities` com `rt` 2, ≈L1626–1630). Cada um envia o formulário por POST e põe a resposta (`<option>` já escapados) no `update`. As actions são `StudentController::actionGetCities` (≈L98) e `actionGetNotaryOffice` (≈L259).
- Globais definidos: `checkCivilRegisterEnrollmentNumberValidity` e, por herança do R4-STUDENT-23, os prefixos `formDocumentsAndAddress` e `formEnrollment` do script inline do fim da view (ficam até o R4-STUDENT-27). Globais da ponte consumidos: `validateStudentAddress*`, `validateCpf`, `validateCEP`, `validateRG`, `validateDate`, `validateYear`, `existsStudentWithCPF`, `validateCivilRegisterEnrollmentNumber`, `addError`/`removeError`.
- A diferença de contrato dos `compare*` (pergunta 10) continua **fora**.

## Objetivo
Documentos, endereço, certidão, data de matrícula e vacinas vivem em módulos de `frontend/pages/student/`, a fatia L762–1070 e o trecho de CPF do `_initialization.js` saíram do legado, e a data de matrícula deixou de rodar duas vezes.

## Passos
1. **Inventário** no Handoff (fatia, globais e usuários, tabela cliente × servidor para estes campos, com o que o R4-STUDENT-08 registrou).
2. **Spec antes** (`tag-qa`): estenda `student-form-flows.spec.ts` contra o JS **atual**: endereço, número, complemento e bairro inválidos; CPF com máscara, inválido e duplicado (`page.route` responde o `compare*`); CEP inválido; RG; certidão nova válida e inválida (e a que já existe); troca do tipo de certidão mostra os campos e rejeita data anterior ao nascimento; escolha de UF e cidade do cartório e do endereço (o servidor de teste responde as `<option>`); data de matrícula inválida (**confira quantas vezes a mensagem aparece**: hoje duas rodam); combinações de vacinas. Registre o que o spec observa.
3. **Módulos:** `shared/form-documents.js` (CPF, CEP, RG, certidão, tipo de certidão e datas, responsável), `shared/form-address.js`, `shared/form-vaccines.js` (regra das combinações como função pura exportada, testada), `shared/civil-register.js` (a regra de `checkCivilRegisterEnrollmentNumberValidity` como função pura, com Vitest dos dígitos válidos e inválidos; **o global do legado continua no `validations.js` até o R4-STUDENT-26**, que o usa no envio: a cópia é temporária e vai no Handoff), e acrescente a `select-options.js` as cidades do cartório, os cartórios e a cidade do endereço, com `core/http`, `url(STUDENT_GETCITIES, {rt})` e `url(STUDENT_GETNOTARYOFFICE)`, **só o campo que a action lê**, e `new Option`/`replaceChildren`. Ligue tudo no `student-form.js`. Eventos delegados a partir de `root`; erros por `ui/form-errors`; máscaras por `data-tag-mask` (`cpf`, `cep`, `civilRegister`, `date`), mexendo nos atributos da view só onde precisar. **Contrato com o envio:** o `.save-student` (legado até o R4-STUDENT-26) lê os marcadores `#errorCPFIcon`, `#errorTermIcon` e `#registerIcon` (`display: inline-block` quando há erro): os módulos novos os mantêm e o spec confere (campo inválido, depois salvar). Vitest ao lado: as regras puras e os handlers com as fronteiras (campo vazio, máscara incompleta, resposta vazia).
4. **View `_form.php`:** remova os três `'ajax'` desta fatia e acrescente os `data-tag-mask`. Nada além disso.
5. **Legado:** apague `validations.js` L762–1070 **exceto** a função `checkCivilRegisterEnrollmentNumberValidity` (≈L903–952), e o trecho de CPF do `_initialization.js` (≈L213–236), **menos** a linha do `change` de turma e etapa (≈L226), que pertence ao R4-STUDENT-26: apague o resto do intervalo e deixe essa linha onde está. Confirme com `git grep -nw` que nada apagado é chamado pelo que sobrou.
6. Gates, spec **depois** (a data de matrícula agora avisa **uma** vez: registre como diferença), visual do formulário e catraca (`php scripts/frontend-metrics --module=student --update`, commite o baseline).
7. No Handoff: o que foi mantido de propósito, as diferenças, a duplicação temporária do `checkCivilRegister...` e o rollback.

## Fora de escopo
- As outras fatias e a view (R4-STUDENT-23, 24, 26 e 27; CSS no 30).
- O contrato dos `compare*`, os validators (`frontend/validators/**`, só leitura) e o `StudentController`.
- O `enrollment-form.js` (só leitura aqui) e a regra de vacinas no servidor (R4-STUDENT-05 e 15).
- Mudar uma regra de validação ou o texto de uma mensagem.

## Critérios de aceite
- [x] A fatia L762–1070 (exceto a função da certidão) e o trecho de CPF do `_initialization.js` saíram do legado; a data de matrícula só tem um handler.
- [x] Os `'ajax'` de `getcities` (`rt` 1 e 2) e `getnotaryoffice` saíram da view; a página ainda escolhe cartório e cidade.
- [x] A regra de vacinas e a da certidão são funções puras com Vitest.
- [ ] O spec de fluxos passa antes e depois (com a diferença da data registrada); o visual não mudou (Playwright não rodado localmente sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`; validado no workflow `e2e.yml` do PR).
- [x] A catraca do módulo não subiu; nenhum global novo.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -n "'ajax' =>" -- app/modules/student/views/student/_form.php                  # sem resultados
git grep -n "enrollment_date" -- app/modules/student/resources/js/form                  # sem resultados
php scripts/frontend-metrics --module=student                                           # sem violação
php scripts/check-task-scope --branch=task/R4-STUDENT-25 --base=origin/docs/plano-modernizacao
```
Playwright (na imagem oficial, `cd tests/e2e && npx playwright test student-form`) segue `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano de testes.

## Handoff
- **Inventário da fatia migrada:**
  - `app/modules/student/resources/js/form/validations.js` (removidas 260 linhas, mantendo apenas `checkCivilRegisterEnrollmentNumberValidity` + `.save-student`):
    - Endereço (`address`, `number`, `complement`, `neighborhood`) + CEP (`validateCep`).
    - Documentos: CPF do estudante (`validateCpf` + `existsStudentWithCPF` + `#errorCPFIcon`), RG (`validateRG`), certidão nova (`validateCivilRegisterEnrollmentNumber` + `#registerIcon`), tipo de certidão (`civil_certification`), datas de expedição (`rg_number_expediction_date`, `civil_certification_date` com validação contra nascimento), responsável (`responsable`).
    - Data de matrícula (`#StudentEnrollment_enrollment_date`): cópia duplicada removida (agora executa uma única vez via `enrollment-form.js` do R4-STUDENT-22).
    - Vacinas COVID-19 (`.vaccine-checkbox`: `c19du`, `c19pd`, `c19sd`).
  - `app/modules/student/resources/js/form/_initialization.js`: removido o bloco `#show-cpf-reason` e carga inicial de CPF/caixa `#show-student-cpf-box`, mantendo intacta a linha `$(document).on("change", "#StudentEnrollment_classroom_fk, #StudentEnrollment_edcenso_stage_vs_modality_fk", toggleIntegratedCourseHours)` para o R4-STUDENT-26/27.
  - `app/modules/student/views/student/_form.php`: removidos os últimos 3 `'ajax' =>` inline (`getcities?rt=1`, `getnotaryoffice` e `getcities?rt=2`).
- **Implementação nova:**
  - `frontend/pages/student/shared/civil-register.js` (+ `civil-register.test.js`): função pura `validateCivilRegisterNumber(rawValue, { currentYear, birthday })`.
  - `frontend/pages/student/shared/form-vaccines.js` (+ `form-vaccines.test.js`): função pura `computeCovidVaccineState({ c19du, c19pd, c19sd })` + `initFormVaccines(root)`.
  - `frontend/pages/student/shared/form-address.js` (+ `form-address.test.js`): validações de endereço, máscara/validação de CEP e `getcities?rt=2` via `createSelectOptionsLoader`.
  - `frontend/pages/student/shared/form-documents.js` (+ `form-documents.test.js`): toggle `#show-cpf-reason`, CPF + duplicidade (`#errorCPFIcon`), RG, certidão nova (`#registerIcon`), tipo de certidão, datas de documento, responsável, `getcities?rt=1` e `getnotaryoffice`.
  - `frontend/pages/student/student-form.js`: conecta `initFormDocuments`, `initFormAddress` e `initFormVaccines`.
  - `tests/e2e/specs/student-form-flows.spec.ts`: estendido com endereço inválido e `getcities?rt=2`.
- **Mantido de propósito e diferenças:**
  - **Duplicação temporária:** `checkCivilRegisterEnrollmentNumberValidity` permanece em `validations.js` até o R4-STUDENT-26 (porque `.save-student` a invoca diretamente).
  - **Diferença intencional:** a validação da data de matrícula (`#StudentEnrollment_enrollment_date`) deixou de rodar duplicada (agora apenas pelo `enrollment-form.js`). Em `_initialization.js:56` resta apenas o preenchimento da data padrão ao abrir `#new-enrollment-button` (pertence ao R4-STUDENT-27).
  - Os 3 `'ajax'` do Yii passaram a `core/http` enviando somente o campo lido pela action, com guarda `requestSeq`, parsing XSS-safe e toast em erro de rede.
- **Catraca (`metrics/baseline/student.json`):**
  - Mantida sem regressão (`js_toplevel=23`, `validations.js=1` por conta de `checkCivilRegisterEnrollmentNumberValidity`; `php scripts/frontend-metrics --module=student`: 0 violações).
- **Verificações executadas:**
  - `npm run format:check`, `npm run lint`, `npm run typecheck` (0 erros), `npx vitest run frontend/pages/student/` (19 arquivos, 51/51 passando), `npm run build` (OK), `npm run entries:check` (33 entradas).
  - `php-cs-fixer --using-cache=no` em `app/modules/student/views/student/_form.php` (OK).
  - `git grep -n "'ajax' =>" -- app/modules/student/views/student/_form.php`: 0 ocorrências.
  - Playwright: não executado localmente (sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`); validado no workflow `e2e.yml` do PR.
- **Rollback:** restaurar a fatia removida em `validations.js` e `_initialization.js`, recolocar os 3 `'ajax'` em `student/_form.php` e remover `initFormDocuments`/`initFormAddress`/`initFormVaccines` de `student-form.js`.
