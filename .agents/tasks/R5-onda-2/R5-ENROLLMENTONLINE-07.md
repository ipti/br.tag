---
id: R5-ENROLLMENTONLINE-07
title: "enrollmentonline (GM-1): golden master da pré-matrícula pública (responsável novo e existente, 1 a 3 escolas) e a base de teste do módulo"
release: R5
module: enrollmentonline
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-06]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/EnrollmentOnline/GoldenMaster/EnrollmentOnlineGoldenMasterTestCase.php
  - tests/Integration/EnrollmentOnline/GoldenMaster/SubmitPreEnrollmentGoldenMasterTest.php
  - tests/Integration/EnrollmentOnline/GoldenMaster/LegacySubmitPreEnrollmentRunner.php
  - tests/Support/Builders/EnrollmentOnlineGoldenMasterDatasetBuilder.php
  - tests/_data/enrollmentonline-golden-master/submit.snapshot.json
  - tests/_data/enrollmentonline-golden-master/submit.accepted-divergences.json
read_only:
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/enrollmentonline/repository/EnrollmentonlinestudentidentificationRepository.php
  - app/modules/enrollmentonline/models/**
  - app/models/Users.php
  - app/models/AuthAssignment.php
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
  - "composer test:integration -- --filter SubmitPreEnrollmentGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-07 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-07: enrollmentonline (GM-1): golden master da pré-matrícula pública (responsável novo e existente, 1 a 3 escolas) e a base de teste do módulo

## Contexto
Primeiro card do pacote GM do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md). Caracteriza a gravação da pré-matrícula pública (`EnrollmentonlinestudentidentificationRepository::savePreEnrollment`, ≈L13–54, mais `saveSolicitations` ≈L56–63 e `createUser` ≈L65–91) **depois** dos cards 04 a 06 (lista branca e validação, limite, vínculo por CPF). O card 10 extrai o service, então precisa do snapshot antes. Cria a **base de teste** que os cards 08 e 09 reaproveitam. A pasta `tests/Integration/EnrollmentOnline/` e `tests/Unit/EnrollmentOnline/` **ainda não existem** (apenas os cards 01 a 06 criam testes de segurança em `tests/Integration/EnrollmentOnline/Security/`, em arquivos próprios).

O que o fluxo faz (a gravar como está, inclusive o que parece defeito):
- **Entrada:** o modelo `EnrollmentOnlineStudentIdentification` com os atributos validados + `$_POST['school_1']`, `['school_2']`, `['school_3']` e `['password']`, **lidos dentro do repositório**. `school_2` e `school_3` ausentes dão `Undefined array key` (aviso do PHP 8) antes do `&&`.
- **Limpeza:** remove `. - ( )` e espaços de CPF, CPF do responsável, telefone e CEP (o controller já tirou tudo que não é dígito).
- **Transação** (`Yii::app()->db->beginTransaction`): `save()` do pedido; `saveSolicitations` para cada escola informada (status `1` = pendente); `createUser`; `commit`. Qualquer falha lança `CException` e dá `rollback`, e a exceção sobe.
- **`createUser`** depois do card 06: CPF sem conta cria `Users` (ativo, `username` = CPF, senha com bcrypt da senha **sem as barras**, `AuthAssignment` `guardian`) e grava `user_fk`; com conta, só vincula se for o dono autenticado e só `guardian`; senão recusa (o comportamento antigo, vínculo silencioso, **não** existe mais e fica no Handoff do card 06).
- **Harness:** como o repositório lê o `$_POST` global e usa `Yii::app()`, o runner monta a `CWebApplication` mínima com `db` compartilhada, `user` e `authManager` como o `GradesGoldenMasterTest::mountMinimalWebHarness()` e o `ClassroomGoldenMasterTestCase` (R4-CLASSROOM-05), **chama o repositório real** (a gravação não chama `end()` nem `echo`) com o `$_POST` montado pelo teste e restaura o `$_POST` depois.

Tabelas no esquema de teste (`tests/_data/schema.sql`): `enrollment_online_student_identification`, `enrollment_online_enrollment_solicitation`, `enrollment_online_pre_enrollment_event_online`, `enrollment_online_event_vs_edcenso_stage`, `users`, `auth_assignment` e `school_identification` **precisam ser conferidas**; se faltar alguma tabela ou FK, pare e registre no Handoff (o esquema é gerado por `scripts/dump-test-schema.sh`, fora do `write_scope`).

## Objetivo
Um snapshot JSON do que a pré-matrícula grava e devolve em cada cenário, um teste que o confere e a base de teste reutilizável pelos goldens 08 e 09.

## Passos
1. **Base** (`tag-qa`): `EnrollmentOnlineGoldenMasterTestCase` (abstrata, estende `IntegrationTestCase`, monta e desmonta a aplicação mínima) e `EnrollmentOnlineGoldenMasterDatasetBuilder` (escolas, etapas, evento aberto e evento fechado, responsável existente com papel `guardian` e outro com papel `manager`, **semente fixa 20260402**, `FakerFactory::create`; nenhum dado real; CPFs fictícios com dígito verificador válido; mascare `created_at`, `updated_at`, `last_change` e o hash da senha).
2. **Cenários** (um pedido por cenário): (a) responsável novo, 1 escola; (b) 2 escolas; (c) 3 escolas; (d) responsável **autenticado** com conta `guardian` existente (vincula, sem criar usuário); (e) visitante com CPF de conta existente (recusa, nada gravado); (f) CPF de conta `manager` (recusa); (g) CPF com máscara (pontos, traço, parênteses); (h) senha com `/` (grava o hash da senha **sem** as barras; divergência a registrar); (i) falha ao salvar a 2ª solicitação (escola inexistente com FK; rollback total, exceção registrada); (j) `school_2` ausente do `$_POST` (aviso do PHP). **Os cenários do card 04** (evento fechado, escola repetida, escola que não oferece a etapa, senha curta, campos proibidos) ficam fora: a validação sai do repositório no controller e é coberta por `StudentIdentificationInputTest`.
3. **Runner** `LegacySubmitPreEnrollmentRunner`: chama o repositório real com o `$_POST` do cenário, captura exceção e avisos (supressão **escopada**, como o runner de notas) e devolve um array.
4. **Snapshot** `tests/_data/enrollmentonline-golden-master/submit.snapshot.json`: por cenário, a linha do pedido (atributos derivados: `user_fk` como rótulo, `cpf`, `responsable_cpf` e `responsable_telephone` normalizados), as linhas de `enrollment_online_enrollment_solicitation` (escola e status), a linha de `users` (nome, `username`, `active`; **sem** hash) e de `auth_assignment`, a exceção (classe e mensagem) e o aviso do PHP. Chaves ordenadas, ids trocados por rótulos (`pedido-1`, `escola-A`), sem timestamps, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim.
5. **Teste** `SubmitPreEnrollmentGoldenMasterTest`: recalcula e compara (`GM_UPDATE=1` regrava, só com aprovação humana registrada neste card). Rode **duas vezes** e confira `git status --short tests/_data`.
6. **Bugs preservados** vão para `submit.accepted-divergences.json` (nunca para o snapshot), cada um com **issue sugerida** no Handoff: a senha com `/` perde as barras (`createUser` ≈L75); `Undefined array key` quando `school_2`/`school_3` não vêm (≈L33–34); a exceção da transação sobe como 500 (a tela não mostra mensagem de erro de gravação); o comportamento antigo de vínculo por CPF (descrito no card 06); o flash mostra o CPF. O comportamento esperado (teste marcado `markTestIncomplete('Bug: <issue>')`) fica no próprio teste.

## Fora de escopo
- Qualquer mudança em `app/**` (o service vem no card 10).
- Confirmar e rejeitar (08 e 09), listagens (09) e o controller.
- Dado real de aluno: tudo sintético, anonimizado e com semente fixa (LGPD: nunca CPF, nome ou endereço de pessoa real em fixture).

## Critérios de aceite
- [ ] Os 10 cenários passam contra o código atual, duas execuções seguidas sem diferença no snapshot.
- [ ] Nenhum arquivo de `app/` ou `themes/` mudou.
- [ ] O Handoff lista as divergências aceitas, cada uma com issue sugerida, e quem aprovou o snapshot.
- [ ] Nenhum dado pessoal real no snapshot nem no builder.

## Como verificar
```bash
composer test:integration -- --filter SubmitPreEnrollmentGoldenMaster      # esperado: verde, duas vezes
git status --short tests/_data                                              # esperado: sem alteração na 2ª execução
git diff --stat origin/docs/plano-modernizacao -- app themes                # esperado: vazio
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-07 --base=origin/docs/plano-modernizacao
```
Os testes de integração exigem o container `tag-app` e o banco de teste (R1-TEST-01); sem eles, registre "não executado" no Handoff.

## Handoff
_Preenchido por quem executar._
