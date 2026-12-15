---
id: R5-ENROLLMENTONLINE-08
title: "enrollmentonline (GM-2): golden master de confirmar a matrícula (aluno novo e existente, turma, matrícula ativa e solicitação)"
release: R5
module: enrollmentonline
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-07, R5-ENROLLMENTONLINE-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 8.5 (sempre com uma pessoa: matrícula) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/EnrollmentOnline/GoldenMaster/ConfirmEnrollmentGoldenMasterTest.php
  - tests/Integration/EnrollmentOnline/GoldenMaster/LegacyConfirmEnrollmentRunner.php
  - tests/Support/Builders/EnrollmentOnlineConfirmDatasetBuilder.php
  - tests/_data/enrollmentonline-golden-master/confirm.snapshot.json
  - tests/_data/enrollmentonline-golden-master/confirm.accepted-divergences.json
read_only:
  - app/modules/enrollmentonline/repository/EnrollmentonlinestudentidentificationRepository.php
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/enrollmentonline/models/**
  - app/models/StudentIdentification.php
  - app/models/StudentDocumentsAndAddress.php
  - app/models/StudentEnrollment.php
  - app/models/Classroom.php
  - tests/Integration/EnrollmentOnline/GoldenMaster/EnrollmentOnlineGoldenMasterTestCase.php
  - tests/Support/Builders/EnrollmentOnlineGoldenMasterDatasetBuilder.php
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
  - tests/Support/Builders/EnrollmentOnlineGoldenMasterDatasetBuilder.php
  - tests/Integration/EnrollmentOnline/GoldenMaster/EnrollmentOnlineGoldenMasterTestCase.php
acceptance:
  - "composer test:integration -- --filter ConfirmEnrollmentGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio)"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-08 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-08: enrollmentonline (GM-2): golden master de confirmar a matrícula (aluno novo e existente, turma, matrícula ativa e solicitação)

## Contexto
Segundo card do pacote GM do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md). Caracteriza `EnrollmentonlinestudentidentificationRepository::confirmEnrollment` (≈L137–329) **depois** do SEC-1 (o card 01 passa a validar perfil, escola do pedido e turma no controller). É a regra que **cria aluno e matrícula** (`StudentIdentification`, `StudentDocumentsAndAddress`, `StudentEnrollment`) a partir do pedido do responsável: matrícula, `human_review: obrigatoria`.

O que a regra faz hoje (a gravar como está):
- **Entrada:** o pedido (`EnrollmentOnlineStudentIdentification`) com `classroom_fk` (vem do POST) e a escola da sessão (`Yii::app()->user->school`). A turma é carregada por `Classroom::model()->findByPk` **sem conferir nulo** (id inexistente dá erro ao ler `->name`).
- **Aluno existente** (`findExistingStudent` ≈L150–170): primeiro por **CPF** (`StudentDocumentsAndAddress.cpf`; CPF vazio é ignorado), depois por (`responsable_cpf`, `name`, `responsable_name`) em `StudentIdentification`.
- **Aluno novo** (`createNewStudentAndEnrollment` ≈L172–236, em transação): copia os atributos do pedido para `StudentIdentification` e `StudentDocumentsAndAddress`, força `deficiency = 0`, `school_inep_id_fk` da sessão, `send_year`, `edcenso_uf_fk` e `edcenso_city_fk` nulos; valida (`validate()` das duas); grava; grava `student_fk` no pedido; `saveEnrollment` (≈L288–301: `status 1`, datas de hoje, `daily_order` por `getDailyOrder()`); `updateSolicitationStatus` (≈L303–315: solicitação **da escola da sessão** passa a `ACCEPTED`); `commit`; devolve JSON de sucesso com nome e id da turma. Falha: `rollback` e JSON de erro com a mensagem da exceção.
- **Aluno existente** (`createEnrollmentForExistingStudent` ≈L238–286): bloqueia se o aluno já tem matrícula **ativa** (`status = 1`) em turma **não** AEE (`classroom.aee = 0`) com o JSON "Aluno já possui matrícula ativa em alguma turma."; senão cria a matrícula e aceita a solicitação. Não atualiza a escola do aluno nem os dados.
- **Saída:** `jsonSuccess`/`jsonError` fazem `header`, `echo json_encode` e `Yii::app()->end()`, **o que encerra o PHP**: o golden master **não pode chamar** o método do repositório; o **runner copia, literal e comentado**, a orquestração de ≈L137–329 trocando só `echo`/`end()` por um retorno de array (padrão do `LegacyGradesRunner` e do `LegacyCreateClassroomRunner` do R4-CLASSROOM-05).
- **Sem checagem de vaga.** A confirmação **não olha a capacidade** da turma (só o formulário filtra, `findAvailableClassroom` ≈L217–249): turma lotada recebe a matrícula pelo repositório. Depois do card 01 o controller bloqueia, mas o repositório não: registre.

## Objetivo
Um snapshot do que a confirmação grava e devolve em cada cenário, com os defeitos da regra registrados como divergência aceita, para o card 11 (service) provar paridade.

## Passos
1. Reaproveite `EnrollmentOnlineGoldenMasterTestCase` e o `EnrollmentOnlineGoldenMasterDatasetBuilder` do card 07 (**não os edite**: o 09 roda em paralelo). Crie `EnrollmentOnlineConfirmDatasetBuilder` (estende o do 07) com o que a confirmação precisa: pedido, escola, etapa, turma com e sem vaga, aluno existente por CPF e por (responsável, nome), matrícula ativa regular e em turma AEE.
2. **Cenários** (cada um com seu pedido): (a) aluno novo (CPF não encontrado); (b) aluno novo sem CPF; (c) aluno existente por CPF (matrícula criada, dados do aluno intactos); (d) aluno existente por (responsável, nome do responsável, nome); (e) aluno com matrícula ativa em turma regular (JSON de erro, nada gravado); (f) aluno com matrícula ativa só em turma AEE (cria a matrícula); (g) dados inválidos do aluno novo (rollback, JSON de erro; ex.: nome acima do limite do model); (h) turma sem vaga (grava, divergência a registrar); (i) turma de **outra escola** (o repositório grava a matrícula na escola da sessão, divergência a registrar); (j) turma inexistente (erro ao ler `->name`: o runner **grava a exceção**); (k) solicitação inexistente para a escola da sessão (`->status` sobre `null`); (l) confirmação repetida (segunda chamada: aluno agora existente por CPF e bloqueado pela matrícula ativa).
3. **Runner** `LegacyConfirmEnrollmentRunner`: cópia literal de ≈L137–329 (comentada), sem `echo`/`end()`, devolvendo `['status', 'message', 'data']`; supressão de aviso escopada.
4. **Snapshot** `confirm.snapshot.json`: por cenário, o retorno, as linhas criadas de `student_identification`, `student_documents_and_address` e `student_enrollment` (campos relevantes; `daily_order`, `status`, `school_inep_id_fk`, `classroom_fk`), `student_fk` e `status` da solicitação, e a exceção. Ids por rótulos, sem timestamps, ordenado, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim.
5. **Teste** `ConfirmEnrollmentGoldenMasterTest`: compara com o snapshot (`GM_UPDATE=1` só com aprovação humana registrada). Rode **duas vezes**.
6. **Divergências aceitas** (`confirm.accepted-divergences.json`, nunca no snapshot; **issue sugerida** para cada uma no Handoff): sem checagem de vaga; turma de outra escola aceita pelo repositório; turma e solicitação inexistentes dão erro fatal em vez de erro de domínio; a matrícula do aluno existente não atualiza a escola nem os dados; `deficiency` do pedido é descartada (`= 0`) na criação do aluno; o JSON de sucesso devolve HTTP 200 mesmo no erro.

## Fora de escopo
- Corrigir qualquer defeito, mudar `app/**`, o JS e o controller.
- Reaproveitar os services de `app/src/Student` (pergunta 6 do épico, decisão do card 11).
- Rejeitar (09) e listagens (09).

## Critérios de aceite
- [ ] Os 12 cenários passam contra o código atual, duas execuções sem diferença.
- [ ] Nenhum arquivo de produção mudou.
- [ ] Divergências aceitas em arquivo próprio, com issue sugerida e quem aprovou o snapshot (Handoff); nenhum dado real.

## Como verificar
```bash
composer test:integration -- --filter ConfirmEnrollmentGoldenMaster      # esperado: verde, duas vezes
git status --short tests/_data                                            # esperado: sem alteração na 2ª execução
git diff --stat origin/docs/plano-modernizacao -- app themes              # esperado: vazio
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-08 --base=origin/docs/plano-modernizacao
```
Exige o container `tag-app` e o banco de teste; sem eles, registre "não executado".

## Handoff
_Preenchido por quem executar._
