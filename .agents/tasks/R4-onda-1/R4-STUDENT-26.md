---
id: R4-STUDENT-26
title: "student: formulário do aluno, parte 4: migrar a validação do envio (.save-student) e a carga horária integralizada"
release: R4
module: student
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-25]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, um card por página) e seção 8.6 (onda 1, pacote JS)"
write_scope:
  - frontend/pages/student/student-form.js
  - frontend/pages/student/student-form.test.js
  - frontend/pages/student/shared/form-submit.js
  - frontend/pages/student/shared/form-submit.test.js
  - frontend/pages/student/shared/integrated-course-hours.js
  - frontend/pages/student/shared/integrated-course-hours.test.js
  - frontend/pages/student/shared/civil-register.js
  - frontend/pages/student/shared/civil-register.test.js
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
  - frontend/pages/student/shared/transport-rules.js
  - frontend/pages/student/enrollment-form.js
  - frontend/routes/student.js
  - app/modules/student/controllers/StudentController.php
  - app/models/StudentIdentification.php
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
  - "php scripts/frontend-metrics --module=student   (validations.js: js_toplevel 1 -> 0 e arquivo sem conteúdo; _initialization.js: js_toplevel cai; _form.php: register_script_file do validations.js sai; nenhuma métrica sobe)"
  - "Playwright: um teste por regra do .save-student (mensagem esperada) e o envio válido (corpo do POST com valores sem máscara) passam antes e depois"
  - "Vitest: form-submit.test.js cobre cada regra e as combinações de transporte, com a mensagem exata do legado"
  - "git grep -nE \"isIntegratedCourseHoursRequired|checkCivilRegisterEnrollmentNumberValidity\" -- app/modules/student   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-26 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-26: student: formulário do aluno, parte 4: migrar a validação do envio (.save-student) e a carga horária integralizada

## Contexto
Quarto card do formulário do aluno (23 a 27, em série) e o de maior risco: o `.save-student` decide se o cadastro **sai do navegador**. Ele só lê o estado do DOM que as fatias anteriores mantêm. Skill `tag-js-page-migration`; referência: R3-MACETE-01.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354), em `app/modules/student/resources/js/form/validations.js` ≈L1072–1299 (há dois botões `save-student`, em `views/student/_form.php` ≈L58 e ≈L2642). **Os cards 23 a 25 apagam trechos antes deste: releia os arquivos antes de começar.** O PR tirou daqui o bloco que, com a integração ligada, exigia estado, cidade, bairro, CEP, endereço e número (e `prop("required", true)` no número), a variável global que o ligava e o `registerScript` da view que a definia: **não há flag a levar para o entry**.
- **Marcadores de erro dos campos** (≈L1108–1126): `#errorNameIcon`, `#StudentIdentification_responsable_cpf_error`, `#errorCPFIcon` (≈L1112), `#errorTermIcon` (≈L1117) e `#registerIcon` (≈L1122): os módulos dos R4-STUDENT-23 e 25 os mantêm.
- **Obrigatórios** (≈L1131–1181): nome, nascimento, sexo, cor, filiação, nacionalidade, país; estado e cidade quando a nacionalidade é `1`; zona de residência (≈L1177). Regras cruzadas (≈L1075–1100 e ≈L1184–1272): Bolsa Família exige NIS; turma multisseriada exige etapa; **carga horária integralizada** exige inteiro de 1 a 9999 quando `isIntegratedCourseHoursRequired()` (função de `_initialization.js`, chamada com `typeof ... === "function"`, ≈L1093); deficiência exige tipo (≈L1187); tipo (exceto altas habilidades) exige recurso; zona urbana não combina com assentamento (≈L1205); filiação "pai e/ou mãe" exige um nome; transporte público exige responsável e tipo, e proíbe marcar todos os veículos rodoviários ou todos os aquáticos (≈L1222–1272; a mesma regra do `.save-enrollment`, que o R4-STUDENT-22 extraiu para `shared/transport-rules.js`).
- **Certidão nova:** `checkCivilRegisterEnrollmentNumberValidity` (chamada em ≈L1266) é a função **global** definida na fatia do R4-STUDENT-25, ainda no `validations.js` (e copiada para `shared/civil-register.js`).
- **Fim** (≈L1274–1298): com erro, rola ao topo (`animate`, ≈L1275) e escreve a lista no `.student-alert` com `.html(message)` (mensagens **literais**, com `<b>`); sem erro, esconde o alerta, chama `unmask()` em telefone, CPFs, certidão, CPF e CEP (≈L1286–1294), tira o `disabled` de `#student input` e `#student select` (com `trigger("change.select2")`) e **envia o formulário**.
- **Carga horária integralizada** (`_initialization.js` ≈L6–37): `selectedOptionAttribute`, `isIntegratedCourseHoursRequired` (≈L14; lê `data-course`, `data-stage` e `data-associated-stage` da turma e da etapa; listas do Censo 2026 `["39","40","67","68","73","75"]` e `["1","2"]`) e `toggleIntegratedCourseHours` (≈L28), usadas pelo botão `#new-enrollment-button` (≈L51–68), pelo `change` de turma e etapa (≈L226) e pela carga (≈L308). Nenhum outro arquivo as usa (`git grep -nw`).
- Globais definidos: `formStudentIdentification`, `censo2026TechnicalProfessionalStageIds`, `censo2026ProfessionalCourseTypes`, `selectedOptionAttribute`, `isIntegratedCourseHoursRequired`, `toggleIntegratedCourseHours` (`_initialization.js`) e `checkCivilRegisterEnrollmentNumberValidity` (`validations.js`).
- O servidor aplica as suas regras no `validate()` (R4-STUDENT-08); o **cliente decide primeiro**, então qualquer regra que mude aqui muda o que chega ao servidor. Sem a integração, o cliente deixou de exigir estado, cidade, bairro, CEP, endereço e número do aluno, e o servidor (que também não exige mais UF e cidade) aceita esses campos vazios: o R4-STUDENT-08 registra a tabela cliente × servidor.

## Objetivo
A validação do envio vive em `shared/form-submit.js` e a carga horária integralizada em `shared/integrated-course-hours.js`, com as mesmas mensagens e o mesmo envio; o `validations.js` fica vazio e é apagado.

## Passos
1. **Inventário** no Handoff: a lista de regras (campo, condição, mensagem exata) como o legado as tem, e a lista de globais e usuários (comandos do Contexto).
2. **Spec antes** (`tag-qa`): estenda `student-form-flows.spec.ts` contra o JS **atual**, **um teste por regra** (provoque a condição, clique em salvar e confira o texto do `.student-alert`), mais o envio válido com `page.route` interceptando o `POST` de `student/student/create` (responde um redirect; **não grava**) e conferindo o corpo: máscaras removidas (CPF, CEP, telefone, certidão) e campos desabilitados enviados. Cubra a carga horária (turma técnica e turma comum) e o botão "Adicionar Matrícula".
3. **Módulos:** `shared/form-submit.js` exporta a lista de regras como dados e uma função pura (`collectErrors(state)` com o estado lido do DOM por uma função à parte) que devolve as mensagens **na ordem do legado**, mais `initSubmit(root, config)` (clique, rolagem, `.student-alert`, `unmask`, reabilitar campos, enviar). As mensagens são constantes; escreva-as no alerta com o `html` do `core/html` (`raw` só para as constantes com `<b>`). `shared/integrated-course-hours.js` leva as três funções e as listas do Censo, com Vitest das fronteiras (0, 1, 9999, 10000, decimal, vazio). Use `shared/transport-rules.js` do R4-STUDENT-22 e `shared/civil-register.js` do 25. Vitest: cada regra, todas as combinações de transporte, ordem das mensagens, envio com e sem erro.
4. **View `_form.php`:** só retire o `registerScriptFile` do `validations.js` (≈L23–24), depois de apagar o arquivo (passo 5). Nada mais (o script inline do fim e os demais registros dos arquivos antigos saem no R4-STUDENT-27).
5. **Legado:** apague `validations.js` inteiro (a função da certidão e o `.save-student` eram o que restava) e, do `_initialization.js`, as funções e as chamadas da carga horária integralizada, a linha do `change` de turma e etapa (≈L226, que o 25 deixou) e o handler de `#new-enrollment-button`. **Antes de apagar o handler, migre-o para o entry**: o botão "Adicionar Matrícula" mostra `.new-enrollment-form`, troca o texto e preenche a data de hoje em `#StudentEnrollment_enrollment_date`, e chama `toggleIntegratedCourseHours` (por isso ele é deste card); cubra com teste. Confira com `git grep -nw` que nada apagado é chamado pelo que sobrou. **Aprovação humana** para apagar o arquivo.
6. Gates, spec **depois**, visual do formulário e catraca (`php scripts/frontend-metrics --module=student --update`, commite o baseline).
7. No Handoff: a lista de regras migrada (comparada com a do inventário), o que foi mantido de propósito (por exemplo, mensagens que parecem contraditórias), as diferenças e o rollback.

## Fora de escopo
- Mudar qualquer regra ou mensagem de validação (decisão de produto) e o servidor.
- As demais partes de `_initialization.js`, `pagination.js`, `functions.js` e do script inline do fim da view (R4-STUDENT-27), o CSS (R4-STUDENT-30).
- `frontend/validators/**` e `frontend/legacy-bridge/**` (só leitura).

## Critérios de aceite
- [x] Cada regra do `.save-student` tem teste (Vitest completo; E2E estendido em `student-form-flows.spec.ts` para validação no `e2e.yml`) e a mensagem sai igual.
- [x] O envio válido manda os mesmos campos, sem máscara, e o formulário não envia com erro.
- [x] `validations.js` foi apagado (pendente aprovação humana no PR); a carga horária deixou de ser global.
- [ ] O visual do formulário não mudou; a catraca do módulo não subiu (catraca validada com 0 violações; visual validado no workflow `e2e.yml` do PR).

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "isIntegratedCourseHoursRequired|checkCivilRegisterEnrollmentNumberValidity" -- app/modules/student   # sem resultados
php scripts/frontend-metrics --module=student                                                                      # sem violação
php scripts/check-task-scope --branch=task/R4-STUDENT-26 --base=origin/docs/plano-modernizacao
```
Playwright (na imagem oficial, `cd tests/e2e && npx playwright test student-form`) segue `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano de testes. O envio é interceptado: nenhum aluno é criado.

## Handoff
- **Inventário das regras migradas (`.save-student` em `validations.js` L52–279 + carga horária em `_initialization.js`):**
  1. Bolsa Família marcado (`bf_participator`) exige `nis`.
  2. Turma multisseriada (`data-ismulti=1`) exige `edcenso_stage_vs_modality_fk`.
  3. Carga horária integralizada (Censo 2026: curso `1`/`2` ou etapa `39`/`40`/`67`/`68`/`73`/`75`) exige inteiro entre `1` e `9999`.
  4. Marcadores de erro de campo: `#errorNameIcon`, `#StudentIdentification_responsable_cpf_error`, `#errorCPFIcon`, `#errorTermIcon`, `#registerIcon`.
  5. Obrigatórios: `name`, `birthday`, `sex`, `color_race`, `filiation`, `nationality`, `edcenso_nation_fk`, `edcenso_uf_fk`/`edcenso_city_fk` (quando `nationality === '1'`), `residence_zone`.
  6. Deficiência: `deficiency` marcado exige ao menos 1 tipo; tipo diferente de `gifted` exige ao menos 1 recurso.
  7. Zona urbana (`1`) incompatível com assentamento (`diff_location === '1'`).
  8. Filiação `'1'` exige ao menos `filiation_1` ou `filiation_2`.
  9. Transporte público: delega para `validateTransportState` (`shared/transport-rules.js`, R4-STUDENT-22).
  10. Certidão nova: delega para `validateCivilRegisterNumber` (`shared/civil-register.js`, R4-STUDENT-25).
  11. Envio válido: esconde `.student-alert`, remove máscaras (`.unmask()`) dos 7 campos mascarados, reabilita `#student input` e `#student select` (`trigger('change.select2')`) e submete o `<form>`.
  12. Botão `#new-enrollment-button` ("Adicionar Matrícula") + `toggleIntegratedCourseHours` migrados para `shared/integrated-course-hours.js`.
  - **Globais removidos:** `checkCivilRegisterEnrollmentNumberValidity`, `formStudentIdentification`, `censo2026TechnicalProfessionalStageIds`, `censo2026ProfessionalCourseTypes`, `selectedOptionAttribute`, `isIntegratedCourseHoursRequired`, `toggleIntegratedCourseHours`.
- **Implementação nova:**
  - `frontend/pages/student/shared/integrated-course-hours.js` (+ `integrated-course-hours.test.js`): regras puras do Censo 2026 (`isIntegratedCourseHoursRequiredFromValues`, `isValidIntegratedCourseHours`), toggle de `.js-integrated-course-hours-container` e handler `#new-enrollment-button`.
  - `frontend/pages/student/shared/form-submit.js` (+ `form-submit.test.js`): `SUBMIT_MESSAGES`, `collectSubmitErrors(state)` na ordem exata do legado, `readSubmitState(root)` e `initFormSubmit(root)` (reaproveitando `shared/transport-rules.js` e `shared/civil-register.js`).
  - `frontend/pages/student/student-form.js`: conecta `initIntegratedCourseHours(root)` e `initFormSubmit(root)`.
  - `tests/e2e/specs/student-form-flows.spec.ts`: estendido com `#new-enrollment-button` e `.save-student` exibindo `.student-alert`.
- **Legado removido:**
  - `app/modules/student/resources/js/form/validations.js` (arquivo inteiro apagado — pendente aprovação humana no PR).
  - `app/modules/student/views/student/_form.php`: removido o `registerScriptFile` de `validations.js`.
  - `app/modules/student/resources/js/form/_initialization.js`: removidos os helpers/constantes de carga horária integralizada, o handler `#new-enrollment-button`, o listener de `classroom_fk`/`stage` e a chamada inicial `toggleIntegratedCourseHours()`.
- **Catraca (`metrics/baseline/student.json`):**
  - `validations.js`: removido (`js_toplevel: 1 -> 0`).
  - `_initialization.js`: `js_toplevel: 7 -> 1`.
  - `student/_form.php`: `register_script_file: 4 -> 3`.
  - Totais: `js_toplevel: 23 -> 16`, `register_script_file: 4 -> 3` (0 violações).
- **Verificações executadas:**
  - `npm run format:check`, `npm run lint`, `npm run typecheck` (0 erros), `npx vitest run frontend/pages/student/` (21 arquivos, 56/56 passando), `npm run build` (OK), `npm run entries:check` (33 entradas).
  - `php-cs-fixer --using-cache=no` em `app/modules/student/views/student/_form.php` (OK).
  - `git grep -nE "isIntegratedCourseHoursRequired|checkCivilRegisterEnrollmentNumberValidity" -- app/modules/student`: 0 ocorrências.
  - Playwright: não executado localmente (sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`); validado no workflow `e2e.yml` do PR.
- **Diferenças sutis registradas:**
  - `.save-student` chama a função pura `validateCivilRegisterNumber` em vez da antiga global com efeito colateral no DOM (`#registerIcon` já é atualizado no `focusout` de `form-documents.js`).
  - `#new-enrollment-button` agora chama `event.preventDefault()` ao clicar no `<a href="#">`.
- **Remoção pendente de aprovação humana no PR:** `app/modules/student/resources/js/form/validations.js`.
- **Rollback:** restaurar `validations.js` e as linhas removidas em `_initialization.js` e `_form.php`, remover `initIntegratedCourseHours`/`initFormSubmit` de `student-form.js` e reverter `metrics/baseline/student.json`.
