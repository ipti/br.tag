---
id: R4-STUDENT-04
title: "student: golden master do cadastro de aluno (StudentController::actionCreate) e a base de testes do módulo"
release: R4
module: student
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-02, R1-TEST-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 6 (B3) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Student/GoldenMaster/StudentGoldenMasterTestCase.php
  - tests/Integration/Student/GoldenMaster/TestableStudentController.php
  - tests/Integration/Student/GoldenMaster/StudentRegistrationGoldenMasterTest.php
  - tests/Integration/Student/GoldenMaster/StudentRegistrationKnownBugsTest.php
  - tests/Support/Builders/StudentGoldenMasterDatasetBuilder.php
  - tests/_data/student-golden-master/registration/**
read_only:
  - app/modules/student/controllers/StudentController.php
  - app/modules/student/models/**
  - app/models/**
  - tests/Support/IntegrationTestCase.php
  - tests/Integration/Grades/GoldenMaster/**
  - tests/Support/Builders/FakerFactory.php
  - tests/providers/CustomProvider.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/student/controllers/**
  - app/src/**
acceptance:
  - "composer test:integration -- --filter StudentRegistrationGoldenMaster   (verde no código atual, duas execuções seguidas, snapshot sem alteração)"
  - "composer test:integration -- --filter StudentRegistrationKnownBugs   (só testes incompletos, com o link da issue)"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao...HEAD -- app/   (vazio: este card só escreve testes e dados de teste)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-04 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-04: student: golden master do cadastro de aluno (StudentController::actionCreate) e a base de testes do módulo

## Contexto
O cadastro de aluno é regra crítica (matrícula incluída), então nenhum service sai antes deste golden master (skill `tag-golden-master`). Este card também monta a **base de testes do módulo**, que os outros golden masters do `student` reaproveitam (R4-STUDENT-05 a 09).

O que `app/modules/student/controllers/StudentController.php::actionCreate` (≈L372–491) faz hoje, conferido em 2026-12-02 no estado atual do código (depois do PR #1354: o comportamento atual, errado ou não, é o que se grava):
- **Pré-condição (≈L389–392):** só processa se vierem os quatro grupos `StudentIdentification`, `StudentDocumentsAndAddress`, `StudentRestrictions` e `StudentDisorder`; senão renderiza o formulário.
- **Duplicidade antes de gravar:** CPF (≈L404–410) e número do termo da certidão (≈L411–417): flash `error` e `redirect(['index'])` **sem gravar nada** (a mensagem do CPF diz "do responsável", mas a consulta é no CPF do aluno).
- **Gravação sem transação, em sequência (≈L424–429):** `validate()` da ficha e dos documentos, `save()` da ficha, `save()` dos documentos, das restrições e dos transtornos. Falha depois da ficha deixa a ficha gravada e renderiza o formulário sem mensagem.
- **Documentos:** `student_fk` recebe o **INEP** da ficha (≈L420), enquanto o `actionUpdate` grava o **id** (≈L535): divergência entre create e update.
- **Matrícula inline (≈L431–451):** só se `StudentEnrollment[classroom_fk]` vier preenchido. Status `1` grava `enrollment_date = hoje`; qualquer outro status lê a data em `d/m/Y` e, se for inválida ou vazia, usa hoje (≈L440–445). `create_date` = hoje; `daily_order = getDailyOrder()` (contagem de matrículas da turma + 1, `app/models/StudentEnrollment.php` ≈L467). `$saved` vira `false` (≈L447) e só volta a `true` se `validate()` e `save()` da matrícula passarem: com matrícula inválida a **ficha já está gravada**, nenhuma mensagem aparece e o formulário volta (um segundo envio com o mesmo CPF cai na checagem de duplicidade).
- **Vacinas (≈L453–462):** `deleteAll("student_id = ...")` (≈L454) e reinserção, **mesmo quando `$saved` é falso**.
- **Final (≈L464–477):** `Log::saveAction('student', id, 'C', nome)`, flash `success` (`'O Cadastro de ... foi criado com sucesso!'`) e `redirect(['index', 'sid' => id])`. Não há mais chamada a serviço externo depois da gravação: o fim da action é o `$saved`.
- As rotas e o acesso já foram protegidos no R4-STUDENT-02; o golden master descreve o controller **depois** dele.
- As regras de `validate()` dos models de aluno estão em `app/models/StudentIdentification.php` (`rules()` ≈L149: obrigatórios `school_inep_id_fk, birthday, sex, name, color_race, filiation, nationality, edcenso_nation_fk, deficiency, send_year`; a regra do cenário `formSubmit`, que exigia UF e cidade, foi removida) e são caracterizadas à parte no R4-STUDENT-08.

Como executar a action sem alterar produção: `redirect()` e `Yii::app()->end()` terminam o processo e `render()` precisa de tema. Use uma **subclasse de teste** do controller (`TestableStudentController`, em `tests/`) que sobrescreve `redirect()` e `render()` para **registrar** a rota, os parâmetros, a view e os dados, mais um componente `user` falso (`loginInfos->id`, `school`, `year`, `setFlash` em memória). A action não consulta `features` (conferir se algum model do fluxo o faz; se sim, um componente `features` falso). O `README.md` do golden master de notas (`tests/Integration/Grades/GoldenMaster/README.md`) explica o harness que ele montou (`CWebApplication` mínima, `TLog`, `TagModel::save()` e `isGuest`): reaproveite as soluções. Se a subclasse for inviável, use uma cópia literal e comentada da orquestração (como o `LegacyGradesRunner`) e **registre o motivo** no Handoff; nesse caso, o R4-STUDENT-14 precisará de um card para trocar o runner.

## Objetivo
O cadastro de aluno (com e sem matrícula, duplicidade, vacinas e falhas parciais) tem snapshot do comportamento atual e teste verde, e o módulo ganha a base de testes (`StudentGoldenMasterTestCase`, controller de teste e builder de dataset) para os próximos golden masters.

## Passos
1. Confirme o R4-STUDENT-02 integrado e `git diff --stat origin/docs/plano-modernizacao -- app/` vazio no seu branch. Liste no Handoff cada regra do fluxo (uma por linha, com o método legado), como na seção 4 da skill.
2. **Base.** `StudentGoldenMasterTestCase` (estende `Tag\Tests\Support\IntegrationTestCase`): sobe a `CWebApplication` mínima com `user` falso (e `features`, se algum model do fluxo o consultar), fixa o fuso, **restaura** `date_default_timezone_set` e o estado global no `tearDown` (a action chama `date_default_timezone_set('America/Recife')`), mascara datas e ids no snapshot e usa uma aplicação de teste cujo `end()` lança uma exceção capturada pelo teste (as actions dos R4-STUDENT-05 a 09 chamam `Yii::app()->end()`, e o PHP encerraria o processo). `TestableStudentController`: subclasse de `StudentController` que registra `redirect`, `render` e o flash, e não chama `Yii::app()->end()`.
3. **Dataset** (`StudentGoldenMasterDatasetBuilder`, Faker pt_BR com semente fixa e `CustomProvider`; **não** use `ClassroomDataBuilder`, cujo nome e horários ignoram a semente): uma escola, uma ou duas turmas do ano do teste (uma com vagas, uma lotada opcional) e os dados mínimos válidos dos quatro grupos de formulário. Nenhum dado real.
4. **Casos** (cada um com o `$_POST` completo no dataset): (a) sem matrícula; (b) com matrícula, status 1; (c) com matrícula, status diferente de 1 e data válida; (d) idem com data inválida e com data vazia (`enrollment_date` cai em hoje); (e) CPF duplicado; (f) termo de certidão duplicado; (g) vacinas (duas ids); (h) falta de campo obrigatório na ficha (renderiza, nada gravado); (i) matrícula inválida (ex.: `status` não numérico): ficha gravada, sem flash, sem redirect; (j) `id_indigenous_people` vazio (vira nulo); (k) falha ao gravar restrições ou transtornos (ex.: valor fora do domínio): estado parcial.
5. **Snapshot** em `tests/_data/student-golden-master/registration/snapshot.json`: por caso, o desfecho (`redirect` com rota e parâmetros, ou `render` com a view), o flash (chave e texto), as linhas gravadas (ficha, documentos, restrições, transtornos, matrículas, vacinas, log) com **ids trocados por nomes simbólicos**, datas por `<hoje>`/`<last_change>`/`<create_date>` e os erros de validação por model. Chaves ordenadas, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`, quebra de linha no fim, sem caminho absoluto.
6. Rode `composer test:integration -- --filter StudentRegistrationGoldenMaster` **duas vezes** e confira `git status --short tests/_data` sem mudança entre elas.
7. **Defeitos** (`StudentRegistrationKnownBugsTest`): para cada um, um teste do comportamento esperado marcado `markTestIncomplete('Bug: <issue>')`: ficha gravada com matrícula inválida; vacinas gravadas com `$saved` falso; `student_fk` dos documentos com o INEP no create e com o id no update; mensagem de CPF "do responsável". Liste as issues sugeridas (título, passos, atual × esperado) no Handoff, sem corrigir.
8. Escreva no Handoff como rodar, o que cada caso cobre e o que ficou de fora (upload, escopo por escola).

## Fora de escopo
- Qualquer alteração em `app/**` (a skill proíbe).
- A atualização (R4-STUDENT-05), a matrícula (06), a transferência e a exclusão (07), as regras dos models (08) e o IMC (09).
- Corrigir os defeitos listados.

## Critérios de aceite
- [x] O golden master passa no código atual, duas vezes, sem alterar o snapshot.
- [x] Os 11 casos do passo 4 estão no snapshot, com ids, datas e IDs de linha normalizados.
- [x] Cada defeito tem teste incompleto com issue sugerida.
- [x] Nenhum arquivo de `app/` mudou.
- [x] `StudentGoldenMasterTestCase`, `TestableStudentController` e o builder estão documentados no Handoff para os próximos cards.

## Como verificar
```bash
composer test:integration -- --filter StudentRegistrationGoldenMaster   # verde; rode duas vezes
git status --short tests/_data/student-golden-master                       # sem mudança entre as duas execuções
composer test:integration -- --filter StudentRegistrationKnownBugs        # só incompletos
composer lint
git diff --stat origin/docs/plano-modernizacao...HEAD -- app/            # vazio
php scripts/check-task-scope --branch=task/R4-STUDENT-04 --base=origin/docs/plano-modernizacao
```
Requer os containers `tag-app` e `mysql-test` (mesmo ambiente do `R1-TEST-01`). Não há teste de navegador neste card.

## Handoff
### Regras do fluxo caracterizado (`StudentController::actionCreate`)
1. Pré-condição de payload (`StudentController::actionCreate`): só processa se os 4 grupos (`StudentIdentification`, `StudentDocumentsAndAddress`, `StudentRestrictions`, `StudentDisorder`) vierem em `$_POST`; caso contrário renderiza `create`.
2. Normalização prévia (`StudentController::actionCreate`): `id_indigenous_people === ''` vira `null`; `name` passa por `trim()`.
3. Duplicidade de CPF (`StudentController::actionCreate`): busca em `StudentDocumentsAndAddress` por `cpf`; se encontrado, grava flash `error` (`O CPF do responsável informado já está cadastrado`) e redireciona para `['index']` sem gravar nada.
4. Duplicidade de termo da certidão (`StudentController::actionCreate`): busca em `StudentDocumentsAndAddress` por `civil_certification_term_number`; se encontrado, grava flash `error` (`O Nº do Termo da Certidão informado já está cadastrado`) e redireciona para `['index']` sem gravar nada.
5. Gravação em sequência sem transação (`StudentController::actionCreate`): valida ficha e documentos, salva ficha (`last_change` em `America/Recife`), copia `id` para documentos (`student_fk = inep_id`) e `student_fk = id` para restrições e transtornos, salvando os 3 em sequência. Falha em restrições/transtornos deixa ficha e documentos gravados (estado parcial) e renderiza `create`.
6. Matrícula inline (`StudentController::actionCreate`): se `StudentEnrollment[classroom_fk]` preenchido, cria matrícula com `create_date = hoje`, `daily_order = getDailyOrder()`, `enrollment_date = hoje` quando `status == 1` ou `d/m/Y` (caindo em `hoje` se inválida ou vazia). Se `validate()`/`save()` da matrícula falhar, `$saved = false`, ficha/docs/restrições/transtornos permanecem gravados, nenhum log/flash é gerado e renderiza `create`.
7. Vacinas (`StudentController::actionCreate`): se `Vaccine[vaccine_id]` não vazio, executa `deleteAll('student_id = :id', ...)` e insere `StudentVaccine` **mesmo quando `$saved === false`**.
8. Finalização (`StudentController::actionCreate`): quando `$saved === true`, registra `Log::saveAction('student', id, 'C', name)`, flash `success` e redireciona para `['index', 'sid' => id]`.

### Base reutilizável para `R4-STUDENT-05` a `09`
- `tests/Integration/Student/GoldenMaster/StudentGoldenMasterTestCase.php`: estende `IntegrationTestCase`; monta `CWebApplication` mínima compartilhando a transação ativa, com `end()` lançando `RuntimeException(END_EXCEPTION_MARKER)` (capturada por `runTerminableAction()`), `user` falso (`isGuest = true`, `school`, `year`, `loginInfos->id`, flashes em memória), `authManager` falso, restauração de `date_default_timezone_set()` e superglobais no `tearDown()`, e `assertMatchesSnapshot()` com ordenação recursiva de chaves.
- `tests/Integration/Student/GoldenMaster/TestableStudentController.php`: subclasse de `StudentController` que registra `redirect()` (disparando `Yii::app()->end(0, false)` quando `$terminate = true`) e `render()`.
- `tests/Support/Builders/StudentGoldenMasterDatasetBuilder.php`: Faker `pt_BR` com semente fixa (`20260404`), sem `ClassroomDataBuilder`; `seedBase()` cria `classroom_status`, escola `99000004`, usuário `gm.student`, 2 turmas (`turma-1`, `turma-2`) e 2 vacinas (`vacina-1`, `vacina-2`); oferece `buildValidRegistrationPost()` e `insertExistingStudent()`.

### Casos cobertos no snapshot (`tests/_data/student-golden-master/registration/snapshot.json`)
- `a_sem_matricula`, `b_com_matricula_status_1`, `c_com_matricula_status_outro_data_valida`, `d1_com_matricula_status_outro_data_invalida`, `d2_com_matricula_status_outro_data_vazia`, `e_cpf_duplicado`, `f_termo_certidao_duplicado`, `g_com_vacinas`, `h_falta_campo_obrigatorio_ficha`, `i_matricula_invalida_com_vacinas`, `j_id_indigenous_people_vazio`, `k_falha_restricoes_estado_parcial`.
- **Fora do snapshot:** upload de arquivos, regras de acesso/escopo por escola (cobertos no `R4-STUDENT-02`) e regras detalhadas dos models (cobertas no `R4-STUDENT-08`).

### Como rodar
```bash
composer test:integration -- --filter StudentRegistrationGoldenMaster
composer test:integration -- --filter StudentRegistrationKnownBugs
```

### Issues sugeridas (defeitos caracterizados em `StudentRegistrationKnownBugsTest`)
1. **Cadastro de aluno sem transação deixa ficha órfã quando matrícula inline ou restrições falham**
   - Passos: enviar `POST` em `student/student/create` com ficha/documentos válidos e `StudentEnrollment[status] = 'invalido'` (ou `StudentRestrictions[celiac] = 'invalido'`).
   - Atual: `student_identification` e `student_documents_and_address` permanecem gravados; formulário renderiza sem flash de erro.
   - Esperado: transação única fazendo rollback completo em caso de falha de qualquer entidade do cadastro.
2. **Vacinas do aluno são gravadas mesmo quando a matrícula inline falha (`$saved === false`)**
   - Passos: enviar `POST` em `student/student/create` com `Vaccine[vaccine_id]` preenchido e matrícula inválida.
   - Atual: `student_vaccine` recebe as linhas mesmo com `$saved === false`.
   - Esperado: gravar vacinas apenas dentro da transação bem-sucedida do cadastro.
3. **Divergência em `student_documents_and_address.student_fk` entre `actionCreate` e `actionUpdate`**
   - Passos: criar aluno com `inep_id` preenchido via `actionCreate` e comparar `student_fk` gravado com o que `actionUpdate` grava.
   - Atual: `actionCreate` grava `inep_id`; `actionUpdate` grava `id`.
   - Esperado: contrato consistente entre criação e atualização.
4. **Mensagem de CPF duplicado no cadastro de aluno menciona "do responsável"**
   - Passos: tentar cadastrar aluno com `StudentDocumentsAndAddress[cpf]` já existente.
   - Atual: flash diz `"O CPF do responsável informado já está cadastrado"`.
   - Esperado: mensagem coerente com o campo verificado (CPF do aluno).

### Verificações
- `phpunit --testsuite Integration --filter StudentRegistrationGoldenMaster`: OK (1 test, 3 assertions) em 2 execuções seguidas, sem mudança no snapshot e sem vazamento de data atual.
- `phpunit --testsuite Integration --filter StudentRegistrationKnownBugs`: 4/4 Incomplete.
- `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run`: OK (0 violações).
- `php -l` em todos os 5 arquivos PHP de teste: OK.
- `git diff --stat origin/docs/plano-modernizacao...HEAD -- app/`: vazio (0 arquivos em `app/` tocados).
