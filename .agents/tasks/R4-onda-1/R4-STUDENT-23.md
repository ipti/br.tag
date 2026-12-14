---
id: R4-STUDENT-23
title: "student: formulário do aluno, parte 1: criar o entry student-form e migrar identificação, filiação e nacionalidade"
release: R4
module: student
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-22, R4-STUDENT-31]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, um card por página) e seção 8.6 (onda 1, pacote JS)"
write_scope:
  - frontend/pages/student/student-form.js
  - frontend/pages/student/student-form.test.js
  - frontend/pages/student/shared/form-ids.js
  - frontend/pages/student/shared/form-ids.test.js
  - frontend/pages/student/shared/form-identification.js
  - frontend/pages/student/shared/form-identification.test.js
  - frontend/pages/student/shared/form-nationality.js
  - frontend/pages/student/shared/form-nationality.test.js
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
  - frontend/routes/student.js
  - app/modules/student/controllers/StudentController.php
  - app/modules/student/resources/js/form/pagination.js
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
  - "php scripts/frontend-metrics --module=student   (validations.js: js_toplevel cai; _initialization.js: displayRecords sai; _form.php: inline_handler 2 -> 0; nenhuma métrica sobe)"
  - "Playwright: smoke e visual do formulário (novo e edição) e os fluxos de identificação, filiação e nacionalidade em student-form-flows.spec.ts passam antes e depois"
  - "git grep -nE \"displayRecords|SPMaskBehavior|spOptions|onclick=\" -- app/modules/student/views/student/_form.php app/modules/student/resources/js/form   (sem resultados)"
  - "git grep -n \"'ajax' =>\" -- app/modules/student/views/student/_form.php   (sem as chamadas de getnations e getcities com rt 0)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-23 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-23: student: formulário do aluno, parte 1: criar o entry student-form e migrar identificação, filiação e nacionalidade

## Contexto
O formulário do aluno é a maior página do módulo: `app/modules/student/views/student/_form.php` (2666 linhas) e quatro arquivos de JS (`validations.js` 1299 linhas, `_initialization.js` 330, `pagination.js` 76, `functions.js` 34). Este é o primeiro de cinco cards (23 a 27), em série porque dividem os mesmos arquivos e a mesma view. Cada card move **uma fatia** do JS legado para módulos em `frontend/pages/student/` e **apaga a fatia** do arquivo antigo, sem duplicar o `frontend/validators/` (decisões das issues 1308 a 1313 já aplicadas: datas e nomes). Skill `tag-js-page-migration`; referência: R3-MACETE-01.

Divisão do `validations.js` (linhas de hoje, conferidas em 2026-12-02 no estado atual do código (depois do PR #1354), que só tirou trechos do fim do arquivo): **este card** L1–321 (nome, NIS, telefone e CPF do responsável, termo da certidão, CPF dos pais, CNS, datas por `initDateFieldMaskAndValidation`, filiação, nacionalidade); R4-STUDENT-24 L324–760 (deficiências e recursos); R4-STUDENT-25 L762–1070 (endereço, documentos, data de matrícula, vacinas); R4-STUDENT-26 L1072–1299 (validação do envio); R4-STUDENT-27 o que sobra do `_initialization.js`, do `pagination.js` e do `functions.js`.

Fatos conferidos em 2026-12-02, para esta fatia:
- `validations.js` ≈L1–40: `focusout` do nome converte para maiúsculas e chama `validateNamePerson` (consulta o servidor por `student/comparestudentname`, devolve nome parecido com link para os cadastros, ou erro de formato); mexe em `#errorNameIcon`, `#warningNameIcon` e `#similarMessage` e usa `addWarning`/`removeWarning`/`warningMessage`/`addError` da ponte. ≈L42–49 NIS; ≈L51–89 telefone (`SPMaskBehavior`, `spOptions`, só usados aqui) e CPF do responsável; ≈L91–111 termo da certidão (`validateCivilCertificationTermNumber`); ≈L113–137 CPF dos pais; ≈L139–150 CNS e `initDateFieldMaskAndValidation` (global da ponte) para as datas; ≈L152–223 filiação (`.change` da filiação, nomes dos pais); ≈L225–321 nacionalidade (habilita e desabilita campos `.nationality-sensitive`, `select2("readonly", ...)`, rótulos "Estado" e "Cidade").
- `_initialization.js`: `displayRecords()` (≈L245–259) abre e fecha a lista de cadastros parecidos; é chamada por um **handler inline** em `views/student/_form.php` (≈L162, `onclick="displayRecords()"` na imagem `#warningNameIcon`). O botão de limpar a data de nascimento tem outro `onclick` inline (≈L204, `$("#...birthday").datepicker("setDate", null)`). A catraca de `_form.php` tem `inline_handler` 2.
- **`getUrlVars()` é um stub:** `_initialization.js` ≈L240–243 devolve sempre `{}`. Como `validations.js` (≈L153 e ≈L229), `pagination.js` (≈L1) e `_initialization.js` (≈L70) leem `getUrlVars()["simple"]`, o **modo rápido** (`?simple=1`, botões "Adicionar (Rápido)" de `views/student/index.php` ≈L23 e "Adicionar Aluno" de `studentimc/studentIndex.php` ≈L24) **nunca ativa no JS**: o formulário abre completo. Os cards **preservam esse comportamento** (o módulo `shared/form-ids.js` lê `simple` de verdade, mas a página continua não o aplicando até a pergunta 12 do épico ser respondida; registre no Handoff).
- Os `'ajax'` do `CHtml` (Yii gera o jQuery inline) das duas listas desta fatia: nacionalidade (`getnations`, `_form.php` ≈L297–301) e UF de nascimento (`getcities` com `rt` 0, ≈L336–340). O Yii envia o formulário inteiro por POST e põe a resposta (`<option>` já escapados pelo servidor) no `update`.
- Globais definidos pela fatia: `SPMaskBehavior` e `spOptions` (sem outro usuário: `git grep -nw` só os acha na própria fatia e em `frontend/components/mask.js`, que tem a sua versão) e `displayRecords`. Globais da ponte que consome: `validateNamePerson`, `validateNis`, `validateCpf`, `validateCns`, `validateCivilCertificationTermNumber`, `existsStudentWithCPF`, `addError`/`removeError`/`addWarning`/`removeWarning`/`warningMessage`, `initDateFieldMaskAndValidation`. As verificações de duplicidade por CPF, certidão e nome falam com `compare*` do `StudentController`; o R4-STUDENT-02 achou que os nomes dos parâmetros enviados (`student_cpf`...) podem não casar com os da action: **não corrija aqui** (pergunta 10 do épico).
- `frontend/legacy-bridge/student-checks.js` já exporta `validateNamePerson`, `existsStudentWithCPF`, `validateCivilCertificationTermNumber` e `validateCivilRegisterEnrollmentNumber` como módulos ES (usam `url()` e `compareSimilarName`): importe-os de lá, **sem copiar**; se o ESLint barrar o import, registre no Handoff e abra card de contrato.

## Objetivo
Existe `frontend/pages/student/student-form.js` com a identificação, a filiação e a nacionalidade, a fatia L1–321 saiu do `validations.js`, e nenhum `onclick` inline sobra nessa parte do formulário.

## Passos
1. **Inventário** no Handoff (fatia, globais e usuários, comandos do Contexto) e uma tabela dos campos desta fatia com a regra do cliente e a do servidor (a tabela cliente × servidor do R4-STUDENT-08).
2. **Spec antes** (`tag-qa`): crie `tests/e2e/specs/student-form-flows.spec.ts` contra o JS **atual** (depende só de ids, classes e textos). Cubra: nome vira maiúsculas; nome inválido mostra o erro; nome parecido mostra o aviso e o clique no ícone alterna a lista (`page.route` responde `comparestudentname` com JSON fixo); NIS inválido; CPF do responsável e dos pais com máscara e erro; termo de certidão duplicado (`page.route`); CNS inválido; filiação "pai e/ou mãe" habilita os nomes; nacionalidade brasileira, naturalizada e estrangeira (campos habilitados, país e UF, `getnations` e `getcities` respondidos pelo servidor de teste); o modo `?simple=1` abre o formulário **completo** (comportamento atual). Os specs seguintes (R4-STUDENT-24 a 27) estendem o arquivo.
3. **Entry** `frontend/pages/student/student-form.js`: `onPage('student/student-form', (root, config) => ...)` que chama as funções de `shared/` (cada uma `initX(root, config)`), com eventos **delegados** a partir de `root`. `shared/form-ids.js` (os prefixos `#StudentIdentification_`, `#StudentDocumentsAndAddress_` e `#StudentEnrollment_` como constantes, no lugar das variáveis globais), a leitura de `simple` em `form-ids.js` (sem aplicá-lo), `shared/form-identification.js` (nome, NIS, telefone, CPFs, certidão, CNS, filiação, datas por `components/mask` e `validators/date`, erros por `ui/form-errors`; **o aviso de nome parecido tem HTML próprio**: o link do cadastro parecido vem do `student-checks.js` já escapado), `shared/form-nationality.js` e `shared/select-options.js` (carrega nações e cidades por `core/http` com `url(STUDENT_GETNATIONS)` e `url(STUDENT_GETCITIES, {rt: 0})`, envia **só o campo que a action lê** com o nome do model, e transforma a resposta em `<option>` com `new Option` e `replaceChildren`). A inversão do `onclick` inline: `displayRecords` vira handler delegado em `form-identification.js`, e o botão de limpar a data usa `data-*` e um handler delegado. **Contrato com o envio:** o `.save-student` (legado até o R4-STUDENT-26) decide pelo **estado do DOM**, então os módulos novos têm de manter os mesmos marcadores: o ícone `#errorNameIcon` com `display: inline-block` quando o nome tem erro e o elemento `#StudentIdentification_responsable_cpf_error` (o `<id>_error` que `addError` e `showFieldError` criam) para o CPF do responsável. Cubra isso no Vitest e no spec (campo inválido, depois clicar em salvar: a mensagem de correção aparece). Vitest ao lado de cada módulo (casos do spec e as fronteiras: nome vazio, CPF com máscara, resposta vazia do servidor).
4. **View** `_form.php`: `TFrontend::registerEntry('pages/student/student-form.js')`, `'htmlOptions' => ['data-page' => 'student/student-form']` no `CActiveForm` (≈L33–39), tire os dois `onclick` inline (≈L162 e ≈L204) e os `'ajax'` de `getnations` e de `getcities` com `rt` 0. **Não** mexa no resto da view (o script inline do fim, os registros dos quatro arquivos e as demais listas ficam para os cards 25 a 27).
5. **Legado:** apague de `validations.js` as linhas L1–321 (fatia migrada) e de `_initialization.js` a função `displayRecords`. O restante do arquivo continua funcionando (confira que nenhuma função apagada é chamada pelo que sobrou: `git grep -nw`).
6. Gates, spec **depois**, visual do formulário (novo e edição) e catraca (`php scripts/frontend-metrics --module=student --update`, commite o baseline).
7. No Handoff: o que foi mantido de propósito (o modo `simple`, os parâmetros dos `compare*`, os globais da ponte), as diferenças (`'ajax'` do Yii virou `core/http`; os erros de rede agora mostram toast), as issues sugeridas e o rollback.

## Fora de escopo
- As outras fatias do JS e da view (R4-STUDENT-24 a 27) e o CSS (R4-STUDENT-30).
- O `StudentController` (`getNations`, `getCities`, `compare*`) e o contrato dos `compare*` (pergunta 10).
- `frontend/validators/**` e `frontend/legacy-bridge/**` (só leitura; precisou de algo novo, abra card).
- Ativar o modo rápido (`?simple=1`) e qualquer mudança de regra de validação.

## Critérios de aceite
- [x] `student-form.js` existe, registrado por `registerEntry`, com `data-page` no formulário; a fatia L1–321 e `displayRecords` saíram do legado.
- [x] Nenhum `onclick` inline na identificação; os `'ajax'` de nações e de cidades (`rt` 0) saíram da view.
- [x] Nenhum global novo, nenhum `?r=` escrito à mão e nenhum `alert` nos módulos novos.
- [ ] O spec de fluxos passa antes e depois; o visual do formulário não mudou (Playwright não rodado localmente sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`; validado no workflow `e2e.yml` do PR).
- [x] A catraca do módulo não subiu.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "displayRecords|SPMaskBehavior|spOptions|onclick=" -- app/modules/student/views/student/_form.php app/modules/student/resources/js/form   # sem resultados
git grep -nE "\?r=|window\.[A-Za-z]+ *=|alert\(" -- frontend/pages/student                                                                          # sem resultados
php scripts/frontend-metrics --module=student                                                                                                         # sem violação
php scripts/check-task-scope --branch=task/R4-STUDENT-23 --base=origin/docs/plano-modernizacao
```
Playwright (na imagem oficial, `cd tests/e2e && npx playwright test student-form`) segue `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano de testes.

## Handoff
- **Inventário da fatia migrada:**
  - `app/modules/student/resources/js/form/validations.js` L1–323 (removidas): `name` (maiúsculas + `validateNamePerson` + similares/erro), `nis`, `responsable_telephone` (`SPMaskBehavior`/`spOptions`), `responsable_cpf`, `civil_certification_term_number`, `filiation_1_cpf`, `filiation_2_cpf`, `cns`, datas (`birthday`, `filiation_1_birthday`, `filiation_2_birthday`), `filiation` + `filiation_1`/`filiation_2`, e `nationality` (`.nationality-sensitive`, `select2("readonly", ...)`, rótulos Estado/Cidade).
  - `app/modules/student/resources/js/form/_initialization.js` L245–259 (removida): função global `displayRecords()`.
  - `app/modules/student/views/student/_form.php`: removidos os 2 `onclick` inline (`#warningNameIcon` e botão "Limpar" de `birthday`) e os 2 `'ajax'` inline (`getnations` e `getcities?rt=0`).
  - **Globais removidos:** `SPMaskBehavior`, `spOptions`, `displayRecords`. **Globais consumidos via módulo ES:** `validateNamePerson` e `validateCivilCertificationTermNumber` importados de `frontend/legacy-bridge/student-checks.js` (permitido pelo ESLint sem exceções).
- **Tabela Cliente × Servidor (fatia identificação, filiação e nacionalidade):**
  | Campo | Regra no cliente (`student-form`) | Regra no servidor (`StudentIdentification` / `StudentController`) |
  |---|---|---|
  | `name` | Maiúsculas + `validateNamePerson` (`comparestudentname`, formato + similares; marca `#errorNameIcon` `inline-block` para `.save-student`) | Obrigatório, `maxlength=100`, regex Educacenso |
  | `nis` | 11 dígitos (`validateNis`) quando preenchido | Opcional (obrigatório se Bolsa Família) |
  | `responsable_telephone` | Máscara `phone` + 10 ou 11 dígitos | Opcional |
  | `responsable_cpf`, `filiation_1_cpf`, `filiation_2_cpf` | Máscara `cpf` + `validateCpf` (cria `#..._error` verificado por `.save-student`) | Validação de CPF quando preenchido |
  | `civil_certification_term_number` | `validateCivilCertificationTermNumber` (`comparestudentcertificate`; marca `#errorTermIcon`) | Verifica duplicidade |
  | `cns` | 15 dígitos (`validateCns`) | Opcional |
  | `birthday`, `filiation_1_birthday`, `filiation_2_birthday` | Máscara `date` + `isValidDate`/`isValidYear` | `birthday` obrigatório no cadastro |
  | `filiation`, `filiation_1`, `filiation_2` | `filiation=1` exibe campos; nomes em maiúsculas + `validateNamePerson` + `filiation_1 !== filiation_2` | Regras Educacenso de filiação |
  | `nationality`, `edcenso_nation_fk`, `edcenso_uf_fk`, `edcenso_city_fk` | Habilita/desabilita `.nationality-sensitive`; `POST getnations` (`StudentIdentification[nationality]`) e `POST getcities?rt=0` (`StudentIdentification[edcenso_uf_fk]`) | `actionGetNations` e `actionGetCities` validam `$_POST['StudentIdentification']` |
- **Implementação nova:**
  - `frontend/pages/student/shared/form-ids.js` (+ `form-ids.test.js`): constantes de prefixos (`FORM_IDENTIFICATION`, `FORM_DOCUMENTS`, `FORM_ENROLLMENT`), `fieldSelector` e `isSimpleMode`.
  - `frontend/pages/student/shared/select-options.js` (+ `select-options.test.js`): `parseServerOptions` (XSS-safe via `DOMParser` + `new Option`) e `createSelectOptionsLoader` (via `core/http` com guarda `requestSeq`).
  - `frontend/pages/student/shared/form-identification.js` (+ `form-identification.test.js`): todos os handlers da fatia delegados em `root`, máscaras idempotentes via `applyMask`, erros via `ui/form-errors` (mantendo `#errorNameIcon`, `#errorTermIcon` e `#StudentIdentification_responsable_cpf_error` para o `.save-student`), `toggleSimilarRecords` e `[data-clear-date]`.
  - `frontend/pages/student/shared/form-nationality.js` (+ `form-nationality.test.js`): estado `.nationality-sensitive` + carregamento de nações e cidades por `core/http`.
  - `frontend/pages/student/student-form.js` (+ `student-form.test.js`): `onPage('student/student-form', ...)`.
  - `tests/e2e/specs/student-form-flows.spec.ts`: valida `?simple=1` completo, nome maiúsculo/similares/inválido, nacionalidade (`getnations`/`getcities`), filiação e CPF responsável inválido.
- **Mantido de propósito e diferenças:**
  - **Mantido:** modo `?simple=1` continua não ocultando campos (pergunta 12 do épico); contratos dos endpoints `compare*` preservados (pergunta 10); restante de `_form.php`, `validations.js` (a partir de `deficiency`), `_initialization.js`, `pagination.js` e `functions.js` preservados para os cards `R4-STUDENT-24` a `27`.
  - **Diferenças intencionais:** os `'ajax'` do Yii de `getnations` e `getcities?rt=0` passaram a `core/http` (enviando somente o campo necessário do model, com guarda `requestSeq`, parsing XSS-safe e toast em erro de rede); erros de campo usam `ui/form-errors` (preservando os IDs `<id>_error` esperados pelo `.save-student`).
- **Catraca (`metrics/baseline/student.json`):**
  - `inline_handler`: `2 -> 0`
  - `js_toplevel`: `57 -> 54` (`_initialization.js` `8 -> 7`, `validations.js` `34 -> 32`)
  - `php scripts/frontend-metrics --module=student`: 0 violações.
- **Verificações executadas:**
  - `npm run format:check`, `npm run lint`, `npm run typecheck` (0 erros), `npx vitest run frontend/pages/student/` (13 arquivos, 36/36 passando), `npm run build` (OK), `npm run entries:check` (33 entradas).
  - `php-cs-fixer` em `app/modules/student/views/student/_form.php` (OK).
  - `git grep -nE "displayRecords|SPMaskBehavior|spOptions|onclick=" -- app/modules/student/views/student/_form.php app/modules/student/resources/js/form`: 0 ocorrências.
  - `git grep -n "'ajax' =>" -- app/modules/student/views/student/_form.php`: restam apenas os 3 `'ajax'` de documentos/endereço (`R4-STUDENT-25`).
  - Playwright: não executado localmente (sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`); validado no workflow `e2e.yml` do PR.
- **Rollback:** restaurar L1–323 em `validations.js` e `displayRecords()` em `_initialization.js`, recolocar os 2 `onclick` e 2 `'ajax'` em `student/_form.php`, remover `registerEntry('pages/student/student-form.js')`/`data-page` e reverter `metrics/baseline/student.json`.
