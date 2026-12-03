---
id: R4-STUDENT-05
title: "student: golden master da atualização de aluno (StudentController::actionUpdate)"
release: R4
module: student
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R4-STUDENT-04]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 6 (B3) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Student/GoldenMaster/StudentUpdateGoldenMasterTest.php
  - tests/Integration/Student/GoldenMaster/StudentUpdateKnownBugsTest.php
  - tests/Support/Builders/StudentUpdateGoldenMasterDatasetBuilder.php
  - tests/_data/student-golden-master/update/**
read_only:
  - app/modules/student/controllers/StudentController.php
  - app/modules/student/models/**
  - app/models/**
  - tests/Integration/Student/GoldenMaster/StudentGoldenMasterTestCase.php
  - tests/Integration/Student/GoldenMaster/TestableStudentController.php
  - tests/Support/Builders/StudentGoldenMasterDatasetBuilder.php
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
  - "composer test:integration -- --filter StudentUpdateGoldenMaster   (verde no código atual, duas execuções seguidas, snapshot sem alteração)"
  - "composer test:integration -- --filter StudentUpdateKnownBugs   (só testes incompletos, com o link da issue)"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao...HEAD -- app/   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-05 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-05: student: golden master da atualização de aluno (StudentController::actionUpdate)

## Contexto
Segundo golden master do módulo, sobre a base do R4-STUDENT-04 (`StudentGoldenMasterTestCase`, `TestableStudentController` e o builder do cadastro). Cobre `StudentController::actionUpdate` (≈L501–634).

O que a action faz hoje (conferido em 2026-12-02, no estado atual do código (depois do PR #1354); o comportamento atual é o que se grava):
- **Carga (≈L503–519):** `loadModel` dos quatro grupos; documentos, restrições e transtornos ausentes viram um model novo (`loadModel`, ≈L912–929). Só processa o `POST` se vierem os quatro grupos (≈L521–524).
- **CPF (≈L539–551):** se o CPF mudou e não é vazio, procura outro registro com o mesmo CPF (`findByAttributes(['cpf' => ...])` depois de atribuir os atributos); achando, flash `error` e `redirect` para `update`. **Não há checagem de certidão duplicada** (o `actionCreate` tem, ≈L411–417). Aqui `student_fk` dos documentos recebe o **id** (≈L535); no create, o INEP.
- **Gravação sem transação (≈L553–557):** ficha, documentos, restrições e transtornos em sequência.
- **Matrícula inline (≈L559–586):** com `classroom_fk` preenchido, monta a matrícula e converte a data: `enrollment_date !== '' ? DateTime::createFromFormat('d/m/Y', ...) : new DateTime()` (≈L565), depois `->format('Y-m-d')` (≈L567). Data **inválida ou ausente** (`null`) faz `createFromFormat` devolver `false` e o `->format()` lança `Error`, depois de a ficha já estar gravada. `alreadyExists()` marca duplicidade (flash `Aluno já está matriculado nessa turma.`, ≈L575 e ≈L580–585), mas o `else` final (≈L614–620) sobrescreve a chave `error` com `'Não foi possível realizar as modificações do aluno: ...'` e redireciona para `index`. O status da matrícula não é tratado como no create (no create, status 1 força a data de hoje).
- **Vacinas (≈L588–599):** o `deleteAll` só roda se já havia vacinas gravadas (`$studentVaccinesSaves`), e a reinserção só se o POST traz `Vaccine[vaccine_id]` com itens: **desmarcar todas** não remove nenhuma.
- **Final (≈L601–620):** flash `success` (`'... foi alterado com sucesso!'`), `Log::saveAction('student', id, 'U', nome)` e `redirect(['index', 'id' => id])`. Não há mais chamada a serviço externo depois da gravação.

## Objetivo
A atualização de aluno (ficha, CPF, matrícula inline, vacinas e falhas) tem snapshot do comportamento atual e teste verde.

## Passos
1. Confirme o R4-STUDENT-04 integrado (base de testes e snapshot do cadastro verdes) e `git diff --stat origin/docs/plano-modernizacao -- app/` vazio. Liste as regras do fluxo no Handoff.
2. **Dataset** (`StudentUpdateGoldenMasterDatasetBuilder`, semente fixa): um aluno completo já gravado (ficha, documentos, restrições, transtornos, uma matrícula e duas vacinas), outro aluno com CPF para o teste de duplicidade e duas turmas.
3. **Casos:** (a) altera só a ficha; (b) CPF novo; (c) CPF de outro aluno (flash e redirect para `update`, nada gravado); (d) CPF igual ao antigo e CPF vazio; (e) nova matrícula na turma livre, com data `d/m/Y` válida; (f) data vazia (`''`, vira hoje); (g) data inválida e data ausente (o snapshot grava `{"exception": "...", "message": "..."}` e o estado parcial, com `markTestIncomplete` no defeito); (h) matrícula duplicada na mesma turma; (i) vacinas trocadas, vacinas novas num aluno sem vacina e **todas desmarcadas**; (j) ficha inválida (renderiza, nada gravado); (k) restrições e transtornos alterados; (l) aluno sem linha de documentos.
4. Snapshot em `tests/_data/student-golden-master/update/snapshot.json` no formato do R4-STUDENT-04 (ids simbólicos, datas mascaradas, chaves ordenadas). Rode duas vezes e confira `git status --short tests/_data` sem mudança.
5. **Defeitos** (`StudentUpdateKnownBugsTest`, `markTestIncomplete('Bug: <issue>')`): data inválida ou ausente derruba a action com a ficha já gravada; mensagem de duplicidade de matrícula sobrescrita; desmarcar todas as vacinas não remove; update sem checagem de certidão duplicada; `student_fk` dos documentos diferente do create. Liste as issues sugeridas no Handoff, sem corrigir.

## Fora de escopo
- Qualquer alteração em `app/**`.
- Transferência e exclusão (R4-STUDENT-07), matrícula pela tela própria (R4-STUDENT-06).
- Corrigir os defeitos.

## Critérios de aceite
- [ ] Golden master verde no código atual, duas vezes, sem alterar o snapshot.
- [ ] Os 12 casos do passo 3 estão no snapshot, inclusive os que lançam exceção.
- [ ] Cada defeito tem teste incompleto com issue sugerida.
- [ ] Nenhum arquivo de `app/` mudou.

## Como verificar
```bash
composer test:integration -- --filter StudentUpdateGoldenMaster   # verde; rode duas vezes
git status --short tests/_data/student-golden-master              # sem mudança entre as execuções
composer test:integration -- --filter StudentUpdateKnownBugs      # só incompletos
composer lint
git diff --stat origin/docs/plano-modernizacao...HEAD -- app/     # vazio
php scripts/check-task-scope --branch=task/R4-STUDENT-05 --base=origin/docs/plano-modernizacao
```
Requer `tag-app` e `mysql-test`. Sem teste de navegador.

## Handoff
_Preenchido por quem executar._
