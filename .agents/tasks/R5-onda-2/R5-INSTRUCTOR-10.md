---
id: R5-INSTRUCTOR-10
title: "instructor (GM-3): golden master de excluir professor e de atualizar e-mails"
release: R5
module: instructor
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-08, R5-INSTRUCTOR-04]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Instructor/GoldenMaster/InstructorDeleteGoldenMasterTest.php
  - tests/Integration/Instructor/GoldenMaster/InstructorEmailsGoldenMasterTest.php
  - tests/Integration/Instructor/GoldenMaster/LegacyDeleteInstructorRunner.php
  - tests/Integration/Instructor/GoldenMaster/LegacyUpdateEmailsRunner.php
  - tests/Support/Builders/InstructorDeleteGoldenMasterScenarios.php
  - tests/_data/instructor-golden-master/delete.snapshot.json
  - tests/_data/instructor-golden-master/emails.snapshot.json
read_only:
  - app/modules/instructor/controllers/DefaultController.php
  - tests/Integration/Instructor/GoldenMaster/InstructorGoldenMasterTestCase.php
  - tests/Support/Builders/InstructorGoldenMasterDatasetBuilder.php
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
  - "composer test:integration -- --filter 'InstructorDeleteGoldenMaster|InstructorEmailsGoldenMaster' (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-10 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-10: instructor (GM-3): golden master de excluir professor e de atualizar e-mails

## Contexto
Terceiro golden master do [R5-INSTRUCTOR](R5-INSTRUCTOR.md), com as duas actions pequenas que alteram o cadastro: `actionDelete` (`app/modules/instructor/controllers/DefaultController.php` ≈L378–420) e `actionUpdateEmails` (≈L584–606), **depois** do SEC-4 (o card 04 muda o método HTTP da exclusão, o escape do aviso e o laço de e-mails). Usa a base do [R5-INSTRUCTOR-08](R5-INSTRUCTOR-08.md) sem alterá-la.

**Excluir (a gravar como está):**
- Carrega as quatro partes (identificação, documentos, dados variáveis e a **lista** de vínculos `InstructorTeachingData` por `instructor_fk`).
- **Com vínculo a turma** (`count > 0`): nada é apagado; monta o aviso com turma, disciplina, ano e escola (`getClassrooms()` do model) e redireciona para a lista; o texto, a ordem dos itens e o link para `classroom/default/update` entram no snapshot (com o escape que o card 04 decidiu).
- **Sem vínculo:** apaga documentos, dados variáveis e identificação (sem transação); `$delete` só reflete os `delete()` dos vínculos (vazio aqui). Se o `delete()` da identificação falha, `CHttpException(404)` **depois** de documentos e dados variáveis já terem sido apagados.
- O **usuário** (`users`, `users_school`, `auth_assignment`) **não** é apagado: sobra orfão. Caracterize como está.

**Atualizar e-mails (a gravar como está):** lista os professores com `email is null` por nome; com POST, para cada par `id => email` não vazio, grava `strtoupper($email)` no professor e `save()` (que valida o modelo); depois do SEC-4, o token e ids inexistentes são ignorados; o flash "E-mails atualizados com sucesso!" só sai se algum e-mail veio preenchido; sempre redireciona para a lista. Formato do e-mail: validação do model e do servidor (após o card 04).

## Objetivo
Dois snapshots JSON (exclusão e e-mails) com um teste cada.

## Passos
1. **Cenários de exclusão:** (a) professor sem vínculo (sai tudo; usuário permanece); (b) professor com uma turma (bloqueado, aviso com a turma); (c) com duas turmas e três disciplinas (ordem do aviso); (d) professor sem documentos ou sem dados variáveis; (e) `delete()` da identificação falha (simule por restrição de FK, ex.: `instructor_faults`, que **não** é checado pela action: o 404 vem depois de apagar as outras partes); (f) professor com faltas lançadas e sem turma ativa (o que acontece com `instructor_faults`).
2. **Cenários de e-mail:** (a) dois professores sem e-mail, ambos preenchidos; (b) um vazio e um preenchido; (c) todos vazios (sem flash); (d) e-mail inválido (validação do model); (e) caixa mista (vira maiúscula); (f) id inexistente; (g) com `YII_CSRF_TOKEN` no corpo (sem erro, depois do card 04).
3. **Runners** `LegacyDeleteInstructorRunner` e `LegacyUpdateEmailsRunner`: cópia literal da orquestração atual (sem `render` nem `redirect`, registrados no resultado); grave warnings e exceções.
4. **Snapshots** `delete.snapshot.json` e `emails.snapshot.json`: estado das tabelas antes e depois, flash (texto exato), redirect, status HTTP lançado. Mesmas convenções do card 08.
5. **Testes** `InstructorDeleteGoldenMasterTest` e `InstructorEmailsGoldenMasterTest` (`GM_UPDATE=1` só com aprovação humana). **Duas execuções** e `git status --short tests/_data` limpo.
6. **Bugs achados** (apagar parcial antes do 404, usuário órfão, faltas órfãs, e-mail em maiúsculas): `markTestIncomplete('Bug: <issue>')` e issue sugerida no Handoff.

## Fora de escopo
- Qualquer alteração em `app/**`; o service de exclusão e e-mails (card 16) e a paridade (nasce lá).
- O método HTTP, o papel e o CSRF (card 04).

## Critérios de aceite
- [ ] Os dois testes passam duas vezes e os snapshots não mudam.
- [ ] Os seis cenários de exclusão e os sete de e-mail estão nos snapshots.
- [ ] Nenhum dado real nem id gerado; nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter 'InstructorDeleteGoldenMaster|InstructorEmailsGoldenMaster'    # esperado: verde (duas vezes)
git status --short tests/_data                                                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes                                            # esperado: vazio
composer lint
```

## Handoff
_Preenchido por quem executar._
