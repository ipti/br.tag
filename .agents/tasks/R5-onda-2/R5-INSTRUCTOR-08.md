---
id: R5-INSTRUCTOR-08
title: "instructor (GM-1): golden master de criar professor (com e sem usuário) e a base de teste do módulo"
release: R5
module: instructor
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-03, R1-TEST-01]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Instructor/GoldenMaster/InstructorGoldenMasterTestCase.php
  - tests/Integration/Instructor/GoldenMaster/InstructorCreateGoldenMasterTest.php
  - tests/Integration/Instructor/GoldenMaster/LegacyCreateInstructorRunner.php
  - tests/Support/Builders/InstructorGoldenMasterDatasetBuilder.php
  - tests/_data/instructor-golden-master/create.snapshot.json
read_only:
  - app/modules/instructor/controllers/DefaultController.php
  - app/models/InstructorIdentification.php
  - app/models/InstructorDocumentsAndAddress.php
  - app/models/InstructorVariableData.php
  - app/models/Users.php
  - app/models/UsersSchool.php
  - app/components/PasswordHasher.php
  - tests/Support/IntegrationTestCase.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/Support/Builders/ClassroomGoldenMasterDatasetBuilder.php
  - tests/_data/schema.sql
forbidden:
  - composer.json
  - app/**
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - phpunit.xml.dist
acceptance:
  - "composer test:integration -- --filter InstructorCreateGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-08 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-08: instructor (GM-1): golden master de criar professor (com e sem usuário) e a base de teste do módulo

## Contexto
Primeiro card do pacote GM do [R5-INSTRUCTOR](R5-INSTRUCTOR.md). Cria a **base** que os golden masters 09 a 12 reaproveitam (caso de teste com a aplicação Yii mínima e o construtor do dataset, no padrão do `ClassroomGoldenMasterTestCase`) e caracteriza `actionCreate` (`app/modules/instructor/controllers/DefaultController.php` ≈L65–186) e os métodos privados `createUser`, `hashBirthdayDate` e `createUserSchool` (≈L188–214), **depois** do SEC-3 (o card 03 muda de onde vem a escola e quais campos entram). O controller não é chamável em teste (`render`, `redirect`); o golden master segue o padrão dos runners de `classroom` e `grades`: um **runner** que copia, literal e comentado, a orquestração de gravação do `actionCreate` atual (sem `render` nem `redirect`, que viram um registro) e devolve um array.

O que a action faz hoje (a ser gravado como está, inclusive o que parece defeito):
- **Entrada:** `InstructorIdentification`, `InstructorDocumentsAndAddress` e `InstructorVariableData` do POST; só roda se os três vierem (≈L80).
- **Padrões:** `edcenso_nation_fk` 76, `edcenso_uf_fk` e `edcenso_city_fk` 0 quando ausentes; `id_indigenous_people` vazio vira `null`; `cpf` perde `.` e `-`.
- **CEP:** com CEP preenchido, exige endereço, bairro, UF e cidade, senão `error['documentsAndAddress']` e **nada é gravado**.
- **Escolaridade 6 (superior):** exige ao menos um trio de situação, curso e instituição do curso superior (≈L120–136), senão `error['variableData']`.
- **Gravação (sem transação):** valida as três fichas; cria o `Users` (`username` = CPF, `password` = bcrypt da data de nascimento sem `/`), **ignora** o retorno de `$user->save()` do usuário duplicado, liga `users_fk` só se salvou, cria `UsersSchool` na escola da sessão e atribui o papel `instructor`; grava o professor, depois documentos e dados variáveis (cursos superiores vazios viram `null`); flash "Professor adicionado com sucesso!" e redirect para `index`. Se o `save()` do professor falhar **depois** de o usuário ter sido criado, o usuário **fica órfão**.
- **CPF/usuário existente:** `$user->save()` falha por username duplicado; o professor é criado **sem** `users_fk`.

## Objetivo
Um snapshot JSON do que `actionCreate` grava e devolve em cada cenário, um teste que o confere e a base de teste reutilizável pelos golden masters 09 a 12.

## Passos
1. **Base** (`tag-qa`): `InstructorGoldenMasterTestCase` (abstrata, estende `IntegrationTestCase`, monta e desmonta a aplicação Yii mínima como o `ClassroomGoldenMasterTestCase`, com `user` falso com `school` e `year`, controller falso para `TLog` e `authManager`) e `InstructorGoldenMasterDatasetBuilder` (escola, estados e cidades `edcenso_*`, instituições e cursos, professores, turma, matriz e quadro de horário sintéticos, **semente fixa 20261215**, `FakerFactory::create`). Nenhum dado real; nada de `sleep` nem data atual (mascare `created_at`/`updated_at`). O construtor expõe `seedBase()` e fábricas (`createInstructor()`, `createUserFor()`, `createTeachingData()`, `createSchedule()`, `createFault()`) que os cards 09 a 12 usam **sem alterá-lo**.
2. **Cenários de criação** (cada professor com nome e CPF próprios): (a) completo, sem usuário preexistente; (b) CPF cujo usuário já existe (`users.username`); (c) sem CEP; (d) CEP sem endereço (erro, nada gravado); (e) escolaridade superior sem curso (erro); (f) escolaridade superior com um trio; (g) `id_indigenous_people` vazio; (h) validação falha em uma das fichas (nada gravado, **mas** sem usuário criado, pois a validação vem antes); (i) falha ao salvar o professor depois do usuário (usuário órfão: simule com uma restrição do banco).
3. **Runner** `LegacyCreateInstructorRunner`: cópia literal das linhas do `actionCreate` atual (≈L75–179) e dos três métodos privados, com o `$_POST` montado pelo teste. Suprima warnings legados de forma escopada e **grave** exceções.
4. **Snapshot** `tests/_data/instructor-golden-master/create.snapshot.json`: por cenário, as linhas de `instructor_identification`, `instructor_documents_and_address`, `instructor_variable_data`, `users` (**com a senha trocada por `password_verify(<data de nascimento>)` true/false**, nunca o hash), `users_school` e `auth_assignment`, o flash, o destino do redirect e os erros por campo. Chaves ordenadas, ids trocados por rótulos (`professor-A`), sem timestamps, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim.
5. **Teste** `InstructorCreateGoldenMasterTest`: recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, só com aprovação humana registrada no card). Rode **duas vezes** e confira `git status --short tests/_data`.
6. **Bugs achados** (usuário órfão, `$user->save()` ignorado, professor sem `users_fk` com CPF repetido): teste do comportamento esperado marcado `markTestIncomplete('Bug: <issue>')`, com a issue sugerida no Handoff. Não corrija.

## Fora de escopo
- Qualquer alteração em `app/**` (o service e a fachada vêm nos cards 13 e 14).
- Atualizar, excluir, e-mails, históricos e frequência (cards 09 a 12).
- Comparar com o service novo: o teste de **paridade** nasce no card 14, lendo este snapshot sem alterá-lo.

## Critérios de aceite
- [ ] O teste passa duas vezes seguidas no código atual e o snapshot não muda.
- [ ] Os nove cenários do passo 2 estão no snapshot, cada um com a regra que o motivou citada no teste.
- [ ] Nenhum dado real, timestamp, hash de senha nem id gerado no snapshot.
- [ ] A base (`TestCase` e construtor) serve aos cards 09 a 12 sem alteração.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter InstructorCreateGoldenMaster      # esperado: verde
composer test:integration -- --filter InstructorCreateGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                           # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes             # esperado: vazio
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento.

## Handoff
_Preenchido por quem executar._
